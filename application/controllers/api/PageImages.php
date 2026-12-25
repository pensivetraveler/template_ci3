<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Page_image.php';
require_once APPPATH.'traits/PageEditorApiTrait.php';

/**
 * 시각 빌더의 이미지 올리기·고르기 (빌더-224, docs/builder/v6-visual-builder.md 9장 V5). 고치는 화면을 ?class=&method= 로 함께 보낸다
 *  - GET  편집기에서 올린 이미지, 새것부터. &before= 앞 응답의 next
 *  - POST 이미지 하나(multipart, 칸 이름 image). 이름은 서버가 정하고 덮어쓰지 않는다
 * 지우기는 없다(다른 화면이 쓰는지 알 수 없다). 편집 권한과 요청이 온 곳은 PageEditorApiTrait 가 본다.
 */
class PageImages extends Common
{
    use PageEditorApiTrait { canEditRequest as private canEditScreenRequest; }

    private const PLATFORM = 'web';
    private const LOCATION = 'image';
    private const PAGE_SIZE = 24;

    protected array $permissionFlags = [];

    /** 고객사 단계는 아직 이미지를 바꾸지 않는다(V10 에서 연다). 쓰지 않는 올리기를 운영에 열어 두지 않는다 */
    protected function canEditRequest(): bool
    {
        return page_editor_mode() !== 'publish' && $this->canEditScreenRequest();
    }

    public function _remap($object_called, $arguments = [])
    {
        if($object_called !== 'index' || count($arguments) || !in_array(strtolower($this->input->method()), ['get', 'post'], true)) show_404();
        parent::_remap($object_called, $arguments);
    }

    public function index_get($key = 0)
    {
        $before = $this->input->get('before') ?? '0';
        if(!is_string($before) || !preg_match('/^[0-9]{1,18}$/D', $before)) $this->refuse([['path' => 'before', 'message' => 'must be the next of the previous page']]);

        $this->load->library('storage');
        $rows = $this->Model_File->findImagesIn(Page_image::DIR, (int)$before, self::PAGE_SIZE + 1);
        $hasMore = count($rows) > self::PAGE_SIZE;
        $rows = array_slice($rows, 0, self::PAGE_SIZE);
        $this->response(['code' => DATA_RETRIEVED, 'data' => [
            'images' => array_map(function ($row) { return $this->describe($row->file_link, $row->client_name, (int)$row->image_width, (int)$row->image_height); }, $rows),
            'next' => $hasMore ? (int)end($rows)->file_id : null,
        ]]);
    }

    public function index_post($key = 0)
    {
        $config = $this->config->item('page_image_upload_config') ?: $this->config->item('thumbnail_upload_config');
        $maxBytes = Page_image::maxBytes($config);
        // 서버의 요청 한도를 넘으면 PHP 가 본문을 버려 파일이 없는 요청으로 보인다
        if(POST_MAX_SIZE > 0 && (int)$this->input->server('CONTENT_LENGTH') > POST_MAX_SIZE) $this->refuseSize($maxBytes);
        $file = $_FILES['image'] ?? null;
        if(count($_FILES) !== 1 || !is_string($file['name'] ?? null)) $this->refuse([['path' => 'image', 'message' => 'exactly one file named image is required']]);
        if(in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > $maxBytes) $this->refuseSize($maxBytes);
        if($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) $this->refuse([['path' => 'image', 'message' => 'the file did not arrive']], 'broken');

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $image = in_array($extension, Page_image::extensions($config), true) ? Page_image::read(file_get_contents($file['tmp_name']), $extension) : ['error' => 'type'];
        $messages = [
            'type' => 'only '.implode(', ', Page_image::extensions($config)).', and the content must match the extension',
            'pixels' => 'no more than '.Page_image::MAX_SIDE.' pixels on a side and '.Page_image::MAX_PIXELS.' in all',
            'broken' => 'the image file is damaged',
        ];
        if(isset($image['error'])) $this->refuse([['path' => 'image', 'message' => $messages[$image['error']]]], $image['error']);

        // 방문자의 페이지에서 열리지 않을 주소면 올리지 않는다. CSP 의 img-src 는 https 만 연다
        $this->load->library('storage');
        if($this->storage->isS3() && strpos($this->storage->url(Page_image::DIR), 'https://') !== 0) {
            $this->refuse([['path' => 'image', 'message' => 'STORAGE_URL must be an https address']], 'storage', RestController::HTTP_INTERNAL_SERVER_ERROR);
        }
        $saved = $this->store($config, $image);
        if($saved === null) $this->refuse([['path' => 'image', 'message' => 'the image could not be saved']], 'save', RestController::HTTP_INTERNAL_SERVER_ERROR);
        $this->response(['code' => DATA_CREATED, 'data' => $saved]);
    }

    /** 정리한 이미지를 저장소와 tbl_file 에 넣는다. 까닭은 로그에만 남긴다. 실패하면 null */
    private function store(array $config, array $image): ?array
    {
        $file = $_FILES['image'];
        if(file_put_contents($file['tmp_name'], $image['bytes']) !== strlen($image['bytes'])) return null;
        $_FILES['image']['size'] = strlen($image['bytes']);
        if(!mb_check_encoding($file['name'], 'UTF-8')) $_FILES['image']['name'] = 'image.'.pathinfo($file['name'], PATHINFO_EXTENSION);

        $path = Page_image::DIR.date('Y').'/';
        make_directory($path);
        $this->load->library('upload');
        $this->upload->initialize(['upload_path' => $path, 'encrypt_name' => true, 'overwrite' => false, 'file_ext_tolower' => true] + $config);
        if(!$this->upload->do_upload('image')) {
            log_message('error', 'PageImages: '.strip_tags($this->upload->display_errors()));
            return null;
        }
        $data = ['image_width' => $image['width'], 'image_height' => $image['height'], 'image_size_str' => "width=\"{$image['width']}\" height=\"{$image['height']}\""] + $this->upload->data();
        if(!$this->Model_File->addData($data)) {
            $this->storage->delete($data['file_link']);
            return null;
        }
        return $this->describe($data['file_link'], $data['client_name'], $image['width'], $image['height']);
    }

    /** 편집기가 받는 모양. 번호와 저장 경로는 주지 않는다 */
    private function describe(string $key, string $name, int $width, int $height): array
    {
        return ['url' => Page_image::address($this->storage, $key), 'name' => $name, 'width' => $width, 'height' => $height];
    }

    private function refuseSize(int $maxBytes): void
    {
        $this->refuse([['path' => 'image', 'message' => "no more than {$maxBytes} bytes"]], 'too_large', RestController::HTTP_REQUEST_ENTITY_TOO_LARGE);
    }
}

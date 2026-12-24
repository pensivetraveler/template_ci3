<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Page_applier.php';
require_once APPPATH.'libraries/Page_draft.php';
require_once APPPATH.'traits/PageEditorApiTrait.php';

/**
 * 시각 빌더의 화면 초안 (빌더-213, docs/builder/v6-visual-builder.md 3-9). 화면은 언제나 ?class=&method= 로 가리킨다
 *  - GET    열기. 초안이 없으면 파일 값(draft_id null, row_version 0). 아무것도 저장하지 않는다
 *  - PUT    저장. JSON {draft_id, row_version, base_hash, screen: {seo, sections, widgets}}
 *  - DELETE 버리기. &draft_id=&row_version=
 * 편집 권한과 요청이 온 곳은 PageEditorApiTrait 가 본다.
 * 빌더의 나머지 엔드포인트(복제·내보내기 등)는 열지 않는다. 사이트 공통 모양의 초안(SiteDrafts)이 이 클래스를 이어 쓴다: 다른 것은 protected 함수뿐이다
 */
class PageDrafts extends Common
{
    use PageEditorApiTrait;

    /** 지금은 사용자 페이지의 주소(/api/*)만. 관리자 화면은 v8 */
    private const PLATFORM = 'web';
    private const LOCATION = 'draft';
    /** 적용하는 JSON 에서 초안의 이름 (Page_applier) */
    protected const APPLY_TYPE = 'screen';

    // 메뉴 권한 대신 canEditPage 로 본다 (관리자 주소도 checkPlatformAccess 를 지나 닫힌다)
    protected array $permissionFlags = [];

    function __construct()
    {
        parent::__construct();

        $this->load->model('Model_Page_Draft', 'Model');
    }

    public function _remap($object_called, $arguments = [])
    {
        if($object_called !== 'index' || count($arguments) || !in_array(strtolower($this->input->method()), ['get', 'put', 'delete'], true)) show_404();
        parent::_remap($object_called, $arguments);
    }

    /** 표에서 이 화면을 찾는 값 */
    protected function screenKey(): array
    {
        return ['platform' => self::PLATFORM, 'class' => $this->requestedName('class'), 'method' => $this->requestedName('method')];
    }

    /**
     * 화면의 메서드 설정(파일 값). 설정이나 컨트롤러가 없는 화면은 404.
     * widgets 를 적지 않은 화면(목록·폼 등 정해진 모양)은 고칠 블록이 없어 422 — 빈 목록([])이라도 적혀 있으면 연다
     */
    protected function getScreenConfig(array $key): array
    {
        $config = ($this->config->item('route_config') ?: [])[$key['class']]['methods'][$key['method']] ?? null;
        $controllers = array_map(function ($file) { return strtolower(basename($file, '.php')); }, glob(APPPATH.'controllers/'.self::PLATFORM.'/[!.]*.php') ?: []);
        if(!is_array($config) || !in_array(strtolower($key['class']), $controllers, true)) show_404();
        if(!is_array($config['widgets'] ?? null)) $this->refuse([['path' => 'widgets', 'message' => 'this screen has no widgets - it cannot be edited']], 'no_widgets');
        return $config;
    }

    public function index_get($key = 0)
    {
        $key = $this->screenKey();
        $config = $this->getScreenConfig($key);
        $this->sendDraft($key, $config, $this->Model->findScreen(...array_values($key)), DATA_RETRIEVED);
    }

    public function index_put($key = 0)
    {
        $key = $this->screenKey();
        $config = $this->getScreenConfig($key);
        $body = $this->readBody();

        [$screen, $issues] = $this->readScreen($body['screen'], $key, $config);
        $errors = $this->pickIssues($issues, 'error');
        if(count($errors)) $this->refuse($errors);
        $doc = $this->encodeScreen($screen);
        // 정화가 글자를 늘릴 수 있어(& → &amp;) 저장할 것도 본다
        if(strlen($doc) > Page_draft::MAX_BYTES) $this->refuseSize();

        $userId = (int)$this->session->userdata('user_id');
        if($body['draft_id'] === null) {
            // 연 뒤에 파일이 바뀌었으면 옛 원본에서 고친 것이다
            $hash = $this->getFileHash($config);
            if($body['base_hash'] !== $hash) $this->refuse([['path' => 'base_hash', 'message' => 'the file changed after the screen was opened']], 'file_changed', RestController::HTTP_CONFLICT);
            $isSaved = $this->Model->insertDraft($key, $doc, $hash, $userId);
        }else{
            // 파일에 적용한 초안을 이어 고치면 지금 파일에서 시작한 것이 된다. 그대로 두면 다음에 적용할 때 "파일이 바뀌었다"로 멈춘다
            $row = $this->Model->findScreen(...array_values($key));
            $isSameRow = $row && [(int)$row->draft_id, (int)$row->row_version] === [$body['draft_id'], $body['row_version']];
            $isSaved = $this->Model->updateDraft($key, $body['draft_id'], $body['row_version'], $doc, $userId, $isSameRow && $this->isApplied($config, $row) ? $this->getFileHash($config) : null);
        }
        if(!$isSaved) $this->refuseConflict();

        $this->sendDraft($key, $config, $this->Model->findScreen(...array_values($key)), DATA_EDITED, $this->pickIssues($issues, 'warning'));
    }

    /** 받은 화면을 정화하고 검사한다: [화면, 문제 목록]. 내용을 볼 수 없는 것은 여기서 거절한다 */
    protected function readScreen(array $screen, array $key, array $config): array
    {
        $errors = Page_draft::refuse($screen);
        if(count($errors)) $this->refuse($errors);
        $screen = Page_draft::clean($screen);
        return [$screen, Page_draft::check($screen, $this->config->config, self::PLATFORM, $key['class'], $key['method'])];
    }

    /** 저장할 JSON */
    protected function encodeScreen(array $screen): string
    {
        return Page_draft::encode($screen, self::PLATFORM);
    }

    protected function getFileHash(array $config): string
    {
        return Page_draft::hash($config);
    }

    /** 파일의 값 가운데 초안이 되는 것 */
    protected function readFile(array $config): array
    {
        return Page_draft::fromMethod($config);
    }

    /** 저장된 초안. 읽을 수 없으면 null */
    protected function readDraft(array $config, object $row): ?array
    {
        return Page_draft::decode($row->doc);
    }

    /** 편집을 시작한 뒤 파일이 이 초안의 값으로 바뀌었는지 (page_apply·resource_apply) */
    private function isApplied(array $config, object $row): bool
    {
        if($row->base_hash === $this->getFileHash($config)) return false;
        $draft = $this->readDraft($config, $row);
        $this->load->library('storage');
        $this->load->helper('builder/builder_page');
        return $draft !== null && Page_applier::fromConfig($this->storage, $this->config)->isApplied(static::APPLY_TYPE, $draft, $this->readFile($config));
    }

    /** 답에 넣을 {screen, warnings}: 초안의 값, 없으면 파일 값. 저장된 초안을 읽을 수 없으면 null */
    protected function describeScreen(array $config, ?object $row, array $warnings): ?array
    {
        $screen = $row ? $this->readDraft($config, $row) : $this->readFile($config);
        return $screen === null ? null : ['screen' => Page_draft::keepObjects($screen), 'warnings' => $warnings];
    }

    /** 파일에서 사라진 화면의 초안도 버릴 수 있게 화면 설정은 보지 않는다 */
    public function index_delete($key = 0)
    {
        $key = $this->screenKey();
        $values = [];
        foreach (['draft_id', 'row_version'] as $name) {
            $value = $this->input->get($name);
            if(!is_string($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', $value)) $this->refuse([['path' => $name, 'message' => 'must be a positive integer']]);
            $values[] = (int)$value;
        }
        if(!$this->Model->findScreen(...array_values($key))) show_404();
        if(!$this->Model->deleteDraft($key, ...$values)) $this->refuseConflict();
        $this->response(['code' => DATA_DELETED]);
    }

    /** 저장 요청의 본문. draft_id 가 null 이면 첫 저장이다 */
    private function readBody(): array
    {
        $raw = (string)$this->input->raw_input_stream;
        if(strlen($raw) > Page_draft::MAX_BYTES) $this->refuseSize();
        $isJson = preg_match('#^application/json\s*(?:;|$)#i', (string)$this->input->server('CONTENT_TYPE'));
        $body = $isJson ? json_decode($raw, true) : null;
        if(!is_array($body)) $this->refuse([['path' => '', 'message' => 'the body must be a JSON object']]);

        $errors = [];
        foreach (array_diff(array_map('strval', array_keys($body)), ['draft_id', 'row_version', 'base_hash', 'screen']) as $name) $errors[] = ['path' => $name, 'message' => 'unknown key'];
        $body += ['draft_id' => null, 'row_version' => 0, 'base_hash' => null, 'screen' => null];
        $isFirst = $body['draft_id'] === null;
        if(!$isFirst && (!is_int($body['draft_id']) || $body['draft_id'] < 1)) $errors[] = ['path' => 'draft_id', 'message' => 'must be a positive integer, or null for the first save'];
        if(!is_int($body['row_version']) || ($isFirst ? $body['row_version'] !== 0 : $body['row_version'] < 1)) $errors[] = ['path' => 'row_version', 'message' => 'must be the row_version of the opened draft'];
        if($isFirst && !is_string($body['base_hash'])) $errors[] = ['path' => 'base_hash', 'message' => 'required for the first save'];
        if(!is_array($body['screen'])) $errors[] = ['path' => 'screen', 'message' => 'must be an object'];
        if(count($errors)) $this->refuse($errors);
        return $body;
    }

    /** file_hash 가 base_hash 와 다르면 편집을 시작한 뒤 파일이 바뀐 것이다. 이 초안을 적용해서 바뀐 것이면 is_applied */
    private function sendDraft(array $key, array $config, ?object $row, int $code, array $warnings = []): void
    {
        $fileHash = $this->getFileHash($config);
        $screen = $this->describeScreen($config, $row, $warnings);
        if($screen === null) $this->response(['code' => INTERNAL_SERVER_ERROR]);

        $this->response(['code' => $code, 'data' => $key + [
            'draft_id' => $row ? (int)$row->draft_id : null,
            'row_version' => $row ? (int)$row->row_version : 0,
            'base_hash' => $row ? $row->base_hash : $fileHash,
            'file_hash' => $fileHash,
            'is_applied' => $row !== null && $this->isApplied($config, $row),
            'saved_dt' => $row ? ($row->updated_dt ?? $row->created_dt) : null,
        ] + $screen]);
    }

    protected function pickIssues(array $issues, string $level): array
    {
        $picked = [];
        foreach ($issues as $issue) if($issue['level'] === $level) $picked[] = ['path' => $issue['path'], 'message' => $issue['message']];
        return $picked;
    }

    private function refuseSize(): void
    {
        $this->refuse([['path' => '', 'message' => 'no more than '.Page_draft::MAX_BYTES.' bytes']], 'too_large', RestController::HTTP_REQUEST_ENTITY_TOO_LARGE);
    }

    private function refuseConflict(): void
    {
        $this->refuse([['path' => 'row_version', 'message' => 'someone else changed this draft']], 'conflict', RestController::HTTP_CONFLICT);
    }
}

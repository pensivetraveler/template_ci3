<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/PageDrafts.php';

/**
 * 시각 빌더의 게시·이력·되돌리기 (빌더-290, docs/builder/v6-visual-builder.md 3-4·3-6). 고객사 단계(PAGE_EDITOR=publish)에만 있다. 화면은 ?class=&method= 로 가리킨다
 *  - GET  이력, 새것부터. &before= 앞 응답의 next
 *  - POST 저장된 초안을 게시하고 그 초안을 지운다. JSON {draft_id, row_version, base_hash, published_id, memo}
 *  - PUT  되돌리기: 옛 게시의 내용을 새 행으로 더한다. JSON {publish_id, published_id, memo}. publish_id 가 null 이면 처음 디자인(파일 그대로)
 * POST·PUT 의 답은 초안 API 와 같은, 게시한 뒤의 화면이다. published_id 는 편집 화면이 알고 있는 지금 게시로, 그사이 다른 사람이 게시했으면 409 다.
 * 이력은 더하기만 한다. 고치거나 지우는 길은 없다
 */
class PagePublishes extends PageDrafts
{
    private const PAGE_SIZE = 20;
    private const MAX_MEMO = 255;

    public function _remap($object_called, $arguments = [])
    {
        if($object_called !== 'index' || count($arguments) || !in_array(strtolower($this->input->method()), ['get', 'post', 'put'], true)) show_404();
        Common::_remap($object_called, $arguments);
    }

    protected function canEditRequest(): bool
    {
        return page_editor_mode() === 'publish' && parent::canEditRequest();
    }

    public function index_get($key = 0)
    {
        $key = $this->screenKey();
        $this->getScreenConfig($key);
        $before = $this->input->get('before') ?? '0';
        if(!is_string($before) || !preg_match('/^[0-9]{1,18}$/D', $before)) $this->refuse([['path' => 'before', 'message' => 'must be the next of the previous page']]);

        $latest = $this->Model_Page_Publish->findLatest($key);
        $rows = $this->Model_Page_Publish->findHistory($key, (int)$before, self::PAGE_SIZE + 1);
        $hasMore = count($rows) > self::PAGE_SIZE;
        $rows = array_slice($rows, 0, self::PAGE_SIZE);
        $this->response(['code' => DATA_RETRIEVED, 'data' => [
            'versions' => array_map(function (object $row) use ($latest): array {
                return [
                    'publish_id' => (int)$row->publish_id,
                    'created_dt' => $row->created_dt,
                    'name' => (string)$row->name,
                    'memo' => (string)$row->memo,
                    'changes' => Page_publish::count(Page_publish::decode($row->doc) ?? []),
                    'is_current' => $latest !== null && (int)$latest->publish_id === (int)$row->publish_id,
                ];
            }, $rows),
            'next' => $hasMore ? (int)end($rows)->publish_id : null,
        ]]);
    }

    public function index_post($key = 0)
    {
        $key = $this->screenKey();
        $config = $this->getScreenConfig($key);
        $body = $this->readJson(['draft_id', 'row_version', 'base_hash', 'published_id', 'memo']);
        $errors = $this->findDraftErrors($body);
        if($body['draft_id'] === null) $errors = [['path' => 'draft_id', 'message' => 'save a draft first']];
        $errors = array_merge($errors, $this->findPublishErrors($body));
        if(count($errors)) $this->refuse($errors);

        $this->checkFileHash($body['base_hash'], $config);
        $latest = $this->Model_Page_Publish->findLatest($key, true);
        $this->checkPublished($latest, $body['published_id']);
        $row = $this->Model->findScreen(...array_values($key));
        if(!$row || [(int)$row->draft_id, (int)$row->row_version] !== [$body['draft_id'], $body['row_version']]) $this->refuseConflict();

        // 저장할 때 본 것도 다시 본다. 그 뒤에 파일이나 블록 정의가 바뀌었을 수 있다
        $overrides = $this->readDraftOverrides($row);
        $file = $this->readFile($config);
        $errors = $this->findNewErrors(Page_publish::merge($file, $overrides, new Resource_checker(null, null, $key['platform'])), $file, $key);
        if(count($errors)) $this->refuse($errors);
        $doc = Page_publish::encode($overrides, $file);
        if($doc !== null && strlen($doc) > Page_draft::MAX_BYTES) $this->refuseSize();
        if(Page_draft::isSame($overrides, $this->readPublished($latest))) $this->refuseSame();

        // 초안을 남기면 되돌린 뒤에 옛 값에서 이어 고치게 된다. 읽은 뒤에 다른 사람이 저장했으면 지워지지 않는다
        if(!$this->Model->deleteDraft($key, $body['draft_id'], $body['row_version'])) $this->refuseConflict();
        $this->publish($key, $config, $doc, $body['memo']);
    }

    public function index_put($key = 0)
    {
        $key = $this->screenKey();
        $config = $this->getScreenConfig($key);
        $body = $this->readJson(['publish_id', 'published_id', 'memo']);
        $errors = $this->findPublishErrors($body);
        if($body['publish_id'] !== null && (!is_int($body['publish_id']) || $body['publish_id'] < 1)) $errors[] = ['path' => 'publish_id', 'message' => 'must be a number in the history, or null for the file'];
        if(count($errors)) $this->refuse($errors);

        $latest = $this->Model_Page_Publish->findLatest($key, true);
        $this->checkPublished($latest, $body['published_id']);
        $doc = null;
        if($body['publish_id'] !== null) {
            $version = $this->Model_Page_Publish->findVersion($key, $body['publish_id']);
            if(!$version) $this->refuse([['path' => 'publish_id', 'message' => 'no such version of this screen']]);
            $doc = $version->doc;
            if(Page_publish::decode($doc) === null) $this->refuse([['path' => 'publish_id', 'message' => 'this version cannot be read']]);
        }
        if($doc === ($latest->doc ?? null)) $this->refuseSame();
        $this->publish($key, $config, $doc, $body['memo']);
    }

    private function publish(array $key, array $config, ?string $doc, ?string $memo): void
    {
        $memo = trim((string)$memo);
        $this->Model_Page_Publish->addVersion($key, $doc, $memo === '' ? null : $memo, (int)$this->session->userdata('user_id'));
        $this->sendDraft($key, $config, $this->Model->findScreen(...array_values($key)), DATA_CREATED);
    }

    private function findPublishErrors(array $body): array
    {
        $errors = [];
        if(!is_int($body['published_id'])) $errors[] = ['path' => 'published_id', 'message' => 'must be the published_id of the opened screen'];
        if($body['memo'] !== null && (!is_string($body['memo']) || mb_strlen($body['memo']) > self::MAX_MEMO || preg_match('/[\x00-\x1F\x7F]/', $body['memo']))) $errors[] = ['path' => 'memo', 'message' => 'one line, no more than '.self::MAX_MEMO.' characters'];
        return $errors;
    }

    private function refuseSame(): void
    {
        $this->refuse([['path' => '', 'message' => 'this is what visitors already see']], 'same');
    }
}

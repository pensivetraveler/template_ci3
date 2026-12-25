<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Page_applier.php';
require_once APPPATH.'libraries/Page_draft.php';
require_once APPPATH.'libraries/Page_publish.php';
require_once APPPATH.'traits/PageEditorApiTrait.php';

/**
 * 시각 빌더의 화면 초안 (빌더-213, docs/builder/v6-visual-builder.md 3-9). 화면은 언제나 ?class=&method= 로 가리킨다
 *  - GET    열기. 초안이 없으면 파일 값(draft_id null, row_version 0). 아무것도 저장하지 않는다
 *  - PUT    저장. JSON {draft_id, row_version, base_hash, screen: {seo, sections, widgets}}. save_id 를 함께 보내면 그 초안의 답에 그대로 있다(답을 잃은 저장을 알아보는 번호)
 *  - DELETE 버리기. &draft_id=&row_version=
 * 고객사 단계(PAGE_EDITOR=publish)에서는 블록의 overridable 인 값만 받고, 답의 screen 은 언제나 지금 파일 위에 고친 값을 덮은 것이다(Page_publish).
 * 첫 저장에는 연 화면의 게시 번호 published_id 도 보낸다. 답의 drift 는 파일이 바뀌어 사람이 고를 값들이고(Page_publish::findDrift),
 * screen 대신 choice {id, name, action: keep|discard} 를 보내면 그 값 하나에 고른 것을 초안에 저장한다. 값과 base 는 받지 않는다
 * 편집 권한과 요청이 온 곳은 PageEditorApiTrait 가 본다.
 * 빌더의 나머지 엔드포인트(복제·내보내기 등)는 열지 않는다. 사이트 공통 모양의 초안(SiteDrafts)과 게시(PagePublishes)가 이 클래스를 이어 쓴다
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
        if($this->isPublishStage()) $this->load->model('Model_Page_Publish');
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
        $config = $this->findScreenConfig();
        if($config === null) show_404();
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
        if($this->isPublishStage()) $this->saveOverrides($key, $config, $body);

        [$screen, $issues] = $this->readScreen($body['screen'], $key, $config);
        $errors = $this->pickIssues($issues, 'error');
        if(count($errors)) $this->refuse($errors);
        $doc = $this->addSaveId($this->encodeScreen($screen), $body['save_id']);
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

    /** 고객사 단계인지. 사이트 공통 모양에는 고객사 단계가 없다(canEditSite) */
    private function isPublishStage(): bool
    {
        return page_editor_mode() === 'publish';
    }

    /** 고객사 단계의 저장. 화면을 통째로 받지만 파일과 다른 값만 남기고, 바꿀 수 없는 것이 다르면 저장하지 않는다 */
    private function saveOverrides(array $key, array $config, array $body): void
    {
        $file = $this->readFile($config);
        $this->checkFileHash($body['base_hash'], $config);
        $row = $this->Model->findScreen(...array_values($key));
        $isFirst = $body['draft_id'] === null;
        if($isFirst) {
            if($row) $this->refuseConflict();
            $latest = $this->Model_Page_Publish->findLatest($key);
            $this->checkPublished($latest, $body['published_id']);
            $previous = $this->readPublished($latest);
        }else{
            if(!$row || [(int)$row->draft_id, (int)$row->row_version] !== [$body['draft_id'], $body['row_version']]) $this->refuseConflict();
            $previous = $this->readDraftOverrides($row);
        }

        $checker = new Resource_checker(null, null, self::PLATFORM);
        if($body['choice'] !== null) {
            [$overrides, $errors] = Page_publish::resolve($file, $previous, $body['choice'], $checker, $this->getPositionIds($key));
        }else{
            $errors = Page_draft::refuse($body['screen']);
            if(count($errors)) $this->refuse($errors);
            [$overrides, $errors] = Page_publish::fromScreen($file, Page_draft::clean($body['screen']), $previous, $checker, $this->getPositionIds($key));
        }
        if(count($errors)) $this->refuse($errors);

        $screen = Page_publish::merge($file, $overrides, $checker);
        $errors = $this->findNewErrors($screen, $file, $key);
        if(count($errors)) $this->refuse($errors);
        $doc = $this->addSaveId(Page_publish::encodeDraft($screen, $overrides), $body['save_id']);
        if(strlen($doc) > Page_draft::MAX_BYTES) $this->refuseSize();

        $userId = (int)$this->session->userdata('user_id');
        $hash = $this->getFileHash($config);
        $isSaved = $isFirst ? $this->Model->insertDraft($key, $doc, $hash, $userId) : $this->Model->updateDraft($key, $body['draft_id'], $body['row_version'], $doc, $userId, $hash);
        if(!$isSaved) $this->refuseConflict();
        $this->sendDraft($key, $config, $this->Model->findScreen(...array_values($key)), DATA_EDITED);
    }

    /** 파일에 id 가 없어 순서로 붙인 id */
    private function getPositionIds(array $key): array
    {
        return $this->resourceLoader->positionIds["{$key['class']}/{$key['method']}"] ?? [];
    }

    /** 파일에 원래 있던 문제가 아니라 고친 값에서 나온 오류. 개발자의 설정 문제로 고객사의 저장이 막히지 않게 한다 */
    protected function findNewErrors(array $screen, array $file, array $key): array
    {
        $check = function (array $value) use ($key): array {
            return $this->pickIssues(Page_draft::check($value, $this->config->config, self::PLATFORM, $key['class'], $key['method']), 'error');
        };
        $old = $check($file);
        return array_values(array_filter($check($screen), function (array $error) use ($old): bool { return !in_array($error, $old, true); }));
    }

    /** 고치는 동안 배포로 파일이 바뀌었으면 받지 않는다. 옛 파일의 값이 고객사가 고친 값으로 남는다 */
    protected function checkFileHash($hash, array $config): void
    {
        if($hash !== $this->getFileHash($config)) $this->refuse([['path' => 'base_hash', 'message' => 'the file changed after the screen was opened']], 'file_changed', RestController::HTTP_CONFLICT);
    }

    /** 연 뒤에 다른 사람이 게시하거나 되돌렸으면 받지 않는다 */
    protected function checkPublished(?object $latest, $publishedId): void
    {
        if(($latest ? (int)$latest->publish_id : 0) !== $publishedId) $this->refuse([['path' => 'published_id', 'message' => 'someone else published this screen']], 'published', RestController::HTTP_CONFLICT);
    }

    /** 게시한 값. 읽을 수 없는 행은 그릴 때처럼 없는 것으로 본다 */
    protected function readPublished(?object $latest): array
    {
        return $latest ? Page_publish::decode($latest->doc) ?? [] : [];
    }

    /** 고객사 단계에서 저장한 초안의 값. 개발자 단계의 초안(운영으로 옮긴 DB 에 남은 것)은 블록이 다를 수 있어 이어 쓰지 않는다 */
    protected function readDraftOverrides(object $row): array
    {
        $overrides = Page_publish::decodeDraft($row->doc);
        if($overrides === null) $this->refuse([['path' => 'draft_id', 'message' => 'this draft was made in the developer stage - discard it first']], 'other_stage', RestController::HTTP_CONFLICT);
        return $overrides;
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

    /**
     * 파일에서 사라진 화면의 초안도 버릴 수 있다. 여는 등급을 알 수 없으므로 시스템 관리자만이다.
     * 사이트 공통 모양(SiteDrafts)은 화면 설정이 없어 늘 이 경우이고, 앞에서 이미 시스템 관리자만 지난다(canEditSite)
     */
    public function index_delete($key = 0)
    {
        $key = $this->screenKey();
        $config = ($this->config->item('route_config') ?: [])[$key['class']]['methods'][$key['method']] ?? null;
        if(!(is_array($config) ? $this->canEditScreen($config) : $this->session->userdata('user_cd') === 'USR000')) show_404();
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

    /** 저장 요청의 번호를 저장할 JSON 에 함께 적는다. 화면의 값이 아니라 Page_draft::decode 등은 읽지 않는다 */
    private function addSaveId(string $doc, ?string $saveId): string
    {
        return $saveId === null ? $doc : substr($doc, 0, -1).',"save_id":"'.$saveId.'"}';
    }

    /** 이 초안을 저장한 요청의 번호. 보내지 않은 저장이면 null */
    private function readSaveId(?object $row): ?string
    {
        $doc = $row ? json_decode($row->doc, true) : null;
        return is_string($doc['save_id'] ?? null) ? $doc['save_id'] : null;
    }

    /** 저장 요청의 본문 */
    private function readBody(): array
    {
        $body = $this->readJson(array_merge(['draft_id', 'row_version', 'base_hash', 'save_id', 'screen'], $this->isPublishStage() ? ['published_id', 'choice'] : []));
        $errors = $this->findDraftErrors($body);
        if($body['save_id'] !== null && (!is_string($body['save_id']) || !preg_match('/^[a-z0-9]{8,40}$/D', $body['save_id']))) $errors[] = ['path' => 'save_id', 'message' => 'must be 8 to 40 characters of a-z and 0-9'];
        if(($body['draft_id'] === null || $this->isPublishStage()) && !is_string($body['base_hash'])) $errors[] = ['path' => 'base_hash', 'message' => 'must be the base_hash of the opened screen'];
        if($this->isPublishStage() && $body['draft_id'] === null && !is_int($body['published_id'])) $errors[] = ['path' => 'published_id', 'message' => 'must be the published_id of the opened screen'];
        if(($body['choice'] ?? null) !== null) {
            if($body['screen'] !== null) $errors[] = ['path' => 'screen', 'message' => 'send either screen or choice'];
            if(!$this->isChoice($body['choice'])) $errors[] = ['path' => 'choice', 'message' => 'must be {id, name, action: keep or discard}'];
        }elseif(!is_array($body['screen'])) $errors[] = ['path' => 'screen', 'message' => 'must be an object'];
        if(count($errors)) $this->refuse($errors);
        return $body;
    }

    /** 어느 값을 어떻게 할지만 받는다. 값이나 base 가 섞이면 거절한다 */
    private function isChoice($choice): bool
    {
        return is_array($choice) && count($choice) === 3 && is_string($choice['id'] ?? null) && is_string($choice['name'] ?? null) && in_array($choice['action'] ?? null, ['keep', 'discard'], true);
    }

    /** 요청의 JSON 본문. 모르는 키는 거절하고 빠진 키는 null 로 채운다 */
    protected function readJson(array $names): array
    {
        $raw = (string)$this->input->raw_input_stream;
        if(strlen($raw) > Page_draft::MAX_BYTES) $this->refuseSize();
        $isJson = preg_match('#^application/json\s*(?:;|$)#i', (string)$this->input->server('CONTENT_TYPE'));
        $body = $isJson ? json_decode($raw, true) : null;
        if(!is_array($body)) $this->refuse([['path' => '', 'message' => 'the body must be a JSON object']]);

        $errors = [];
        foreach (array_diff(array_map('strval', array_keys($body)), $names) as $name) $errors[] = ['path' => $name, 'message' => 'unknown key'];
        if(count($errors)) $this->refuse($errors);
        return $body + array_fill_keys($names, null);
    }

    /** 초안의 번호와 판. 번호가 null 이면 첫 저장이다 */
    protected function findDraftErrors(array $body): array
    {
        $errors = [];
        $body['row_version'] = $body['row_version'] ?? 0;
        $isFirst = $body['draft_id'] === null;
        if(!$isFirst && (!is_int($body['draft_id']) || $body['draft_id'] < 1)) $errors[] = ['path' => 'draft_id', 'message' => 'must be a positive integer, or null for the first save'];
        if(!is_int($body['row_version']) || ($isFirst ? $body['row_version'] !== 0 : $body['row_version'] < 1)) $errors[] = ['path' => 'row_version', 'message' => 'must be the row_version of the opened draft'];
        return $errors;
    }

    /** file_hash 가 base_hash 와 다르면 편집을 시작한 뒤 파일이 바뀐 것이다. 이 초안을 적용해서 바뀐 것이면 is_applied */
    protected function sendDraft(array $key, array $config, ?object $row, int $code, array $warnings = []): void
    {
        $fileHash = $this->getFileHash($config);
        if($this->isPublishStage()) $this->sendOverrides($key, $config, $row, $code);
        $screen = $this->describeScreen($config, $row, $warnings);
        if($screen === null) $this->response(['code' => INTERNAL_SERVER_ERROR]);

        $this->response(['code' => $code, 'data' => $key + [
            'draft_id' => $row ? (int)$row->draft_id : null,
            'row_version' => $row ? (int)$row->row_version : 0,
            'save_id' => $this->readSaveId($row),
            'base_hash' => $row ? $row->base_hash : $fileHash,
            'file_hash' => $fileHash,
            'is_applied' => $row !== null && $this->isApplied($config, $row),
            'saved_dt' => $row ? ($row->updated_dt ?? $row->created_dt) : null,
        ] + $screen]);
    }

    /**
     * 고객사 단계의 답. 화면은 지금 파일에서 다시 만들므로 base_hash 는 언제나 지금 파일의 것이다.
     * 개발자 단계의 초안이 남아 있으면 is_other_stage 이고, 버려야 고칠 수 있다. closed 는 고칠 수 없는 블록과 까닭이다
     */
    private function sendOverrides(array $key, array $config, ?object $row, int $code): void
    {
        $latest = $this->Model_Page_Publish->findLatest($key);
        $draft = $row ? Page_publish::decodeDraft($row->doc) : null;
        $file = $this->readFile($config);
        $overrides = $draft ?? $this->readPublished($latest);
        $checker = new Resource_checker(null, null, self::PLATFORM);
        $screen = Page_publish::merge($file, $overrides, $checker);
        $hash = $this->getFileHash($config);
        $this->response(['code' => $code, 'data' => $key + [
            'draft_id' => $row ? (int)$row->draft_id : null,
            'row_version' => $row ? (int)$row->row_version : 0,
            'save_id' => $this->readSaveId($row),
            'base_hash' => $hash,
            'file_hash' => $hash,
            'is_applied' => false,
            'is_other_stage' => $row !== null && $draft === null,
            'saved_dt' => $row ? ($row->updated_dt ?? $row->created_dt) : null,
            'published_id' => $latest ? (int)$latest->publish_id : 0,
            'published_dt' => $latest->created_dt ?? null,
            'closed' => (object)Page_publish::findClosed($file, $this->getPositionIds($key)),
            'screen' => Page_draft::keepObjects($screen),
            'drift' => Page_publish::findDrift($file, $overrides, $checker, $this->getPositionIds($key)),
            'warnings' => [],
        ]]);
    }

    protected function pickIssues(array $issues, string $level): array
    {
        $picked = [];
        foreach ($issues as $issue) if($issue['level'] === $level) $picked[] = ['path' => $issue['path'], 'message' => $issue['message']];
        return $picked;
    }

    protected function refuseSize(): void
    {
        $this->refuse([['path' => '', 'message' => 'no more than '.Page_draft::MAX_BYTES.' bytes']], 'too_large', RestController::HTTP_REQUEST_ENTITY_TOO_LARGE);
    }

    protected function refuseConflict(): void
    {
        $this->refuse([['path' => 'row_version', 'message' => 'someone else changed this draft']], 'conflict', RestController::HTTP_CONFLICT);
    }
}

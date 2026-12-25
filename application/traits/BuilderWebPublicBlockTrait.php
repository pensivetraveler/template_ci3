<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 공개 데이터를 서버에서 그리는 블록: block.repeat 의 resource 와 block.record (controllers/web/Common.php, docs/builder/components.md 7-17)
 *
 * - 행과 칸은 Public_reader 만 고른다(public 섹션). 여기서 조건을 더하거나 풀지 않는다
 * - 요청에서 읽는 것은 목록의 page·search·sort 와 주소의 키(레코드, 목록의 filter)뿐이다. 링크에는 Public_reader 가 돌려준 값만 옮긴다
 */
trait BuilderWebPublicBlockTrait
{
    /** 이 화면에서 page·search·sort 를 받는 목록의 widget id. 하나뿐이라 목록끼리 섞이지 않는다 */
    private string $pagingBlock = '';

    /** 정의의 prepare: 적은 항목은 바탕 클래스가, 공개 리소스의 행은 여기서 같은 모양의 items 로 만든다 */
    protected function prepareBlockRepeat(array $settings, string $id): ?array
    {
        if(($settings['resource'] ?? '') === '') return parent::prepareBlockRepeat($settings, $id);
        if(isset($settings['items'])) return $this->skipBlock("widget '{$id}' : use items or resource, not both");
        $section = $this->getBoundSection($settings, $id);
        if($section === null) return null;

        // fragment 는 블록 하나만 따로 그린 것이라 옮겨 갈 주소가 없다 → 첫 쪽만
        $isPaged = ($settings['paging'] ?? false) === true && $this->pagingBlock === '' && $this->fragment === null;
        $request = [];
        if($isPaged) {
            $this->pagingBlock = $id;
            foreach (['page', 'search', 'sort'] as $name) $request[$name] = $this->input->get($name);
        }
        // 주소의 값으로 거르는 목록(/board/3). 틀린 값은 없는 화면이다
        $filter = [];
        $field = $settings['filter'] ?? '';
        if($field !== '') {
            if(!is_string($field) || !in_array($field, $section['fields'], true)) return $this->skipBlock("widget '{$id}' settings.filter is not in the public fields");
            $filter = [$field => $this->publicReader->parseFilter($settings['resource'], $field, $this->getAddressKey())];
            if($filter[$field] === null) $this->denyUnknownScreen();
            // 목록만 따로 그릴 때도 화면이 404 인 주소(닫힌 게시판)는 404 다. 화면에서는 block.record 가 스스로 본다
            foreach ($this->fragment === null ? [] : $this->getScreenWidgets() as $widget) {
                if(($widget['component'] ?? '') === 'block.record' && $this->publicReader->getRecord((string)($widget['settings']['resource'] ?? ''), $this->getAddressKey()) === null) $this->denyUnknownScreen();
            }
        }
        $list = $this->publicReader->getList($settings['resource'], $request, is_int($settings['limit'] ?? null) ? $settings['limit'] : null, $filter, array_map('get_bind_field', array_values($settings['bind'])));
        if($list === null) return $this->skipBlock("widget '{$id}' : resource '{$settings['resource']}' is not public");
        // 끝을 넘은 쪽은 없는 화면이다. 첫 쪽은 비어 있어도 화면이 있다
        if($list['page'] > max(1, $list['pages'])) {
            if($this->draftId !== null) return $this->skipBlock("widget '{$id}' : there is no page {$list['page']}");
            $this->denyUnknownScreen();
        }

        $bind = $settings['bind'];
        $items = array_map(function (array $row) use ($bind, $settings): array {
            $item = ['url' => get_record_path($settings['link'] ?? '', get_bind_value($row, $bind['key'] ?? ''))];
            foreach (['title', 'text', 'image', 'alt', 'key'] as $slot) $item[$slot] = get_bind_value($row, $bind[$slot] ?? '');
            return $item;
        }, $list['rows']);
        if(!$isPaged) return ['items' => $items, 'list' => ['pages' => 1, 'search' => '']];

        // 첫 정렬은 적지 않은 것과 같다
        $sort = $list['sort'] === (string)array_key_first($section['sort'] ?? []) ? '' : $list['sort'];
        $query = array_filter(['search' => $list['search'], 'sort' => $sort], 'strlen');
        // 검색 결과와 순서만 바꾼 것은 검색 엔진에 내지 않는다. 2쪽부터는 내용이 달라 쪽마다 대표 주소가 있다
        if(count($query)) $this->setSeo(['noindex' => true]);
        elseif($list['page'] > 1) $this->canonicalPath .= "?page={$list['page']}";
        // 초안의 쪽·검색도 초안으로 이어진다
        if($this->draftId !== null) $query[$this->isSiteDraft ? 'site_draft' : 'draft'] = (string)$this->draftId;

        return ['items' => $items, 'list' => array_intersect_key($list, ['page' => 1, 'pages' => 1, 'search' => 1]) + [
            'url' => base_url($this->uri->uri_string()), 'query' => $query, 'hasSearch' => !empty($section['search']),
        ]];
    }

    /** 정의의 prepare: 주소의 키로 찾은 레코드 하나. 없는 행·닫힌 행·틀린 키·공개하지 않은 리소스·틀린 bind 는 모두 같은 404. 초안에서는 자리 표시 */
    protected function prepareBlockRecord(array $settings, string $id): ?array
    {
        $key = $this->getAddressKey();
        $row = $this->getBoundSection($settings, $id) === null ? null : $this->publicReader->getRecord($settings['resource'], $key);
        if($row === null) {
            if($this->draftId !== null) return $this->skipBlock("widget '{$id}' : no public record for the key of this address");
            $this->denyUnknownScreen();
        }

        $this->setRecordSeo($row);
        $bind = $settings['bind'];
        $record = [];
        foreach (['title', 'text', 'image', 'alt'] as $slot) $record[$slot] = get_bind_value($row, $bind[$slot] ?? '');
        // html 로 적은 칸만 HTML 이다. 저장할 때 정화했어도 그릴 때 다시 한다
        $isHtml = is_array($bind['text'] ?? null) && ($bind['text']['format'] ?? '') === 'html';
        $record['html'] = $isHtml ? sanitize_rich_html($record['text']) : '';
        if($isHtml) $record['text'] = '';

        $record['files'] = [];
        if(($settings['files'] ?? '') !== '') {
            $path = get_record_path($settings['files'], $key);
            foreach ($path === '' ? [] : $this->publicReader->getFiles($settings['resource'], $key) ?? [] as $file) {
                $record['files'][] = ['name' => $file['name'], 'url' => "{$path}/{$file['file_id']}"];
            }
        }
        $back = is_array($settings['back'] ?? null) ? $settings['back'] : [];
        $record['back'] = get_record_path($back['link'] ?? '', get_bind_value($row, $back['key'] ?? ''));
        return ['record' => $record];
    }

    /** 화면 주소의 마지막 값(/products/item/12, /products/12). CI 는 주소의 값을 풀지 않고 준다. fragment 는 ?key= */
    protected function getAddressKey()
    {
        return $this->fragment === null ? rawurldecode((string)$this->uri->rsegment(3, '')) : $this->input->get('key');
    }

    /** 주소의 키를 쓰는 블록은 화면처럼 Public_reader 가 키를 본다(한글 키도 열리고, 틀린 키는 404). 다른 블록은 바탕 클래스의 규칙 */
    protected function isFragmentKey($key): bool
    {
        $widgets = array_column($this->getScreenWidgets(), null, 'id');
        return is_address_key_block($widgets[(string)$this->uri->rsegment(4, '')] ?? null) || parent::isFragmentKey($key);
    }

    /**
     * 공개 레코드에 달린 파일을 내려보내고 끝낸다. 화면 컨트롤러가 자기 함수에서 부른다(controllers/web/Board.php).
     * 없는·닫힌 레코드, 그 레코드에 달리지 않은 파일, 저장소에 없는 파일은 모두 같은 404. 형식은 늘 octet-stream 이라 브라우저에서 열리지 않는다(nosniff 는 pre_system 훅이 붙인다)
     */
    protected function sendRecordFile(string $resource, $key, $fileId): void
    {
        $this->loadPublicReader();
        $file = $this->publicReader->getFile($resource, is_string($key) ? rawurldecode($key) : $key, $fileId);
        $content = $file === null ? null : $this->readStoredFile($file['path']);
        if($content === null) $this->denyUnknownScreen();

        while (ob_get_level() > 0) ob_end_clean();
        $ascii = preg_replace('/[^\x20-\x7E]|[%"\\\\]/', '_', $file['name']);
        header('Content-Type: application/octet-stream');
        header("Content-Disposition: attachment; filename=\"{$ascii}\"; filename*=UTF-8''".rawurlencode($file['name']));
        header('Content-Length: '.strlen($content));
        header('X-Robots-Tag: noindex');
        // 회원에게만 여는 파일이 공용 캐시에 남지 않게. 공개 게시판도 닫으면 바로 닫혀야 하므로 같다
        header('Cache-Control: private, no-store');
        exit($content);
    }

    private function readStoredFile(string $path): ?string
    {
        $this->load->library('storage');
        try {
            $content = $this->storage->read($this->storage->keyFromUri($path));
        } catch (InvalidArgumentException $e) {
            $content = null;
        }
        if($content === null) log_message('error', "public file is not in the storage: {$path}");
        return $content;
    }

    /** 회원에게 여는 행은 지금 로그인한 사람에게만. 세션은 checkLoggedIn 이 이미 확인했다(등급 변경·탈퇴·다른 곳 로그인). 초안에서는 편집자가 아니라 그 화면의 방문자로 본다 */
    private function loadPublicReader(): void
    {
        $this->load->library('public_reader', null, 'publicReader');
        $this->publicReader->setMember($this->isOpenToViewer('member'));
    }

    /** 블록이 가리키는 public 섹션. 섹션이 없거나 bind 가 fields 밖의 칸을 가리키면 null (로그) */
    private function getBoundSection(array $settings, string $id): ?array
    {
        $resource = $settings['resource'] ?? '';
        $section = is_string($resource) && $resource !== '' ? $this->config->item($this->resourceLoader->entityConfigName('public', $resource)) : null;
        if(!is_array($section) || !is_array($section['fields'] ?? null)) return $this->skipBlock("widget '{$id}' : the resource is not public");

        $errors = get_bind_errors($settings['bind'] ?? null, $section['fields']);
        if(count($errors)) return $this->skipBlock("widget '{$id}' settings.bind.".key($errors).': '.reset($errors));
        $this->loadPublicReader();
        return $section;
    }

    /** 메서드 설정 seo.bind {title|description|image: 칸}: 레코드의 값이 seo 에 적은 값을 덮는다. 빈 값이면 적은 값 그대로 */
    private function setRecordSeo(array $row): void
    {
        $bind = $this->methodConfig['seo']['bind'] ?? [];
        foreach (is_array($bind) ? array_intersect_key($bind, ['title' => 1, 'description' => 1, 'image' => 1]) : [] as $name => $field) {
            $value = get_bind_value($row, $field);
            if(trim($value) === '') continue;
            if($name === 'image') {
                // 업로드 파일의 주소는 요청의 Host 를 따를 수 있다(base_url) → 사이트 안 경로로 바꿔 get_page_meta() 가 APP_URL 을 붙이게
                if(strpos($value, base_url()) === 0) $value = '/'.substr($value, strlen(base_url()));
            }else{
                // 레코드의 글이 'lang:' 으로 시작해도 번역 이름으로 읽지 않게 한다. 앞 공백은 get_page_meta() 가 지운다
                $value = ' '.$value;
            }
            $this->setSeo([$name => $value]);
        }
    }
}

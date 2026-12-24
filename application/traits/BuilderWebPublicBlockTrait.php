<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 공개 데이터를 서버에서 그리는 블록: block.repeat 의 resource 와 block.record (controllers/web/Common.php, docs/builder/components.md 7-17)
 *
 * - 행과 칸은 Public_reader 만 고른다(public 섹션). 여기서 조건을 더하거나 풀지 않는다
 * - 요청에서 읽는 것은 목록의 page·search·sort 와 레코드의 키뿐이다. 링크에는 Public_reader 가 돌려준 값만 옮긴다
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
        $list = $this->publicReader->getList($settings['resource'], $request, is_int($settings['limit'] ?? null) ? $settings['limit'] : null);
        if($list === null) return $this->skipBlock("widget '{$id}' : resource '{$settings['resource']}' is not public");
        // 끝을 넘은 쪽은 없는 화면이다. 첫 쪽은 비어 있어도 화면이 있다
        if($list['page'] > max(1, $list['pages'])) {
            if($this->draftId !== null) return $this->skipBlock("widget '{$id}' : there is no page {$list['page']}");
            $this->denyUnknownScreen();
        }

        $bind = $settings['bind'];
        $items = array_map(function (array $row) use ($bind, $settings): array {
            $item = ['url' => get_record_path($settings['link'] ?? '', get_bind_value($row, $bind['key'] ?? ''))];
            foreach (['title', 'text', 'image', 'alt'] as $slot) $item[$slot] = get_bind_value($row, $bind[$slot] ?? '');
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
        if($this->draftId !== null) $query['draft'] = (string)$this->draftId;

        return ['items' => $items, 'list' => array_intersect_key($list, ['page' => 1, 'pages' => 1, 'search' => 1]) + [
            'url' => base_url($this->uri->uri_string()), 'query' => $query, 'hasSearch' => !empty($section['search']),
        ]];
    }

    /** 정의의 prepare: 주소의 키로 찾은 레코드 하나. 없는 행·닫힌 행·틀린 키·공개하지 않은 리소스·틀린 bind 는 모두 같은 404. 초안에서는 자리 표시 */
    protected function prepareBlockRecord(array $settings, string $id): ?array
    {
        // 화면 주소의 마지막 값(/products/item/12, /products/12). CI 는 주소의 값을 풀지 않고 준다
        $key = $this->fragment === null ? rawurldecode((string)$this->uri->rsegment(3, '')) : $this->input->get('key');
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
        return ['record' => $record];
    }

    /** block.record 의 키는 화면 주소의 키처럼 Public_reader 가 본다(한글 키도 열리고, 틀린 키는 404). 다른 블록은 바탕 클래스의 규칙 */
    protected function isFragmentKey($key): bool
    {
        $components = array_column($this->getScreenWidgets(), 'component', 'id');
        return ($components[(string)$this->uri->rsegment(4, '')] ?? '') === 'block.record' || parent::isFragmentKey($key);
    }

    /** 블록이 가리키는 public 섹션. 섹션이 없거나 bind 가 fields 밖의 칸을 가리키면 null (로그) */
    private function getBoundSection(array $settings, string $id): ?array
    {
        $resource = $settings['resource'] ?? '';
        $section = is_string($resource) && $resource !== '' ? $this->config->item($this->resourceLoader->entityConfigName('public', $resource)) : null;
        if(!is_array($section) || !is_array($section['fields'] ?? null)) return $this->skipBlock("widget '{$id}' : the resource is not public");

        $errors = get_bind_errors($settings['bind'] ?? null, $section['fields']);
        if(count($errors)) return $this->skipBlock("widget '{$id}' settings.bind.".key($errors).': '.reset($errors));
        $this->load->library('public_reader', null, 'publicReader');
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

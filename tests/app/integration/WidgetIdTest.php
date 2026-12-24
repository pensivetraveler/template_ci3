<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 화면 블록(widget)의 고정 id 와 그 id 를 접두로 쓰는 요소 id (빌더-154, componentization-review.md 5-3)
 */
class WidgetIdTest extends ApiTestCase
{
    /** v3 까지 화면마다 하나로 고정돼 있던 id. 블록이 둘이면 겹치므로 남기지 않는다 */
    private const OLD_ID = '/^(form(Record|Filter|Auth|BigCd|BigCfg)|offcanvas(Record|Label|BigCd|BigCfg|BigCfgLabel)|view-container|view(Modal|ModalLabel|Record)|loader|form_(side|page)-.*|filter-.*|formComment|comment-(container|list)|target-comment-.*)$/';

    /** @dataProvider screens */
    public function testScreenUsesWidgetIds(string $class, string $method, string $path, array $widgets, array $ids): void
    {
        self::menuId($class, $method);
        $response = $this->systemAdmin()->request('GET', $path);
        $this->assertSame(200, $response->status, $path);

        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$response->body);
        $xpath = new DOMXPath($dom);

        $actual = [];
        foreach ($xpath->query('//*[@data-widget]') as $node) $actual[] = $node->getAttribute('data-widget');
        sort($actual);
        $this->assertSame($widgets, $actual, "$path 의 widget");
        // 요소마다 설정이 내려간다 (common.WIDGETS)
        foreach ($widgets as $id) {
            $this->assertMatchesRegularExpression('/"'.$id.'":\{"component":/', $response->body);
        }

        $count = [];
        // 개발 모드의 프로파일러 창은 화면 밖 요소라 뺀다
        foreach ($xpath->query('//*[@id][not(ancestor-or-self::*[@id="profilerModal" or @id="errorModal" or @id="codeigniter_profiler"])]') as $node) {
            $id = $node->getAttribute('id');
            $count[$id] = ($count[$id] ?? 0) + 1;
        }
        $this->assertSame([], array_keys(array_filter($count, function ($n) { return $n > 1; })), "$path 에서 겹치는 id");
        $this->assertSame([], preg_grep(self::OLD_ID, array_keys($count)), "$path 에 남은 옛 id");
        foreach ($ids as $id) $this->assertArrayHasKey($id, $count, "$path 의 $id");
    }

    public function screens(): array
    {
        return [
            '목록·필터·사이드 폼' => ['administrators', 'index', '/admin/administrators', ['list-filter', 'list-form', 'list-table'],
                ['list-filter-form', 'list-filter-search_word', 'list-form-form', 'list-form-offcanvas', 'list-form-offcanvas-label', 'list-form-user_id']],
            '등록 폼' => ['articles', 'index', '/admin/articles/add', ['add-form'],
                ['add-form-form', 'add-form-subject', 'add-form-thumbnail-dropzone-wrapper']],
            '글 상세와 댓글' => ['articles', 'index', '/admin/articles/view/1', ['view-detail', 'view-detail-comments'],
                ['view-detail-form', 'view-detail-subject', 'view-detail-content', 'view-detail-comments-form']],
            '시스템 설정(폼 둘)' => ['system', 'sysCfg', '/admin/system/sysCfg', ['big-cfg-form', 'sys-cfg', 'sys-cfg-form'],
                ['sys-cfg-tab-caution', 'big-cfg-form-big_cfg', 'sys-cfg-form-big_cfg', 'big-cfg-form-offcanvas', 'sys-cfg-form-offcanvas']],
            '시스템 코드(폼 둘)' => ['system', 'sysCode', '/admin/system/sysCode', ['big-cd-form', 'list-form', 'list-table', 'sys-code'],
                ['sys-code-tab-caution', 'sys-code-tab-list', 'big-cd-form-big_cd', 'list-form-big_cd', 'big-cd-form-offcanvas', 'list-form-offcanvas']],
            '오류 로그' => ['logs', 'errors', '/admin/logs/errors', ['list-filter', 'list-log'], ['list-filter-form', 'list-filter-on_date']],
            '사용자 접근 로그' => ['logs', 'userAccess', '/admin/logs/userAccess', ['list-filter', 'list-log'], ['list-filter-form', 'list-filter-on_date']],
            '메뉴 관리' => ['system', 'menuList', '/admin/system/menuList', ['menu-list', 'menu-list-form'],
                ['menu-list-tab-list', 'menu-list-tab-config', 'menu-list-form-form', 'menu-list-form-class', 'menu-list-form-offcanvas']],
        ];
    }
}

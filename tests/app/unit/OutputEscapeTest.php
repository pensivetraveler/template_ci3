<?php
use PHPUnit\Framework\TestCase;

// html_escape 가 config_item('charset') 으로 설정 파일을 읽는다 (단위 시험 bootstrap 에는 ENVIRONMENT 가 없다)
defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');
require_once APPPATH.'helpers/MY_form_helper.php';
require_once BASEPATH.'helpers/form_helper.php';
require_once APPPATH.'helpers/builder/builder_base_helper.php';
require_once APPPATH.'traits/BuilderApiExportTrait.php';
require_once APPPATH.'helpers/common_helper.php';

/**
 * v3.0 감사 영역 3·4: 선택지·메뉴 이름 이스케이프, 메뉴 주소 스킴, CSV 수식
 */
class OutputEscapeTest extends TestCase
{
    public function testDropdownEscapesOptionText(): void
    {
        $html = form_dropdown('x', ['1' => '</option></select><img src=x onerror=alert(1)>', 'g' => ['2' => '<b>']], '1');
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('selected="selected"', $html);
    }

    public function testMenuTreeEscapesTitleAndIcon(): void
    {
        $html = get_menu_item_tree(['title' => '<img src=x onerror=1>', 'icon' => '"><script>', 'subMenu' => []], 1);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testMenuHrefRejectsScriptScheme(): void
    {
        $this->assertSame('#', get_menu_href('javascript://x/%0aalert(1)'));
        $this->assertSame('#', get_menu_href('data://x/text/html,1'));
        $this->assertSame('https://example.com/a', get_menu_href('https://example.com/a'));
    }

    public function testCsvFormulaIsNeutralized(): void
    {
        $api = new class { use BuilderApiExportTrait; public function n($v) { return $this->neutralizeCsvFormula($v); } };
        $this->assertSame("'=HYPERLINK(1)", $api->n('=HYPERLINK(1)'));
        $this->assertSame("'@SUM(1)", $api->n('@SUM(1)'));
        $this->assertSame('-5', $api->n('-5'));
        $this->assertSame('일반', $api->n('일반'));
        $this->assertSame(3, $api->n(3));
    }

    public function testJsStringIsSafeInScript(): void
    {
        $js = js_string("a\"</script><b>&'한");
        $this->assertStringNotContainsString('</script', $js);
        $this->assertStringNotContainsString('"a"', $js);
        $this->assertSame("a\"</script><b>&'한", json_decode($js));
    }
}

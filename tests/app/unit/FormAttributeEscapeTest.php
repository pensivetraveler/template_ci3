<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/FormRepeaterClassTest.php'; // get_instance() 대역(FieldHtmlFakeCi)과 폼 헬퍼

/**
 * 빌더-282: 설정·DB 값이 HTML 속성이나 JSON 이 될 때 끊기거나 끼어들지 않는지
 */
class FormAttributeEscapeTest extends TestCase
{
    private function item(array $override): array
    {
        if (!isset(FieldHtmlFakeCi::$ci)) FieldHtmlFakeCi::$ci = new FieldHtmlFakeCi();
        $config = [];
        include APPPATH.'config/extra/builder/builder_form_config.php';
        $item = array_merge($config['builder_form_base'], ['field' => 'sample', 'id' => 'sample', 'name' => 'sample', 'label' => 'sample'], $override);
        $item['form_attributes'] = array_merge($config['builder_form_base_form_attributes'], $override['form_attributes'] ?? []);
        return get_admin_form_attributes($item, 'side');
    }

    /** 브라우저처럼 읽은 첫 요소 */
    private function element(string $html, string $tag): DOMElement
    {
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
        $this->assertSame(0, $doc->getElementsByTagName('img')->length, '끼어든 요소: '.$html);
        return $doc->getElementsByTagName($tag)->item(0);
    }

    public function testOptionKeyFromDbStaysInsideDefaultValue(): void
    {
        // set_default_first 는 DB 에서 온 첫 선택지의 값을 data-default-value 로 낸다 (저장형 XSS 가 될 수 있던 자리)
        $key = '"><img src=x onerror=alert(1)>';
        $item = $this->item(['type' => 'select', 'options' => [$key => 'a'], 'form_attributes' => ['set_default_first' => true]]);
        $select = $this->element(form_dropdown('sample', $item['options'], $item['default'], $item['attributes']), 'select');
        $this->assertSame($key, $select->getAttribute('data-default-value'));
    }

    /** 화면이 이 값을 읽어 입력 칸에 넣는다 (readyFrmInputs) */
    public function testDefaultValueIsKeptAsWritten(): void
    {
        foreach (['A &amp; B', 'A & "B"', '0'] as $default) {
            $item = $this->item(['type' => 'text', 'default' => $default]);
            $this->assertSame($default, $this->element(form_input('sample', '', $item['attributes']), 'input')->getAttribute('data-default-value'));
        }
    }

    public function testQuotesInConfigValuesSurvive(): void
    {
        $changeAfter = ['callback' => 'fn', 'params' => ['target' => 'it\'s "x" &quot;', 'name' => '한글']];
        $item = $this->item(['form_attributes' => ['change_after' => $changeAfter, 'unit' => '5" x', 'list_delete' => false]]);
        $item['attributes']['placeholder'] = '예: "홍길동"';
        $input = $this->element(form_input(['name' => 'sample', 'data-a' => '"b"'], '"v"', $item['attributes']), 'input');
        $this->assertSame($changeAfter, json_decode($input->getAttribute('data-change-after'), true));
        $this->assertSame('5" x', $input->getAttribute('data-unit'));
        $this->assertSame('0', $input->getAttribute('data-list-delete'));
        $this->assertSame('예: "홍길동"', $input->getAttribute('placeholder'));
        $this->assertSame('"b"', $input->getAttribute('data-a'));
        $this->assertSame('"v"', $input->getAttribute('value'));
    }

    public function testEscapedValuesAreNotEscapedTwice(): void
    {
        $this->assertStringContainsString('placeholder="A &amp; B &quot;C&quot;"', form_input('x', '', ['placeholder' => 'A &amp; B &quot;C&quot;']));
        $this->assertStringContainsString('title="A &amp; B"', form_input(['name' => 'x', 'title' => 'A &amp; B']));
        // value 는 원본과 같이 글자 그대로
        $this->assertStringContainsString('value="A &amp;amp; B"', form_input('x', 'A &amp; B'));
        $this->assertStringContainsString('<input type="text" name="x" value=""  onclick />', form_input('x', '', 'onclick'));
    }

    public function testHelpBlockKeepsHtmlTextAndEscapesAttributes(): void
    {
        $data = ['tag' => 'p', 'text' => '첫 줄<br><a href="/guide">안내</a>', 'attr' => ['id' => 'help', 'class' => 'small', 'title' => '"a" .b #c [d]']];
        foreach ([get_help_block($data), get_help_block_html($data)] as $html) {
            $this->assertStringContainsString('첫 줄<br><a href="/guide">안내</a></p>', $html);
            $p = $this->element($html, 'p');
            $this->assertSame('"a" .b #c [d]', $p->getAttribute('title'));
            $this->assertSame('help', $p->getAttribute('id'));
            $this->assertNotContains('b', explode(' ', $p->getAttribute('class')));
        }
        $zero = $this->element(get_help_block_html(['text' => '글', 'attr' => ['tabindex' => 0, 'data-count' => '0', 'hidden' => '']]), 'span');
        $this->assertSame(['0', '0', true], [$zero->getAttribute('tabindex'), $zero->getAttribute('data-count'), $zero->hasAttribute('hidden')]);
        $this->assertSame('<span>글</span>', get_help_block_html(['text' => '글']));
        $this->assertSame('<label for="x">라벨<br></label>', form_label('라벨<br>', 'x'));
    }

    public function testSampleFileLinkAllowsHttpOnly(): void
    {
        $this->assertSame('<a href="https://example.com/a.xlsx?x=1&amp;y=2" download="sample">Sample</a>', get_sample_file_link('https://example.com/a.xlsx?x=1&y=2'));
        $this->assertSame('#', $this->element(get_sample_file_link('javascript://x/%0aalert(1)'), 'a')->getAttribute('href'));
        $this->assertSame('//cdn.example.com/"a".xlsx', $this->element(get_sample_file_link('//cdn.example.com/"a".xlsx'), 'a')->getAttribute('href'));
    }
}

<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/FormRepeaterClassTest.php'; // get_instance() 대역(FieldHtmlFakeCi)과 폼 헬퍼
require_once APPPATH.'traits/BuilderColumnsTrait.php';
require_once APPPATH.'traits/BuilderWebFormTrait.php';

/**
 * 빌더-283: 입력 칸의 값은 한 번만 이스케이프하고, 그대로 출력하는 자리(quill)는 이스케이프를 유지하는지.
 * 상세 화면에 둔 입력 칸의 속성이 폼 화면과 같은지
 */
class FormValueEscapeTest extends TestCase
{
    private const VALUE = 'A &amp; "B" <img src=x onerror=alert(1)>';

    protected function setUp(): void
    {
        if (!isset(FieldHtmlFakeCi::$ci)) FieldHtmlFakeCi::$ci = new FieldHtmlFakeCi();
    }

    private function config(): array
    {
        $config = [];
        foreach (['form', 'list', 'view'] as $name) include APPPATH."config/extra/builder/builder_{$name}_config.php";
        return $config;
    }

    private function item(array $override): array
    {
        $config = $this->config();
        $item = array_merge($config['builder_form_base'], ['field' => 'sample', 'id' => 'sample', 'name' => 'sample', 'label' => 'sample', 'colspan' => 12], $override);
        $item['form_attributes'] = array_merge($config['builder_form_base_form_attributes'], ['unit' => '원'], $override['form_attributes'] ?? []);
        return get_admin_form_attributes($item, 'side');
    }

    private function document(string $html): DOMDocument
    {
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
        $this->assertSame(0, $doc->getElementsByTagName('img')->length, '끼어든 요소: '.$html);
        return $doc;
    }

    public function testInputValueIsEscapedOnce(): void
    {
        foreach ([['text', 'base'], ['hidden', 'base'], ['password', 'base'], ['number', 'base'], ['number', 'unit']] as [$type, $subtype]) {
            foreach (['side', 'page'] as $formType) {
                $html = get_form_input_by_type($this->item(['type' => $type, 'subtype' => $subtype, 'default' => self::VALUE]), $formType);
                $this->assertSame(self::VALUE, $this->document($html)->getElementsByTagName('input')->item(0)->getAttribute('value'), "$type.$subtype");
            }
        }
        $html = get_form_input_by_type($this->item(['type' => 'textarea', 'default' => self::VALUE]), 'side');
        $this->assertSame(self::VALUE, $this->document($html)->getElementsByTagName('textarea')->item(0)->textContent);
    }

    /** textarea 의 rows 는 한 번만 나온다. 드롭다운 기본값도 한 번만 이스케이프한다 (286) */
    public function testTextareaRowsOnceAndDropdownDefault(): void
    {
        foreach (['side' => 3, 'page' => 3] as $formType => $rows) {
            $html = get_form_input_by_type($this->item(['type' => 'textarea']), $formType);
            $this->assertSame(1, preg_match_all('/\srows="/', $html), $html);
            $this->assertStringContainsString('rows="'.$rows.'"', $html);
        }
        $item = $this->item(['type' => 'select', 'default' => self::VALUE, 'options' => []]);
        $item['attributes']['data-set-default-first'] = false;
        $this->assertSame(self::VALUE, set_dropdown_default_value($item));
    }

    public function testSelectDefaultMatchesOptionWithQuotes(): void
    {
        $options = ['x' => 'X', self::VALUE => 'Y', '1' => '하나', '1a' => '하나a'];
        // 숫자·불리언 기본값이 다른 선택지까지 고르지 않는다 (PHP 7.4 의 느슨한 비교)
        foreach ([[self::VALUE, self::VALUE], [1, '1'], [true, '1']] as [$default, $expected]) {
            $html = get_form_input_by_type($this->item(['type' => 'select', 'options' => $options, 'default' => $default]), 'side');
            $selected = [];
            foreach ($this->document($html)->getElementsByTagName('option') as $option) {
                if ($option->hasAttribute('selected')) $selected[] = $option->getAttribute('value');
            }
            $this->assertSame([$expected], $selected);
        }
    }

    /** quill 은 편집 영역에 값을 그대로 출력하므로 이스케이프가 남아야 한다 (저장형 XSS) */
    public function testQuillEditorStaysEscaped(): void
    {
        foreach (['base', 'grid'] as $layout) {
            $item = $this->item(['type' => 'custom', 'subtype' => 'quill', 'default' => self::VALUE]);
            ob_start();
            $fieldPosition = $layout;
            include VIEWPATH.'builder/fields/quill.php';
            $doc = $this->document(ob_get_clean());
            $this->assertSame(self::VALUE, $doc->getElementsByTagName('input')->item(0)->getAttribute('value'));
            $this->assertSame(self::VALUE, trim($doc->getElementById('sample-quill')->textContent));
        }
        // 파생 프로젝트의 뷰가 값을 그대로 출력해도 안전하도록 기본은 이스케이프
        $this->assertSame(html_escape(self::VALUE), set_admin_form_value('sample', self::VALUE, null));
    }

    /**
     * 빌더 뷰를 모두 훑는다: form_* 의 값 인자면 이스케이프를 끄고(false), 그대로 출력하면 켠 채로 둔다
     */
    public function testViewsEscapeExactlyOnce(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(VIEWPATH.'builder', FilesystemIterator::SKIP_DOTS));
        $count = 0;
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') continue;
            foreach (file($file->getPathname()) as $no => $line) {
                if (strpos($line, 'set_admin_form_value(') === false) continue;
                $count++;
                $echoed = strpos($line, '<?=') !== false || strpos($line, 'echo') !== false;
                $raw = preg_match('/, null, false\)/', $line) === 1;
                $this->assertSame(!$echoed, $raw, $file->getPathname().':'.($no + 1));
            }
        }
        $this->assertGreaterThan(0, $count);
    }

    public function testDetailViewInputHasOwnAttributesOnly(): void
    {
        $columns = $this->viewColumns([
            ['field' => 'title', 'label' => 'lang:title', 'type' => 'text', 'rules' => 'required|max_length[10]', 'attributes' => ['data-x' => '1']],
            ['field' => 'color', 'label' => 'color', 'type' => 'color', 'subtype' => 'coloris'],
            ['field' => 'memo', 'label' => 'memo'],
        ]);

        $html = get_page_form_input_by_type($columns[0], 'page');
        $input = $this->document($html)->getElementsByTagName('input')->item(0);
        $names = [];
        foreach ($input->attributes as $attribute) $names[] = $attribute->name;
        $this->assertSame([], array_intersect($names, ['field', 'label', 'form', 'rules', 'attributes', 'form_attributes', 'subtype', 'default', 'group']), $html);
        $this->assertSame(['view-detail-title', 'title', '10', '1', 'title'], array_map([$input, 'getAttribute'], ['id', 'name', 'maxlength', 'data-x', 'data-form-field']));
        $this->assertStringContainsString('form-input_text-base', $input->getAttribute('class'));

        // 폼 화면처럼 coloris 는 text 칸으로 그린다
        $color = $this->document(get_page_form_input_by_type($columns[1], 'page'))->getElementsByTagName('input')->item(0);
        $this->assertSame(['text', '1'], [$color->getAttribute('type'), $color->getAttribute('data-coloris')]);
        // 값만 보여 주는 항목은 그대로
        $this->assertSame(['view', []], [$columns[2]['type'], $columns[2]['attributes']]);
    }

    private function viewColumns(array $items): array
    {
        $page = new class {
            use BuilderColumnsTrait, BuilderWebFormTrait;
            public $config, $router, $form_validation, $viewColumns, $lastOptionExtras = [];
            public function columns($name) { return $this->setViewColumns('view-detail', $name); }
        };
        $page->config = new class($this->config() + ['view_sample' => $items]) {
            private $items;
            public function __construct($items) { $this->items = $items; }
            public function get($name, $default = null) { return $this->items[$name] ?? $default; }
        };
        $page->router = (object)['class' => 'sample', 'method' => 'view'];
        $page->form_validation = new class { public function get_error_msg() { return ''; } };
        return $page->columns('view_sample');
    }
}

<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'helpers/builder/builder_form_helper.php';

/**
 * 칸 컴포넌트 정의 규약 (빌더-122, docs/builder/components.md 2장).
 * 2단계 schema 검사 CLI 전까지, 템플릿에 들어 있는 정의 파일이 규약을 지키는지 여기서 본다.
 */
class FieldComponentSchemaTest extends TestCase
{
    private static function definitions(): array
    {
        $list = [];
        foreach (glob(APPPATH.'config/extra/builder/components/*.php') as $file) {
            $list[basename($file, '.php')] = include $file;
        }
        return $list;
    }

    public function testDefinitionsFollowConvention(): void
    {
        $definitions = self::definitions();
        $this->assertArrayHasKey('field._base', $definitions);
        foreach ($definitions as $file => $def) {
            $this->assertIsArray($def, $file);
            $this->assertSame($file, $def['name'] ?? null, "name 은 파일 이름과 같다: $file");
            $this->assertMatchesRegularExpression('/^(field|block)\.[a-z0-9_][a-z0-9_-]*$/', $def['name']);
            foreach (['title', 'description', 'category', 'version', 'props', 'save'] as $key) {
                $this->assertArrayHasKey($key, $def, "$file: $key");
            }
            $this->assertIsInt($def['version']);
            // JSON 으로 옮길 수 있는 값만 (객체·닫힘 함수·자원 없음, 왕복해도 같음)
            $this->assertSame($def, json_decode(json_encode($def), true), "$file: JSON 으로 옮길 수 없는 값");
        }
    }

    public function testVariantsAreUniqueAndUseKnownKeys(): void
    {
        $seen = [];
        foreach (self::definitions() as $file => $def) {
            foreach ($def['variants'] ?? [] as $key => $variant) {
                $this->assertMatchesRegularExpression('/^[a-z0-9_-]+\.[a-z0-9_-]+$/', $key, "$file: variant 키는 type.subtype");
                $this->assertArrayNotHasKey($key, $seen, "$key 를 {$file} 와 ".($seen[$key] ?? '')." 가 같이 맡음");
                $seen[$key] = $file;
                $this->assertSame([], array_diff(array_keys($variant), ['class', 'remove_class', 'attributes', 'default_attributes', 'form_types', 'input_type', 'options', 'assets', 'render', 'js']), "$file $key: 모르는 키");
                foreach ($variant['form_types'] ?? [] as $formType => $override) {
                    $this->assertSame(['attributes'], array_keys($override), "$file $key form_types.$formType 는 attributes 만");
                }
                // 컴포넌트 정의에 HTML 을 넣지 않는다 (componentization-review.md 6장)
                $this->assertDoesNotMatchRegularExpression('/[<>]/', json_encode($variant), "$file $key: HTML 조각");
            }
        }
        $found = get_field_component_variant('select', 'select2');
        $this->assertSame('field.select2', $found['component']);
        $this->assertNull(get_field_component_variant('select', 'base'));
    }

    /** 뷰 조각 이름은 파일 이름이 되는 구조 값이고, 그 파일이 있어야 한다 */
    public function testRenderViewsExist(): void
    {
        foreach (self::definitions() as $file => $def) {
            foreach (array_merge([$def['render'] ?? []], array_column($def['variants'] ?? [], 'render')) as $render) {
                $this->assertSame([], array_diff(array_keys($render), ['path', 'view', 'form_types']), $file);
                $this->assertContains($render['path'] ?? 'input', ['input', 'view', 'block'], $file);
                if (!isset($render['view'])) continue;
                $this->assertMatchesRegularExpression('/^[a-z0-9_-]+$/', $render['view'], $file);
                $folder = ($render['path'] ?? '') === 'block' ? 'layout' : 'fields';
                $this->assertFileExists(APPPATH."views/builder/{$folder}/{$render['view']}.php", $file);
                if (($render['path'] ?? '') === 'view') $this->assertSame([], array_diff($render['form_types'], ['base', 'grid', 'side']), $file);
            }
        }
        $this->addToAssertionCount(1);
    }

    /** 정의의 js 이름은 화면 JS 등록표(app-page-field-types.js)에 있는 항목이다 — 없으면 그 칸은 조용히 기존 switch 로 떨어진다 */
    public function testJsNamesAreRegistered(): void
    {
        preg_match_all("/BuilderFieldTypes\.register\('([^']+)'/", file_get_contents(FCPATH.'public/assets/builder/js/app-page-field-types.js'), $matches);
        $used = array_values(array_unique(get_field_js_map()));
        sort($used);
        sort($matches[1]);
        $this->assertSame($matches[1], $used);
    }

    public function testBasePropsMatchRuntimeDefaults(): void
    {
        $config = [];
        include APPPATH.'config/extra/builder/builder_form_config.php';
        $base = self::definitions()['field._base'];

        // form.md 3장 표의 키 = builder_form_base 의 키 (+ 기본값이 폼 위치마다 다른 colspan)
        $this->assertSame(array_merge(array_keys($config['builder_form_base']), ['colspan']), array_keys($base['props']));
        foreach ($config['builder_form_base'] as $key => $default) {
            $this->assertSame($default, $base['props'][$key]['default'], "field._base props.$key.default");
        }
        foreach ($config['builder_form_base_form_attributes'] as $key => $default) {
            $this->assertSame($default, $base['props']['form_attributes']['props'][$key]['default'], "form_attributes.$key.default");
        }
        $this->assertSame(['create', 'read', 'update', 'filter'], $base['definitions']['mode']['enum']);
    }
}

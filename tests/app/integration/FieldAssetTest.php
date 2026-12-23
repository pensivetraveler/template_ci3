<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 자기 마크업 칸의 에셋은 그 칸을 쓰는 화면에만 붙는다 (빌더-138, 컴포넌트 정의의 assets — 전에는 quill·tagify 를 모든 폼 화면에 붙임)
 */
class FieldAssetTest extends ApiTestCase
{
    private const QUILL = 'libs/quill/quill.js';
    private const TAGIFY = 'libs/tagify/tagify.js';
    private const DROPZONE = 'libs/dropzone/dropzone.js';

    /** @dataProvider screens */
    public function testAssetsOnlyWhereUsed(string $class, string $method, string $path, array $expected): void
    {
        self::menuId($class, $method);
        $response = $this->systemAdmin()->request('GET', $path);
        $this->assertSame(200, $response->status, $path);

        // 등록표는 플랫폼·화면 스크립트보다 먼저, 이름 대응은 화면 변수로
        $this->assertStringContainsString('app-page-field-types.js', $response->body);
        $this->assertMatchesRegularExpression('/checkbox\.onoff.{1,6}field\.onoff/', $response->body);

        $loaded = [];
        foreach ([self::QUILL, self::TAGIFY, self::DROPZONE] as $asset) {
            if (($count = substr_count($response->body, $asset)) > 0) $loaded[$asset] = $count;
        }
        $this->assertSame($expected, $loaded, $path);
        // 툴바 구성은 에디터와 함께
        $this->assertSame(isset($expected[self::QUILL]), strpos($response->body, 'app-page-preset.js') !== false);
        // 에디터 자리가 있으면 에셋도 있다
        $this->assertSame(isset($expected[self::QUILL]), strpos($response->body, 'class="textarea-quill') !== false);
        $this->assertSame(isset($expected[self::DROPZONE]), strpos($response->body, 'dropzone-wrapper"') !== false);
    }

    public function screens(): array
    {
        return [
            '에디터·드롭존 등록 폼' => ['articles', 'index', '/admin/articles/add', [self::QUILL => 1, self::DROPZONE => 1]],
            '태그가 있는 사이드 폼' => ['system', 'menuList', '/admin/system/menuList', [self::TAGIFY => 1]],
            '보통 목록·사이드 폼' => ['boards', 'index', '/admin/boards', []],
        ];
    }
}

<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 컨트롤러가 공급자를 돌려주면 화면이 덮은 값으로 그려진다 (빌더-180, docs/builder/resources.md 8장)
 */
class ResourceOverrideScreenTest extends ApiTestCase
{
    use DemoResource;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $resource = ['route' => [
            'category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'board'],
            'methods' => ['board' => ['category' => 'blank', 'widgets' => [
                ['id' => 'l000001', 'component' => 'block.list', 'settings' => ['resource' => 'articles', 'title' => 'FileTitle', 'limit' => 5]],
            ]]],
        ]];
        self::makeDemo('overrideoff', $resource);
        self::makeDemo('overrideon', $resource, <<<'PHP'
    protected function resourceOverrideProvider(): ?Resource_override_provider
    {
        return new class implements Resource_override_provider {
            public function overrides(string $flag): array
            {
                return ['overrideon' => ['board' => [
                    'l000001' => ['title' => '<b>DbTitle</b>', 'limit' => 7, 'resource' => 'companies', 'paging' => 'x'],
                    'nothing' => ['title' => 'Nowhere'],
                ]]];
            }
        };
    }
PHP
        );
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private function open(string $class): array
    {
        $response = $this->systemAdmin()->request('GET', "/admin/{$class}/board");
        $this->assertSame(200, $response->status);
        $this->assertSame(1, preg_match('/common\.WIDGETS = (.*?);(?=common\.|\s*<\/script>)/s', $response->body, $m));
        return [$response->body, json_decode($m[1], true)['l000001']];
    }

    public function testScreenUsesProvider(): void
    {
        [$body, $list] = $this->open('overrideoff');
        $this->assertStringContainsString('>FileTitle<', $body);
        $this->assertSame(5, $list['LIST_LIMIT']);

        [$body, $list] = $this->open('overrideon');
        $this->assertStringContainsString('>&lt;b&gt;DbTitle&lt;/b&gt;<', $body, '덮은 제목도 이스케이프한다');
        $this->assertStringNotContainsString('FileTitle', $body);
        $this->assertStringNotContainsString('Nowhere', $body);
        $this->assertSame(7, $list['LIST_LIMIT']);
        $this->assertStringEndsWith('/articles', $list['CONTEXT']['API_URI'], '리소스는 바꿀 수 없다');
    }
}

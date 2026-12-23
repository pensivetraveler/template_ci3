<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'traits/BuilderWebWidgetTrait.php';

/** 블록 설정 전달과 widget id 형식 (빌더-154) */
class WidgetVarsTest extends TestCase
{
    private function web()
    {
        return new class {
            use BuilderWebWidgetTrait;
            public array $jsVars = [];
            protected function addJsVars(array $vars): void { $this->jsVars = array_merge($this->jsVars, $vars); }
            public function add(string $id, array $vars): void { $this->addWidgetVars($id, $vars); }
        };
    }

    public function testSettingsAreKeptPerWidgetAndLaterValueWins(): void
    {
        $web = $this->web();
        $web->add('list-table', ['component' => 'block.list', 'LIST_PAGING' => true]);
        $web->add('list-form', ['component' => 'block.form']);
        $web->add('list-table', ['LIST_PAGING' => false]);
        $this->assertSame([
            'list-table' => ['component' => 'block.list', 'LIST_PAGING' => false],
            'list-form' => ['component' => 'block.form'],
        ], $web->jsVars['WIDGETS']);
    }

    /** @dataProvider badIds */
    public function testRejectsIdUnsafeForSelectors(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->web()->add($id, []);
    }

    public function badIds(): array
    {
        return [[''], ['-form'], ['List'], ['list_form'], ['a b'], ['a"><script>'], ["list\n"]];
    }
}

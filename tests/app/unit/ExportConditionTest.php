<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'helpers/builder/builder_api_helper.php';
require_once APPPATH.'traits/BuilderApiExportTrait.php';

/**
 * 내보내기 조건도 목록처럼 beforeList 를 거친다 (v3.0 감사 2영역)
 */
class ExportConditionTest extends TestCase
{
    public function testExportConditionsPassBeforeList(): void
    {
        $api = new class {
            use BuilderApiExportTrait;
            public array $exceptValidateKeys = [];
            public array $calls = [];
            protected function sanitizeRequestConditions(array $data): array { $this->calls[] = 'sanitize'; return $data; }
            protected function applyDataScope(array $data): array { $this->calls[] = 'scope'; return $data; }
            protected function beforeList($data): array { $this->calls[] = 'beforeList'; $data['whereIn']['owner_id'] = [7]; return $data; }
            public function run(array $get): array { return $this->getExportsConditions($get); }
        };

        $data = $api->run([]);
        $this->assertSame([7], $data['whereIn']['owner_id'] ?? null);
        $this->assertSame(['sanitize', 'scope', 'beforeList', 'scope'], $api->calls);
    }
}

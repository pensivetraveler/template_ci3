<?php
/**
 * $disabledEndpoints 로 리소스별 공통 엔드포인트 끄기. 시험 동안만 Companies 를 물려받은 컨트롤러를 만든다
 */
class DisabledEndpointTest extends ApiTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = APPPATH.'controllers/api/ZzProbe.php';
        file_put_contents($this->file, <<<'PHP'
<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once __DIR__.'/Companies.php';
class ZzProbe extends Companies
{
    protected array $disabledEndpoints = ['index_delete', 'duplicate_post', 'uploadExcel_post'];
}
PHP);
        TestDb::exec("INSERT INTO tbl_company (company_cd, company_name, created_id) VALUES ('COM001', 'probe', 1)");
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testDisabledEndpointsAre404(): void
    {
        $id = (int)TestDb::value("SELECT MAX(company_id) FROM tbl_company");
        $sys = $this->systemAdmin();
        $this->assertSame(200, $sys->request('GET', "/admin/api/zzProbe/$id")->status, '끄지 않은 단건 조회');
        $this->assertSame(404, $sys->request('DELETE', "/admin/api/zzProbe/$id")->status);
        $this->assertSame(404, $sys->request('POST', "/admin/api/zzProbe/duplicate/$id")->status);
        $r = $sys->request('POST', '/admin/api/zzProbe/uploadExcel', ['data' => '[]']); $this->assertSame(404, $r->status, $r->body);
        $this->assertSame(1, (int)TestDb::value("SELECT COUNT(*) FROM tbl_company WHERE company_id = $id AND del_yn = 'N'"));
    }
}

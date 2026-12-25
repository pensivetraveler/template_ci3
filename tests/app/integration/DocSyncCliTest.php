<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../support/DemoResource.php';
require_once __DIR__.'/../support/PageCli.php';

/**
 * module/cli doc_sync (빌더-265, docs/builder/resources.md 15장): 문서의 표시 자리만 설정에서 만든 표로 바꾼다
 */
class DocSyncCliTest extends TestCase
{
    use DemoResource;
    use PageCli;

    private const DOC = 'docs/spec/demo-시험.md';
    private const FOLDER = FCPATH.'docs/spec/';

    protected function tearDown(): void
    {
        self::removeDemo();
        foreach ([FCPATH.self::DOC, self::FOLDER.'demo-link.md', FCPATH.'docs/demo-link'] as $file) if(is_file($file) || is_link($file)) unlink($file);
        $this->assertSame([], glob(self::FOLDER.'.doc_sync.*'), '임시 파일이 남았다');
    }

    private static function sync(string $text, string $mode = ''): array
    {
        file_put_contents(FCPATH.self::DOC, $text);
        [$code, $output] = self::cli('doc_sync '.self::DOC.' '.$mode);
        return [$code, $output, file_get_contents(FCPATH.self::DOC)];
    }

    /** 표시 자리들을 채운 문서 */
    private function fill(string ...$places): string
    {
        [$code, $output, $text] = self::sync(implode('', array_map(function (string $place): string { return "<!-- builder:{$place} -->\n<!-- /builder -->\n"; }, $places)), 'apply');
        $this->assertSame(0, $code, $output);
        return $text;
    }

    /** 설정을 바꾸면 여기서 실패한다: php index.php module/cli doc_sync docs/spec/boards.md apply 로 다시 만들고, 업무 규칙도 맞는지 읽는다 */
    public function testBoardExampleMatchesTheConfig(): void
    {
        if(!is_file(self::FOLDER.'boards.md')) $this->markTestSkipped('게시판 보기를 지운 프로젝트');
        [$code, $output] = self::cli('doc_sync docs/spec/boards.md');
        $this->assertSame(0, $code, $output);
        $this->assertSame(4, substr_count($output, '  same   : '), $output);
    }

    public function testOnlyThePlacesChange(): void
    {
        $before = "\xEF\xBB\xBF# 제목  \r\n\t깨진 글자 \xFF\r\n```\n<!-- builder:menu admin -->\n```\n";
        $between = "\r\n\r\n| 손으로 | 만든 표 |\r\n<b>글</b> \n";
        $after = "\n끝 줄에는 줄바꿈이 없다 ";
        $text = "{$before}<!-- builder:public boards -->\r\n옛 표\r\n<!-- /builder -->{$between}<!-- builder:fields admin/boards -->\n<!-- /builder -->{$after}";

        [$code, $output, $same] = self::sync($text);
        $this->assertSame([1, $text], [$code, $same], $output);
        foreach (['change : 6번째 줄 public boards', '    - 옛 표', '    + | board_name |', 'dry run'] as $part) $this->assertStringContainsString($part, $output);

        [$code, $output, $filled] = self::sync($text, 'apply');
        $this->assertSame(0, $code, $output);
        $pattern = '~^'.preg_quote("{$before}<!-- builder:public boards -->\r\n", '~').'((?:\|[^\r\n]*\|\r\n)+)'.preg_quote("<!-- /builder -->{$between}<!-- builder:fields admin/boards -->\n", '~').'((?:\|[^\r\n]*\|\n)+)'.preg_quote("<!-- /builder -->{$after}", '~').'$~D';
        $this->assertSame(1, preg_match($pattern, $filled), $filled);

        $this->assertSame([0, $filled], [self::sync($filled)[0], self::sync($filled, 'apply')[2]], '두 번 돌려도 같다');
    }

    /** 하나라도 만들 수 없으면 맞는 자리도 쓰지 않는다 */
    public function testNothingIsWrittenWhenAPlaceIsWrong(): void
    {
        self::writeDemo('config/extra/admin/resources/demoBroken.php', "<?php\nreturn ['route' => ['methods' => ['list' => ['category' => 'form']]], 'form' => [['field' => 'a', 'option_attributes' => ['option_type' => 'custom', 'option_data' => ['method' => 'get_lang_options']]]]];\n");
        self::writeDemo('config/extra/web/resources/demoClosed.php', "<?php\nreturn ['public' => ['model' => 'Model_Board', 'fields' => ['password']]];\n");
        foreach ([
            'menu nope' => '없는 플랫폼: nope', 'menu builder' => '없는 플랫폼', 'menu api' => '없는 플랫폼',
            'fields admin/nope' => '없는 리소스', 'screens web/boards' => '화면(route)이 없다', 'fields web/home' => '칸이 없다',
            'public nope' => '공개 데이터(public)가 없는', 'public demoClosed' => '닫혀 있다', 'fields admin/demoBroken' => 'params',
            'form admin/boards' => '모르는 종류',
        ] as $place => $message) {
            $text = "<!-- builder:public boards -->\n옛 표\n<!-- /builder -->\n<!-- builder:{$place} -->\n<!-- /builder -->\n";
            [$code, $output, $same] = self::sync($text, 'apply');
            $this->assertSame([1, $text], [$code, $same], $place);
            $this->assertStringContainsString('4번째 줄: ', $output, $place);
            $this->assertStringContainsString($message, $output, $place);
        }
    }

    public function testOnlyDocsInDevelopment(): void
    {
        $text = "<!-- builder:public boards -->\n<!-- /builder -->\n";
        file_put_contents(FCPATH.self::DOC, $text);
        symlink(FCPATH.self::DOC, self::FOLDER.'demo-link.md');
        symlink(self::FOLDER, FCPATH.'docs/demo-link');
        foreach (['README.md', FCPATH.self::DOC, 'docs/../README.md', 'docs/spec/../spec/demo-시험.md', 'docs//spec/demo-시험.md', 'docs/schema/schema.sql', 'docs/spec/demo-link.md', 'docs/demo-link/demo-시험.md', 'docs/spec/nope.md', 'docs/spec', self::DOC.' yes', ''] as $path) {
            [$code, $output] = self::cli("doc_sync {$path} apply");
            $this->assertSame(1, $code, $path);
            $this->assertStringContainsString('ERROR: ', $output, $path);
        }
        [$code, $output] = self::cli('doc_sync '.self::DOC.' apply', 'production');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('개발 환경', $output);
        $this->assertSame($text, file_get_contents(FCPATH.self::DOC));
    }

    /** 여는 사람은 화면의 판정과 같다. 한 문서에 두 플랫폼을 섞어도 설정이 섞이지 않는다 */
    public function testWhoOpensTheScreens(): void
    {
        $methods = [];
        foreach (['open' => 'public', 'guest' => 'guest', 'member' => 'member', 'grade' => ['USR010', 'USR011'], 'wrong' => 'everyone', 'none' => null] as $name => $access) {
            $methods[$name] = ['category' => 'blank'] + ($access === null ? [] : ['access' => $access]);
        }
        self::writeDemo('config/extra/web/resources/demoAccess.php', "<?php\nreturn ".var_export(['route' => ['methods' => $methods]], true).";\n");

        $text = $this->fill('screens admin', 'screens web/demoAccess', 'menu admin', 'menu web');
        foreach ([
            '| admin/auth/login | /admin/auth |  | 폼 |  | 누구나 (로그인 전 화면) |',
            '| admin/dashboard/view | /admin/dashboard | 대시보드 | 블록 |  | 로그인한 관리자 |',
            '| admin/boards/list | /admin/boards | 게시판 관리 | 목록 + 옆 폼 | 등록·상세·수정·삭제 | 등급별 (운영 화면에서 정함) |',
            '| admin/articles/edit | /admin/articles/edit |  | 폼 | 수정 | 등급별 (운영 화면에서 정함) |',
            '| admin/system/sysCfg | /admin/system/sysCfg | 환경값 설정 | 폼 | 수정 | 시스템 관리자 |',
            '| admin/system/menuAuth | /admin/system/menuAuth | 메뉴 권한 | 목록 |  | 등급별 (운영 화면에서 정함) |',
            '| admin/partners/list | /admin/partners |  | 목록 + 옆 폼 | 등록·수정·삭제 | 시스템 관리자 (메뉴 없음, 컨트롤러가 달리 정할 수 있음) |',
            '| web/demoAccess/open | /demoAccess |  | 전용 화면 |  | 누구나 |',
            '| web/demoAccess/guest | /demoAccess/guest |  | 전용 화면 |  | 비로그인만 |',
            '| web/demoAccess/member | /demoAccess/member |  | 전용 화면 |  | 로그인한 회원 |',
            '| web/demoAccess/grade | /demoAccess/grade |  | 전용 화면 |  | USR010, USR011 등급 |',
            '| web/demoAccess/wrong | /demoAccess/wrong |  | 전용 화면 |  | 아무도 못 엶 |',
            '| web/demoAccess/none | /demoAccess/none |  | 전용 화면 |  | 로그인한 회원 |',
            '| 게시판 / 게시판 관리 | admin/boards/list | 등급별 (운영 화면에서 정함) |',
            '| 내 정보 | admin/myinfo/edit | 로그인한 관리자 |',
            '| 위 메뉴 | 로그인 | /auth/login | web/auth/login | 비로그인만 |',
        ] as $row) $this->assertStringContainsString($row."\n", $text);
    }

    public function testFields(): void
    {
        self::writeDemo('config/extra/admin/resources/demoFields.php', "<?php\nreturn ".var_export([
            'route' => ['methods' => ['list' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'properties' => ['formExist' => true]]]],
            'form' => [
                ['field' => 'a', 'label' => "가|나\n<!-- /builder --><script>", 'rules' => 'trim|required_mod[add]|regex_match[/^(x|y)$/]', 'type' => 'select', 'default' => 0, 'option_attributes' => ['option_type' => 'static', 'option_data' => ['1' => '하|나', '2' => '<b>둘</b>']]],
                ['field' => 'sex', 'label' => '성별', 'type' => 'select', 'option_attributes' => ['option_field' => 'gender']],
                ['field' => 'hidden_one', 'label' => '숨긴 칸', 'form' => false],
            ],
            'list' => [['field' => 'a'], ['field' => 'made_dt', 'label' => 'lang:common.created_dt']],
        ], true).";\n");

        $text = $this->fill('fields admin/demoFields', 'fields admin/companies', 'fields admin/system', 'fields admin/products');
        foreach ([
            // 표를 깨는 글자, 예전 이름(add)
            '| a | 가\\|나 &lt;!-- /builder --&gt;&lt;script&gt; | select | 등록 | regex_match\\[/^(x\\|y)$/] | 1 하\\|나, 2 &lt;b&gt;둘&lt;/b&gt; | 0 | 폼·목록 |',
            // 종류(option_type)를 적지 않은 선택지는 폼처럼 field 다
            '| sex | 성별 | select |  |  | M 남, F 여 |',
            '| made_dt | 등록일자 |  |  |  |  |  | 목록 |',
            // 다른 이름의 설정(resourceConfig: company)
            '| company_name | 회사명 | text | ○ |  |  |  | 폼·목록 |',
            // 화면마다 다른 설정
            '**sys_code**: admin/system/sysCode',
            '| cfg_name | 환경설정 명 | text | ○ |  |  |  | 폼 |',
            // 목록이 폼보다 먼저 적힌 리소스도 종류와 필수가 나온다. 묶음의 칸은 이름이 같아도 다른 줄이다
            '| product_name | 상품명 | text | ○ | 200자까지 |  |  | 폼·목록·검색 |',
            '| variants.sort_order |', '| images.sort_order |',
        ] as $row) $this->assertStringContainsString($row, $text);
        $this->assertStringNotContainsString('hidden_one', $text);

        // 설정의 칸이 달라지면 dry run 이 알린다
        file_put_contents(APPPATH.'config/extra/admin/resources/demoFields.php', str_replace('made_dt', 'other_dt', file_get_contents(APPPATH.'config/extra/admin/resources/demoFields.php')));
        [$code, $output] = self::sync($text);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('    + | other_dt |', $output);
    }
}

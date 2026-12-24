<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Public_reader.php';

/**
 * 공개 데이터 설정의 규칙과 요청 값 읽기 (빌더-197, docs/builder/v5-web-pages.md 2-5). 조회는 통합 시험 PublicDataTest
 */
class PublicReaderTest extends TestCase
{
    private const SECTION = [
        'model' => 'Model_Article',
        'where' => ['open_yn' => 'Y', 'board_id' => [1, 2]],
        'fields' => ['article_id', 'subject', 'created_dt'],
        'sort' => ['created_dt' => 'desc', 'title' => ['subject' => 'asc', 'article_id' => 'desc']],
        'search' => ['subject'],
        'limit' => 20,
    ];

    public function testValidSection(): void
    {
        $this->assertSame([], Public_reader::getSectionErrors(self::SECTION));
        $this->assertSame([], Public_reader::getSectionErrors(['model' => 'Model_Article', 'fields' => ['subject']]));
    }

    /** 틀린 섹션은 고쳐 읽지 않는다. 조회 때 이 목록이 비어 있지 않으면 리소스 전체를 닫는다 */
    public function testInvalidSections(): void
    {
        $cases = [
            'model' => [['model' => 'article'], ['model' => 'Model_Nothing'], ['model' => '../Model_Article'], ['model' => null]],
            'fields' => [['fields' => []], ['fields' => '*'], ['fields' => null]],
            'fields[0]' => [['fields' => ['*'], 'sort' => [], 'search' => []], ['fields' => ['user.name'], 'sort' => [], 'search' => []], ['fields' => ['1 AS a'], 'sort' => [], 'search' => []], ['fields' => [['a']], 'sort' => [], 'search' => []], ['fields' => ['password'], 'sort' => [], 'search' => []]],
            'where' => [['where' => 'open_yn = 1']],
            // getenv() 가 돌려준 false, 빈 목록, 수식
            'where.open_yn' => [['where' => ['open_yn' => false]], ['where' => ['open_yn' => null]], ['where' => ['open_yn' => []]], ['where' => ['open_yn' => [['Y']]]]],
            'where.open_yn !=' => [['where' => ['open_yn !=' => 'Y']]],
            'search[0]' => [['search' => ['content']], ['search' => 'subject']],
            'sort.view_count' => [['sort' => ['view_count' => 'desc']]],
            'sort.subject' => [['sort' => ['subject' => 'desc, 1']], ['sort' => ['subject' => []]]],
            'sort.top' => [['sort' => ['top' => ['view_count' => 'desc']]]],
            'limit' => [['limit' => 0], ['limit' => -1], ['limit' => 101], ['limit' => '20']],
            // 틀린 access 를 못 본 척하면 닫힌 게시판의 글이 열린다
            'access' => [['access' => null], ['access' => 'read_access'], ['access' => []], ['access' => ['column' => 'read_access', 'model' => 'Model_Board']], ['access' => ['column' => 'a', 'values' => ['none']]]],
            'access.model' => [['access' => ['column' => 'read_access', 'model' => 'Model_Nothing', 'key' => 'board_id']]],
            'access.column' => [['access' => ['column' => '1 OR 1']]],
            'files' => [['files' => 'x'], ['files' => ['model' => 'Model_Article_Attachment']]],
            'files.key' => [['files' => ['model' => 'Model_Article_Attachment', 'key' => 'a b']]],
            'has' => [['has' => null], ['has' => 'products'], ['has' => ['resource' => 'products']], ['has' => ['resource' => 'products', 'key' => 'category_id', 'where' => []]]],
            'has.key' => [['has' => ['resource' => 'products', 'key' => '1 OR 1']]],
            'jion' => [['jion' => []]],
        ];
        foreach ($cases as $path => $overs) {
            foreach ($overs as $over) $this->assertArrayHasKey($path, Public_reader::getSectionErrors(array_merge(self::SECTION, $over)), $path.json_encode($over));
        }
        $this->assertNotSame([], Public_reader::getSectionErrors('Model_Article'));
    }

    public function testClosedFieldNames(): void
    {
        foreach (['password', 'user_password', 'PASSWORD', 'passwd', 'pw', 'token', 'accessToken', 'secret', 'user_api_key', 'apiKey', 'salt', 'tel', 'tel1', 'user_tel', 'tel_no', 'hp', 'phone', 'phoneNumber', 'cellphone', 'mobile', 'mobile_no', 'email', 'active_email', 'userEmail', 'e_mail', 'mail'] as $name) $this->assertTrue(Public_reader::isClosedField($name), $name);
        foreach (['subject', 'content', 'mobile_image', 'telegram_yn', 'headphone_yn', 'hotel_name', 'passage', 'thumbnail', 'created_dt', 'power'] as $name) $this->assertFalse(Public_reader::isClosedField($name), $name);
    }

    public function testAccessAndFiles(): void
    {
        $this->assertSame([], Public_reader::getSectionErrors(self::SECTION + ['access' => ['column' => 'read_access', 'model' => 'Model_Board', 'key' => 'board_id'], 'files' => ['model' => 'Model_Article_Attachment', 'key' => 'article_id']]));
        $this->assertSame([], Public_reader::getSectionErrors(['access' => ['column' => 'read_access']] + self::SECTION));
    }

    public function testFileNames(): void
    {
        foreach (['보고서 1.pdf' => '보고서 1.pdf', "a\r\nSet-Cookie: x=1.pdf" => 'aSet-Cookie: x=1.pdf', '../../etc/passwd' => 'passwd', 'C:\\dir\\a.pdf' => 'a.pdf', '"a".pdf' => 'a.pdf', "a\u{202E}fdp.exe" => 'afdp.exe', "x\0.pdf" => 'x.pdf'] as $name => $clean) $this->assertSame($clean, Public_reader::cleanFileName($name));
        foreach (['', '..', '/', "\n", '""', "\xff.pdf", null, ['a']] as $name) $this->assertSame('download', Public_reader::cleanFileName($name), json_encode($name, JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    public function testRequestValues(): void
    {
        foreach ([null, '', '0', '-1', '1.5', 'abc', '1 OR 1=1', "2\n", '02', ['2'], 0, -3, 2.5, true] as $value) $this->assertSame(1, Public_reader::parsePage($value), json_encode($value));
        $this->assertSame(7, Public_reader::parsePage('7'));
        $this->assertSame(7, Public_reader::parsePage(7));
        $this->assertSame(999999999, Public_reader::parsePage(str_repeat('9', 40)));

        foreach ([null, ['a'], 5, "\xff\xfe", "  \n\0 "] as $value) $this->assertSame('', Public_reader::parseSearch($value));
        $this->assertSame('a b', Public_reader::parseSearch("  a\0b "));
        $this->assertSame(Public_reader::MAX_SEARCH_LENGTH, mb_strlen(Public_reader::parseSearch(str_repeat('가', 500))));

        foreach (['0', '-1', '012', '12abc', '1e1', ' 1', "1\n", '', null, ['1'], true, str_repeat('9', 20)] as $value) $this->assertNull(Public_reader::parseKey($value, true), json_encode($value));
        $this->assertSame('12', Public_reader::parseKey(12, true));
        $this->assertSame('ab-1', Public_reader::parseKey('ab-1', false));
        foreach (['', ['a'], "\xff", str_repeat('a', 256)] as $value) $this->assertNull(Public_reader::parseKey($value, false));
    }
}

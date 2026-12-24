<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Member_article.php';
require_once APPPATH.'libraries/Member_comment.php';

/**
 * 댓글로 저장하고 보일 글자 (빌더-235, docs/builder/components.md 7-19). 화면과 API 는 integration/BoardCommentTest
 */
class MemberCommentRuleTest extends TestCase
{
    public function testCleanContent(): void
    {
        foreach ([
            "  한 줄 \r\n두  줄\r세 줄\u{2028}넷 " => "한 줄\n두  줄\n세 줄\n넷",
            "a\n\n\n \n\t\nb\n\n" => "a\n\nb",
            "a\u{202E}cba\u{202C}\u{2066}\u{200F}b" => 'acbab',
            "a\0b\x1Bc\td" => 'a b c d',
            '<b>굵게</b> &amp; https://a.test' => '<b>굵게</b> &amp; https://a.test',
            // 이모지를 잇는 문자는 둔다
            "👨\u{200D}👩\u{200D}👧" => "👨\u{200D}👩\u{200D}👧",
            "a\xff" => '',
            '' => '',
        ] as $value => $expected) {
            $value = (string)$value;
            $this->assertSame($expected, Member_comment::cleanContent($value), json_encode($value));
            $this->assertSame($expected, Member_comment::cleanContent($expected));
        }
        // 표에 들어가는 가장 긴 글
        $this->assertSame("a\n\nb", Member_comment::cleanContent('a'.str_repeat("\n", 65000).'b'));
    }
}

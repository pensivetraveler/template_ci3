<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'helpers/builder/builder_page_helper.php';

/**
 * 사용자 페이지의 제목·검색 정보와 스크립트 문구 (빌더-192, docs/builder/v5-web-pages.md 2-6)
 */
class PageMetaTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('APP_URL');
        unset($_SERVER['HTTP_HOST']);
    }

    public function testSiteUrlComesFromSettingOnly(): void
    {
        $_SERVER['HTTP_HOST'] = 'evil.test';
        $expected = [
            'https://a.example.com/' => 'https://a.example.com', 'http://localhost:8080' => 'http://localhost:8080', ' https://a.test/shop/ ' => 'https://a.test/shop',
            '' => '', 'a.example.com' => '', 'javascript:alert(1)' => '', 'https://a.test/"><script>' => '', 'https://user:pw@a.test' => '', 'https://a.test?x=1' => '',
        ];
        foreach ($expected as $value => $url) {
            putenv("APP_URL=$value");
            $this->assertSame($url, get_site_url(), $value);
        }
    }

    public function testMeta(): void
    {
        $seo = ['title' => '회사 소개', 'description' => "첫 줄\n  둘째 줄", 'image' => 'public/a.png'];
        $meta = get_page_meta($seo, '우리 회사', 'https://a.test', '/about', true);
        $this->assertSame(['회사 소개 - 우리 회사', '첫 줄 둘째 줄', '', 'https://a.test/about'], [$meta['title'], $meta['description'], $meta['robots'], $meta['canonical']]);
        $this->assertSame(['og:type' => 'website', 'og:site_name' => '우리 회사', 'og:title' => '회사 소개', 'og:description' => '첫 줄 둘째 줄', 'og:url' => 'https://a.test/about', 'og:image' => 'https://a.test/public/a.png'], $meta['og']);

        // 사이트 주소가 없으면 요청 주소로 대신하지 않고 뺀다
        $meta = get_page_meta($seo, '우리 회사', '', '/about', true);
        $this->assertSame('', $meta['canonical']);
        $this->assertSame([], array_intersect_key($meta['og'], ['og:url' => 1, 'og:image' => 1]));

        $meta = get_page_meta(['noindex' => true] + $seo, '우리 회사', 'https://a.test', '/about', true);
        $this->assertSame(['noindex', ''], [$meta['robots'], $meta['canonical']]);
        $this->assertSame('회사 소개', $meta['og']['og:title']);

        // 회원·비로그인 전용 화면은 설정과 상관없이 색인하지 않는다
        $meta = get_page_meta(['noindex' => false] + $seo, '우리 회사', 'https://a.test', '/about', false);
        $this->assertSame(['noindex', '', []], [$meta['robots'], $meta['canonical'], $meta['og']]);

        $this->assertSame('우리 회사', get_page_meta([], '우리 회사', '', '/', true)['title']);
        $this->assertSame('회사 소개', get_page_meta($seo, '', '', '/', true)['title']);
        foreach (['javascript:alert(1)', '//evil.test/a.png', 'https://a.test/"x', ['a']] as $image) {
            $this->assertArrayNotHasKey('og:image', get_page_meta(['image' => $image], 'A', 'https://a.test', '/', true)['og']);
        }
    }

    public function testLocaleKeepsOnlyWhatScriptsUse(): void
    {
        $language = [
            'Delete' => '삭제', 'Import Menus From Config' => '메뉴 가져오기', 'form_validation_required' => '필수',
            'nav' => ['Menu Auth' => '메뉴 권한'], 'company' => ['company_name' => '업체명', 'memo' => '메모'], 'common' => ['created_dt' => '등록일자', 'del_yn' => '삭제 여부'],
        ];
        $vars = ['list-1' => ['LIST_COLUMNS' => [['field' => 'x', 'label' => 'company.company_name'], ['label' => 'article.created_dt']]]];
        $this->assertSame([
            'Delete' => '삭제', 'form_validation_required' => '필수', 'company' => ['company_name' => '업체명'], 'common' => ['created_dt' => '등록일자'],
        ], get_page_locale($language, $vars));
    }
}

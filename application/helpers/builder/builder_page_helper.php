<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 사용자 페이지(web)의 제목·검색 정보와 화면 스크립트에 넘길 문구 (docs/builder/v5-web-pages.md 2-6). CI 에 기대지 않는다.
 */

/**
 * 화면 스크립트(public/assets/builder/js)가 getLocale() 로 찾는 문구. 언어 파일에는 관리자 화면 문구도 있어 전체를 내보내지 않는다.
 * 빠진 것은 WebPageTest::testScriptLocaleIsComplete 가 알린다
 */
const PAGE_SCRIPT_LOCALE = [
    'Yes', 'No', 'Cancel', 'Delete', 'Edit', 'Reply', 'Close', 'Search', 'Download', 'Complete', 'List', 'Today', 'Month', 'All day', 'more',
    'Add Record', 'Edit Record', 'Add New Record', 'Upload Excel', 'Delete Selected', 'No rows selected', 'Deleted', 'Failed',
    'Export', 'Print', 'Excel', 'Csv', 'Pdf', 'Copy', 'Open In New Window', 'Too many windows are open',
    'Do you really want to delete?', "You can't undo this action", 'Delete Completed', 'Registered Successfully', 'Your Data Is Updated',
    'Data Not Exist', 'An Error Occurred', 'Request Failed', 'No Option Available', 'Drop files here or click to upload', 'End Date must be on or after Start Date',
    'No logs found', 'No logs match the current filters', 'No data to display', 'Too many items to display', 'Others', 'Count', 'Sum', 'Average', 'Item',
];

if ( ! function_exists('get_site_url'))
{
    /**
     * 설정(.env APP_URL)에 적은 사이트 주소, 끝의 / 없이. 비었거나 주소 모양이 아니면 ''.
     * base_url() 은 요청의 Host 를 따를 수 있어(config.php) 검색 엔진에 알리는 주소로 쓰지 않는다
     */
    function get_site_url(): string
    {
        $url = rtrim(trim((string)getenv('APP_URL')), '/');
        return preg_match('~^https?://[A-Za-z0-9.-]+(:\d+)?(/[\w.\~%-]+)*$~D', $url) ? $url : '';
    }
}

if ( ! function_exists('get_return_path'))
{
    /**
     * 로그인 뒤 돌아갈 주소로 쓸 수 있는 사이트 안 경로면 그대로, 아니면 ''.
     *  - '/' 로 시작하는 경로와 쿼리만. 주소를 만들 때 앞에 사이트 주소를 붙인다(rtrim(base_url(), '/').경로)
     *  - 브라우저·서버가 다르게 읽을 수 있는 경로는 받지 않는다: '//', 역슬래시, 공백·제어 문자, '.'·'..' 마디, 그것들과 '/'·'%' 의 % 표기
     * @param string[] $closed 돌아가지 않을 첫 마디 (소문자). 로그인·로그아웃 화면, 다른 플랫폼
     */
    function get_return_path($value, array $closed): string
    {
        // 보이는 ASCII 만 (한글 주소는 % 표기로 온다). 역슬래시와 # 은 뺀다
        if (!is_string($value) || strlen($value) > 1000 || !preg_match('~^/[\x21\x22\x24-\x5B\x5D-\x7E]*$~D', $value)) return '';

        $path = explode('?', $value, 2)[0];
        $decoded = rawurldecode($path);
        if (substr_count($decoded, '/') !== substr_count($path, '/') || strpos($decoded, '//') !== false) return '';
        if (preg_match('/[\p{C}\p{Z}\\\\%]/u', $decoded) !== 0) return '';

        $segments = explode('/', strtolower(substr($decoded, 1)));
        if (array_intersect($segments, ['.', '..']) || in_array($segments[0], $closed, true)) return '';
        return $value;
    }
}

if ( ! function_exists('get_page_meta'))
{
    /**
     * head 에 넣을 값 (이스케이프 전). 없는 것은 ''
     * @param array $seo 메서드 설정의 seo {title, description, image, noindex}
     * @param bool $isPublic access 가 public 인 화면. 아니면 noindex 이고 주소·공유 정보를 내지 않는다
     * @param string $path 이 화면의 대표 경로 ('/about')
     */
    function get_page_meta(array $seo, string $siteName, string $siteUrl, string $path, bool $isPublic): array
    {
        $text = function (string $key) use ($seo): string {
            $value = is_string($seo[$key] ?? null) ? $seo[$key] : '';
            if (strpos($value, 'lang:') === 0) $value = (string)lang(substr($value, 5));
            return trim((string)preg_replace('/\s+/u', ' ', $value));
        };
        $title = $text('title');
        $description = $text('description');
        $isIndexed = $isPublic && empty($seo['noindex']);
        $url = $siteUrl === '' ? '' : $siteUrl.$path;

        $image = is_string($seo['image'] ?? null) ? $seo['image'] : '';
        if (!preg_match('`^https?://[A-Za-z0-9._:/?#@!$&()*+,;=%-]+$`D', $image)) {
            // 사이트 안 경로. 공유 화면은 전체 주소만 읽으므로 사이트 주소가 없으면 뺀다
            $image = $siteUrl !== '' && preg_match('~^/?[\w.%-][\w./%-]*$~D', $image) ? $siteUrl.'/'.ltrim($image, '/') : '';
        }

        return [
            'title' => $title === '' || $title === $siteName ? $siteName : ($siteName === '' ? $title : "{$title} - {$siteName}"),
            'description' => $description,
            'robots' => $isIndexed ? '' : 'noindex',
            'canonical' => $isIndexed ? $url : '',
            'og' => !$isPublic ? [] : array_filter([
                'og:type' => 'website', 'og:site_name' => $siteName, 'og:title' => $title === '' ? $siteName : $title,
                'og:description' => $description, 'og:url' => $url, 'og:image' => $image,
            ], 'strlen'),
        ];
    }
}

if ( ! function_exists('get_page_locale'))
{
    /**
     * 언어 줄 가운데 화면 스크립트와 이 화면의 블록 설정($vars)이 쓰는 것만.
     * 블록 설정의 칸 이름은 'company_name' 이나 'company.company_name' 으로 온다 — getLocale() 이 찾는 순서와 같게 묶음·common 묶음까지 본다
     */
    function get_page_locale(array $language, array $vars): array
    {
        $locale = array_intersect_key($language, array_flip(PAGE_SCRIPT_LOCALE));
        foreach ($language as $key => $line) if (strpos((string)$key, 'form_validation_') === 0) $locale[$key] = $line;

        array_walk_recursive($vars, function ($name) use ($language, &$locale) {
            if (!is_string($name) || $name === '') return;
            if (is_string($language[$name] ?? null)) $locale[$name] = $language[$name];
            if (substr_count($name, '.') !== 1) return;
            [$group, $key] = explode('.', $name);
            foreach ([$group, 'common'] as $section) {
                if (!is_array($language[$section] ?? null) || !isset($language[$section][$key])) continue;
                $locale[$section][$key] = $language[$section][$key];
                break;
            }
        });
        return $locale;
    }
}

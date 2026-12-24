<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 검색 엔진이 읽는 /sitemap.xml 과 /robots.txt (custom_routes.php, docs/builder/v5-web-pages.md 2-6).
 *
 * - 화면 컨트롤러가 아니다: web/Common 을 거치지 않아 자동 로그인·토큰 검사가 없고, 세션도 남기지 않는다
 * - 넣을 화면과 주소는 화면을 여는 것과 같은 함수로 정한다(get_route_access, web/Common 의 정적 함수, get_page_meta). 행은 Public_reader 로만 읽는다
 */
class Crawler_files extends MY_Controller
{
    use BuilderCommonTrait;

    /** 사이트맵 규격의 한도: 파일 하나에 주소 5만 개, 50MB */
    private const MAX_URLS = 50000;
    private const MAX_BYTES = 52428800;

    /** 만든 사이트맵을 다시 쓰는 시간(초). 닫은 글의 주소가 남는 가장 긴 시간이다 */
    private const CACHE_SECONDS = 600;
    private const CACHE_NAME = 'sitemap_xml';

    protected string $flag = 'web';
    protected array $allowedMethods = [];

    public function _remap($method, $params = [])
    {
        // autoload 가 연 세션을 저장하지 않고 닫는다. 새 세션 행도 쿠키도 남지 않고, 로그인한 사람의 세션은 그대로다
        if(session_status() === PHP_SESSION_ACTIVE) session_abort();
        header_remove('Set-Cookie');

        $this->load->helper('builder/builder_page');
        parent::_remap($method, $params);
    }

    /** 누구나 여는 화면과 공개 레코드의 대표 주소. canonical 처럼 .env APP_URL 이 없으면 낼 주소가 없다 → 404 */
    public function sitemap()
    {
        if(get_site_url() === '') show_404();

        $xml = $this->cache->file->get(self::CACHE_NAME);
        if(!is_string($xml)) {
            $xml = $this->makeSitemap($this->getUrls());
            if($xml === '') show_404();
            $this->cache->file->save(self::CACHE_NAME, $xml, self::CACHE_SECONDS);
        }
        $this->send('application/xml', $xml);
    }

    /** 운영이 아니면 전부 막는다 */
    public function robots()
    {
        if(ENVIRONMENT !== 'production') $this->send('text/plain', "User-agent: *\nDisallow: /\n");

        // 누구나 아는 템플릿 기본 이름만 적는다. except_folders 에서 읽지 않는 까닭: 관리자 주소를 바꾼 프로젝트의 새 이름을 여기서 알리게 된다
        $text = "User-agent: *\nDisallow: /admin$\nDisallow: /admin/\nDisallow: /api/\n";
        $siteUrl = get_site_url();
        if($siteUrl !== '') $text .= "\nSitemap: {$siteUrl}/sitemap.xml\n";
        $this->send('text/plain', $text);
    }

    /** 운영의 출력 훅(compress)은 줄바꿈을 지우므로 여기서 보내고 끝낸다 */
    private function send(string $type, string $body): void
    {
        $this->output->set_content_type($type, 'utf-8')->set_output($body)->_display();
        exit;
    }

    /** 주소가 하나도 없으면 '' (빈 urlset 은 규격에 맞지 않는다). 한도를 넘는 주소는 뒤에서부터 빠지고 로그를 남긴다 */
    private function makeSitemap(iterable $urls): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        $end = "</urlset>\n";
        $count = 0;
        foreach ($urls as $url) {
            $line = '<url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8')."</loc></url>\n";
            if($count >= self::MAX_URLS || strlen($xml) + strlen($line) + strlen($end) > self::MAX_BYTES) {
                log_message('error', "sitemap.xml is full at {$count} addresses - the rest is left out");
                break;
            }
            $xml .= $line;
            $count++;
        }
        return $count ? $xml.$end : '';
    }

    /** 화면을 모두 낸 다음 레코드를 낸다. 넘칠 때 화면이 빠지지 않게 */
    private function getUrls(): Generator
    {
        $this->loadConfigs(['builder_base_config', 'builder_form_config', 'builder_nav_config', 'builder_route_config', 'builder_method_config', 'builder_list_config', 'builder_filter_config', 'builder_view_config']);
        $this->load->library('public_reader', null, 'publicReader');

        $records = [];
        foreach (array_keys($this->config->item('route_config') ?: []) as $class) {
            foreach ($this->getPublicScreens((string)$class) as [$url, $resource, $getLink]) {
                if($resource === null) yield $url.$getLink([]);
                else $records[] = [$url, $resource, $getLink];
            }
        }
        foreach ($records as [$url, $resource, $getLink]) {
            // 하나 더 읽어 넘친 것을 안다
            foreach ($this->publicReader->getKeys($resource, self::MAX_URLS + 1) ?? [] as $key) {
                $path = get_record_path($getLink([$key]), $key);
                if($path !== '') yield $url.$path;
            }
        }
    }

    /**
     * 이 클래스에서 누구나 열고 검색에 나오는 화면 [[사이트 주소, 레코드의 리소스 또는 null, 뒤의 값 => 경로], …].
     * 404 이거나 다른 곳으로 옮기는 화면은 뺀다
     */
    private function getPublicScreens(string $class): array
    {
        $entry = $this->resourceLoader->routeEntry($class);
        if($this->resourceLoader->routeKey($class) !== $class || empty($entry['methods']) || !is_array($entry['methods'])) return [];
        $names = array_filter(array_keys($entry['methods']), function ($name) use ($entry): bool { return get_route_access($entry, $name) === 'public'; });
        if(!count($names)) return [];

        $controller = ucfirst($class);
        $file = APPPATH."controllers/web/{$controller}.php";
        if(!is_file($file)) return [];
        require_once $file;
        if(!is_subclass_of($controller, 'Common') || !$controller::isEnabled()) return [];

        $properties = $this->fillRouteConfigProperties($class, $entry)['properties'];
        $screens = [];
        foreach ($names as $name) {
            // 기준 메서드가 따로 있으면 /class/index 는 그 화면을 연다
            if($name === 'index' && $properties['baseMethod'] !== 'index') continue;
            $config = $this->fillMethodConfigProperties($entry['methods'][$name]);
            // 화면의 canonical 과 같은 규칙. noindex 면 ''
            $url = get_page_meta(is_array($config['seo'] ?? null) ? $config['seo'] : [], '', get_site_url(), '', true)['canonical'];
            if($url === '') continue;

            $getLink = function (array $params) use ($controller, $class, $name, $properties): string { return $controller::getScreenLink($class, $name, $properties, $params); };
            $resource = $this->getRecordResource($config);
            if($resource === '') continue;
            // 주소의 값으로 거르기만 하는 목록은 어떤 값이 있는지 모른다
            if($resource === null && count(array_filter(is_array($config['widgets'] ?? null) ? $config['widgets'] : [], 'is_address_key_block'))) continue;
            // 기준 메서드는 클래스 주소로 열려 함수를 찾는 이름이 index 다
            $method = $resource === null && $getLink([]) === "/{$class}" ? 'index' : $name;
            $function = $controller::findScreenFunction($method, $class, $properties, $config);
            if($function === '') continue;
            if(method_exists($controller, $function)) {
                // 주소의 값을 받는 함수는 값 없이 열면 404 일 수 있다. 어떤 값이 있는지는 block.record 만 안다
                if($resource === null && (new ReflectionMethod($controller, $function))->getNumberOfParameters() > 0) continue;
            }elseif(!empty($config['properties']['perform']) || !empty($config['properties']['redirectUri'])) continue;

            $screens[] = [$url, $resource, $getLink];
        }
        return $screens;
    }

    /** 화면이 그리는 레코드의 리소스. block.record 가 없으면 null, 어느 키로 열어도 404 인 설정(공개하지 않음, 틀린 bind, 서로 다른 리소스)이면 '' */
    private function getRecordResource(array $config): ?string
    {
        $resource = null;
        foreach (is_array($config['widgets'] ?? null) ? $config['widgets'] : [] as $widget) {
            if(($widget['component'] ?? '') !== 'block.record') continue;
            $name = $widget['settings']['resource'] ?? '';
            if(!is_string($name) || $name === '' || ($resource !== null && $name !== $resource)) return '';
            $resource = $name;
            $section = $this->config->item($this->resourceLoader->entityConfigName('public', $name));
            if(!is_array($section) || !is_array($section['fields'] ?? null) || count(get_bind_errors($widget['settings']['bind'] ?? null, $section['fields']))) return '';
        }
        return $resource;
    }
}

<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Resource_applier.php';

/**
 * 새 사용자 페이지의 설정 파일과 빈 컨트롤러 (빌더-236, docs/builder/resources.md 13장). module/cli page_create 가 쓴다.
 * 이름을 보고 내용을 만들 뿐이고, 쓰기는 Resource_applier::write() 다. 못 만들면 RuntimeException.
 */
class Page_creator
{
    /** 글자로는 이름(T_STRING)이지만 클래스 이름으로 쓸 수 없는 것. 서버의 PHP 가 올라가도 열리게 8.x 의 것까지 */
    private const PHP_NAMES = ['self', 'parent', 'static', 'int', 'float', 'bool', 'string', 'true', 'false', 'null', 'void', 'iterable', 'object', 'mixed', 'never', 'match', 'enum', 'readonly', 'fn', 'resource', 'numeric'];
    /** CodeIgniter 가 정한 이름 (user guide: Reserved Names) */
    private const CI_NAMES = ['ci_controller', 'default', 'index'];
    /** .htaccess 가 index.php 로 넘기지 않는 앞글자와, 403 을 주는 이름 */
    public const SERVER_PREFIXES = ['images', 'css', 'docs', 'js', 'system', 'public'];
    public const SERVER_NAMES = ['docs', 'tests', 'scripts', 'docker', 'logs', 'vendor', 'node_modules'];

    private Resource_loader $loader;
    private Resource_converter $converter;
    private CI_Config $config;
    /** 주소 규칙 (CI_Router::$routes, custom_routes.php) */
    private array $routes;

    public function __construct(Resource_loader $loader, Resource_converter $converter, CI_Config $config, array $routes)
    {
        $this->loader = $loader;
        $this->converter = $converter;
        $this->config = $config;
        $this->routes = $routes;
    }

    /**
     * 만들 파일. Resource_applier::write() 에 준다. 통합형을 넣은(loadMergedResources) 뒤의 설정에서 부른다
     * @return array [파일 => ['before' => null, 'after' => 내용, 'sets' => 다시 읽은 값의 확인(설정 파일만)]]
     */
    public function plan(string $class, string $title): array
    {
        $reason = $this->findNameProblem($class);
        if($reason !== '') throw new RuntimeException("cannot use the name '".preg_replace('/[^\x20-\x7E]/', '?', $class)."': {$reason}");
        $title = $this->cleanTitle($title);

        $data = ['route' => [
            'category' => 'page',
            'type' => 'page',
            'subtype' => 'base',
            'methods' => ['index' => [
                'category' => 'blank',
                // 공개는 개발자가 파일에서 한다
                'access' => ['USR000'],
                'seo' => ['title' => $title],
                'widgets' => Page_draft::clean(['widgets' => [['component' => 'block.text', 'settings' => ['title' => $title, 'level' => 'h1']]]])['widgets'],
            ]],
        ]];
        $this->requireValid($class, $data);

        return [
            APPPATH.'controllers/web/'.ucfirst($class).'.php' => ['before' => null, 'after' => self::controllerCode('web', $class)],
            APPPATH."config/extra/web/resources/{$class}.php" => ['before' => null, 'after' => $this->converter->mergedFileContent($class, $data), 'sets' => [[[], $data]]],
        ];
    }

    /** 화면 컨트롤러의 뼈대. $class 는 findNameProblem() 을 지난 이름만, $body 는 코드에 적은 것만 준다 */
    public static function controllerCode(string $flag, string $class, string $body = ''): string
    {
        return "<?php\ndefined('BASEPATH') or exit('No direct script access allowed');\n\nrequire_once __DIR__.'/Common.php';\n\n"
            ."/** 화면 설정은 config/extra/{$flag}/resources/{$class}.php */\nclass ".ucfirst($class)." extends Common\n{\n{$body}}\n";
    }

    /** 이 이름을 쓸 수 없는 까닭. 쓸 수 있으면 ''. resource_create 도 쓴다 */
    public function findNameProblem(string $class, string $flag = 'web'): string
    {
        if(!preg_match('/^[a-z][A-Za-z0-9_]{0,63}$/D', $class)) return 'it must start with a lowercase letter and have only letters, digits and _ (up to 64)';
        $lower = strtolower($class);
        if(in_array($lower, self::CI_NAMES, true)) return 'CodeIgniter uses it';

        // 맥의 디스크와 PHP 의 클래스는 대소문자를 가리지 않는다
        foreach (glob(APPPATH."controllers/{$flag}/*") ?: [] as $file) {
            if(strtolower(basename($file, '.php')) === $lower) return "application/controllers/{$flag}/".basename($file).' already exists';
        }
        $names = array_map(function ($file) { return basename($file, '.php'); }, glob(APPPATH."config/extra/{$flag}/resources/*.php") ?: []);
        foreach (array_merge($names, array_map('strval', array_keys($this->config->item('route_config') ?: []))) as $name) {
            // form_our_team_config 처럼 설정 이름이 같아지는 것도 (ourTeam 과 our_team)
            if(strtolower($name) === $lower || builder_config_name($name) === builder_config_name($class)) return "the settings of '{$name}' already exist";
        }

        $token = token_get_all('<?php '.ucfirst($class))[1];
        if(!is_array($token) || $token[0] !== T_STRING || in_array($lower, self::PHP_NAMES, true)) return 'it is a reserved word of PHP';
        if(class_exists($class) || interface_exists($class) || trait_exists($class)) return 'a PHP class has this name';
        foreach (glob(APPPATH.'{core,libraries,models,traits}/*.php', GLOB_BRACE) ?: [] as $file) {
            if(strtolower(basename($file, '.php')) === $lower) return str_replace(APPPATH, 'application/', $file).' has this class name';
        }

        // 첫 플랫폼이 아니면 주소가 /{플랫폼}/{이름} 이라 웹 서버가 막는 이름과 겹치지 않는다
        $prefix = $flag === ($this->routes['default_platform'] ?? '') ? '' : "{$flag}/";
        if($prefix === '') {
            foreach (self::SERVER_PREFIXES as $name) if(strpos($lower, $name) === 0) return "the web server does not pass addresses that start with '{$name}' to the application (.htaccess)";
            if(in_array($lower, self::SERVER_NAMES, true)) return 'the web server refuses this address (.htaccess)';
            foreach (scandir(FCPATH) ?: [] as $name) if(strtolower($name) === $lower) return "a file or folder '{$name}' of the project has this address";
        }
        foreach ([$class, $lower, "{$class}/list"] as $address) {
            if($this->findRoute($prefix.$address) !== "{$flag}/{$address}") return "the address /{$prefix}{$address} does not open a {$flag} page (config/extra/custom_routes.php)";
        }
        return '';
    }

    /** 이 주소를 여는 규칙의 결과. CI_Router::_parse_routes() 와 같은 차례와 식이다. 함수로 된 규칙과 맞는 규칙이 없는 것은 '' */
    private function findRoute(string $address): string
    {
        foreach ($this->routes as $key => $value) {
            if(is_array($value)) $value = array_change_key_case($value, CASE_LOWER)['get'] ?? null;
            if($value === null) continue;
            $pattern = '#^'.str_replace([':any', ':num'], ['[^/]+', '[0-9]+'], $key).'$#';
            if(!preg_match($pattern, $address)) continue;
            return is_string($value) ? preg_replace($pattern, $value, $address) : '';
        }
        return '';
    }

    /** 제목은 글자로만 쓰인다. 파일에는 따옴표 안의 값으로, 화면에는 이스케이프해 나간다 */
    private function cleanTitle(string $title): string
    {
        $title = trim($title);
        if($title === '') throw new RuntimeException('the title is empty');
        if(!mb_check_encoding($title, 'UTF-8') || preg_match('/[\p{C}\x{2028}\x{2029}]/u', $title)) throw new RuntimeException('the title has characters that cannot be shown');
        if(mb_strlen($title, 'UTF-8') > 100) throw new RuntimeException('the title is longer than 100 characters');
        if(strpos($title, 'lang:') === 0) throw new RuntimeException("a title that starts with 'lang:' is read as the name of a translation");
        return $title;
    }

    /** resource_check 와 같은 검사 */
    private function requireValid(string $class, array $data): void
    {
        $config = $this->config->config;
        $config['route_config'][$class] = $data['route'];
        $checker = new Resource_checker(null, null, 'web');
        $errors = [];
        foreach (array_merge($checker->checkMergedFile($class, $data), $checker->checkResource($config, 'web', $class, [])) as $issue) {
            if($issue['level'] === 'error') $errors[] = Resource_checker::format($issue);
        }
        if(count($errors)) throw new RuntimeException("the new page has errors, nothing was written\n  ".implode("\n  ", $errors));
    }
}

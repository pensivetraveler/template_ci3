<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Resource_exporter.php';
require_once __DIR__.'/Page_image.php';

/**
 * resource_export 의 JSON 을 설정 파일에 적용한다 (빌더-219, docs/builder/resources.md 11장). module/cli resource_apply 가 쓴다.
 * plan() 은 파일을 바꾸지 않고 바뀔 내용을 돌려주고, write() 가 그 내용을 파일에 쓴다.
 * 새 리소스(planNew)는 Resource_creator 가 이름과 접근을 본 뒤에 부른다.
 * JSON 은 믿지 않는 자료다. 파일 경로는 JSON 에서 받지 않고, 값은 글자·숫자·배열로만 적는다.
 * 통합형을 넣기(loadMergedResources) 전의 설정에서 부른다. 못 하면 RuntimeException.
 */
class Resource_applier
{
    /** 접근과 관계있는 설정 키. 바뀌면 plan 의 access 로 따로 알린다 (web 의 access 는 실제로 열리는 대상으로 견준다) */
    private const ACCESS_KEYS = ['allowNoLogin', 'noIndex', 'allows', 'checkOwner', 'perform', 'mode', 'actions', 'layout', 'isAuth', 'isLogin', 'isSuper', 'isUse', 'user_cd'];

    private Resource_loader $loader;
    private Resource_converter $converter;
    private CI_Config $config;
    /** @var string[] 아직 지우지 않은 임시 파일 */
    private array $temporary = [];

    public function __construct(Resource_loader $loader, Resource_converter $converter, CI_Config $config)
    {
        $this->loader = $loader;
        $this->converter = $converter;
        $this->config = $config;
    }

    /* --------------------------------------------------------------- */
    /* JSON                                                             */
    /* --------------------------------------------------------------- */

    /**
     * JSON 을 읽고 겉모양을 본다. 화면 하나면 screen, 리소스 전체면 resource, 사이트 공통 모양이면 site 가 있다
     * @param bool $isNew 새 리소스(resource_create). 견줄 파일이 없으므로 base_hash 없이 resource 만 받는다
     */
    public static function readDoc(string $json, bool $isNew = false): array
    {
        try {
            $doc = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('cannot read the JSON: '.$e->getMessage());
        }
        if(!is_array($doc)) throw new RuntimeException('the JSON must be an object');

        if($isNew) $keys = ['format', 'platform', 'class', 'resource'];
        elseif(array_key_exists('site', $doc)) $keys = ['format', 'platform', 'base_hash', 'site'];
        else $keys = array_key_exists('screen', $doc) || array_key_exists('method', $doc)
            ? ['format', 'platform', 'class', 'method', 'base_hash', 'screen'] : ['format', 'platform', 'class', 'base_hash', 'resource'];
        $problems = [];
        if($isNew && array_key_exists('base_hash', $doc)) throw new RuntimeException('base_hash is for changing a file (resource_apply) - a new resource has none, remove it');
        foreach (array_diff(array_map('strval', array_keys($doc)), $keys) as $key) $problems[] = self::printable($key).': unknown key';
        foreach (array_diff($keys, array_keys($doc)) as $key) $problems[] = "{$key}: required key is missing";
        self::stopOn('wrong JSON', $problems);

        if($doc['format'] !== Resource_exporter::FORMAT) $problems[] = 'format: must be '.Resource_exporter::FORMAT;
        if(!self::isName($doc['platform'], '/^[a-z]+$/D')) $problems[] = 'platform: invalid name';
        if(in_array('class', $keys, true) && !self::isName($doc['class'])) $problems[] = 'class: invalid name';
        if(isset($keys[5]) && !self::isName($doc['method'])) $problems[] = 'method: invalid name';
        if(!$isNew && !self::isName($doc['base_hash'], '/^[0-9a-f]{64}$/D')) $problems[] = 'base_hash: must be the SHA-256 from resource_export';
        if(!is_array($doc[end($keys)])) $problems[] = end($keys).': must be an object';
        self::stopOn('wrong JSON', $problems);
        return $doc;
    }

    private static function isName($value, string $pattern = '/^[A-Za-z][A-Za-z0-9_]*$/D'): bool
    {
        return is_string($value) && preg_match($pattern, $value);
    }

    /* --------------------------------------------------------------- */
    /* 바뀔 내용                                                         */
    /* --------------------------------------------------------------- */

    /**
     * @param array $doc readDoc() 의 값
     * @return array changes·access·comments·notes·warnings(출력할 줄 목록), files: [파일 => ['before' => 지금 내용|null, 'after' => 새 내용, 'sets' => [[키 목록, 값], …]]]. 바뀔 것이 없으면 files 가 빈다
     */
    public function plan(array $doc): array
    {
        self::requireDeveloperCli();
        if(isset($doc['site'])) return $this->planSite($doc);
        $flag = $doc['platform'];
        $class = $doc['class'];
        if(!is_dir(APPPATH."controllers/{$flag}") || !is_dir(APPPATH."config/extra/{$flag}")) throw new RuntimeException("no such platform: {$flag}");

        $original = $this->config->config;
        try {
            $exporter = new Resource_exporter($this->loader, $this->converter, $original);
            $settings = [];
            // 계산하는 값이나 다른 코드가 바꾼 값은 내보내기가 거절한다
            $current = isset($doc['screen']) ? $exporter->exportScreen($flag, $class, $doc['method']) : $exporter->exportResource($flag, $class);
            foreach ($exporter->findSettings($flag, $class) as $setting) $settings[implode('.', $setting['path'])] = $setting;
            if($current['class'] !== $class) throw new RuntimeException("no such resource: {$flag}/{$class} (did you mean {$current['class']}?)");

            $plan = ['changes' => [], 'access' => [], 'comments' => [], 'notes' => [], 'warnings' => [], 'files' => []];
            $wanted = isset($doc['screen']) ? $this->wantedScreen($doc, $settings['route']['value'], $plan) : $this->wantedSettings($flag, $doc['resource'], $current['resource'], $plan);
            if(!count($wanted)) return $plan;

            if($doc['base_hash'] !== $current['base_hash']) {
                $name = isset($doc['screen']) ? 'screen' : 'resource';
                self::stopOnChangedFile(self::differences($current[$name], $doc[$name]));
            }

            foreach ($wanted as [$path, $old, $new]) $plan['changes'] = array_merge($plan['changes'], $old === null ? [self::pathName($path).': added '.self::short($new)] : self::differences($old, $new, $path));
            $plan['files'] = $this->planFiles($flag, $class, $wanted, $settings, $plan);
            $this->checkResult($doc, $wanted, $settings, $plan, $original);
            return $plan;
        } finally {
            $this->config->config = $original;
        }
    }

    /**
     * 새 리소스의 통합형 파일. 빈 값도 받은 그대로 적는다(다시 내보낸 값이 같다). 이름이 비었는지와 접근은 Resource_creator 가 보았다
     * @return array plan() 과 같다
     */
    public function planNew(string $flag, string $class, array $resource): array
    {
        self::requireDeveloperCli();
        self::requireResourceShape($resource);
        $this->converter->literal($resource, 0, ['resource']);
        $original = $this->config->config;
        try {
            $plan = ['changes' => [], 'access' => $this->accessChanges($flag, $resource, [], true), 'comments' => [], 'notes' => [], 'warnings' => [], 'files' => []];
            $wanted = $problems = [];
            foreach (self::flatten($resource) as $name => [$path, $value]) {
                $wanted[] = [$path, null, $value];
                if($path[0] === 'methods' && !in_array($path[1], self::methodNames($resource), true)) $problems[] = "{$name}: no such method in the route";
                // 화면은 하나씩 보인다
                $screens = $path === ['route'] && is_array($value['methods'] ?? null) ? $value['methods'] : [];
                foreach ($screens as $method => $config) $plan['changes'][] = self::pathName(['route', 'methods', $method]).': added '.self::short($config);
                if(!count($screens)) $plan['changes'][] = self::pathName($path).': added '.self::short($value);
            }
            self::stopOn('wrong resource', $problems);
            $plan['files'][APPPATH."config/extra/{$flag}/resources/{$class}.php"] = ['before' => null, 'after' => $this->converter->mergedFileContent($class, $resource), 'sets' => [[[], $resource]]];
            $this->checkResult(['platform' => $flag, 'class' => $class, 'resource' => $resource], $wanted, [], $plan, $original);
            return $plan;
        } finally {
            $this->config->config = $original;
        }
    }

    /** 사이트 공통 모양(토큰, 위 메뉴·바닥글). JSON 에 있는 설정만 바꾸고, 초안을 저장할 때와 같은 검사를 지난다 */
    private function planSite(array $doc): array
    {
        $original = $this->config->config;
        if($doc['platform'] !== Site_draft::PLACE['platform']) throw new RuntimeException('no site look in this platform: '.self::printable($doc['platform']));
        $parts = (new Resource_exporter($this->loader, $this->converter, $original))->findSite($doc['platform']);
        $current = Site_draft::fromParts($parts);
        $received = $doc['site'];
        // 계산하는 설정은 다른 까닭보다 먼저, 그 자리와 함께 알린다
        self::stopOn('cannot change values that are not written in the file', array_merge([], ...array_column(array_intersect_key($parts, $received), 'problems')));
        self::stopOn('wrong site', self::issueLines(Site_draft::refuse($received, $current, true)));
        if(strlen(json_encode($received, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > Page_draft::MAX_BYTES) throw new RuntimeException('the site is larger than '.Page_draft::MAX_BYTES.' bytes');

        $plan = ['changes' => [], 'access' => [], 'comments' => [], 'notes' => [], 'warnings' => [], 'files' => []];
        $new = Site_draft::clean($received);
        foreach (array_keys(SITE_BLOCKS) as $block) {
            $html = $received['nav'][$block]['html'] ?? null;
            if(!is_string($html) || $html === $new['nav'][$block]['html']) continue;
            // 파일에 이미 있던 HTML 은 다시 정화해 고치지 않는다. 그릴 때 정화한다
            if($html === ($current['nav'][$block]['html'] ?? null)) $new['nav'][$block]['html'] = $html;
            else $plan['notes'][] = "nav.{$block}.html: not allowed HTML was removed";
        }
        // 링크가 가리키는 화면은 통합형 파일에도 있다
        $this->loader->loadMergedResources($doc['platform']);
        $config = $this->config->config;
        $this->config->config = $original;
        $issues = Site_draft::check($new, $current, $config);
        self::stopOn('wrong site', self::issueLines(array_filter($issues, function ($issue) { return $issue['level'] === 'error'; })));

        // 이름 있는 값의 순서만 다른 것은 바뀐 것이 아니다 (base_hash 와 같은 기준)
        $wanted = array_filter($new, function (array $value, string $key) use ($current): bool { return Page_draft::hashValue($value) !== Page_draft::hashValue($current[$key]); }, ARRAY_FILTER_USE_BOTH);
        if(!count($wanted)) return $plan;
        foreach ($wanted as $key => $value) $plan['changes'] = array_merge($plan['changes'], self::differences($current[$key], $value, [$key]));
        if($doc['base_hash'] !== Page_draft::hashValue($current)) self::stopOnChangedFile($plan['changes']);

        $edits = [];
        foreach ($wanted as $key => $value) {
            ['file' => $file, 'code' => $code, 'range' => $range, 'path' => $path] = $parts[$key];
            $edits[$file] = array_merge($edits[$file] ?? [], $this->converter->findEdits($code, $range, $current[$key], $value, [$key]));
            $plan['files'][$file] = ['before' => $code, 'after' => '', 'sets' => array_merge($plan['files'][$file]['sets'] ?? [], [[$path, $value]])];
        }
        foreach ($edits as $file => $list) {
            foreach ($list as $edit) $this->noteComments($file, $edit, $plan);
            $plan['files'][$file]['after'] = $this->converter->applyEdits($plan['files'][$file]['before'], $list);
        }
        ksort($plan['comments'], SORT_NATURAL);
        $plan['warnings'] = array_values(array_diff(self::warningLines($issues), self::warningLines(Site_draft::check($current, $current, $config))));
        return $plan;
    }

    private static function warningLines(array $issues): array
    {
        return array_map(function ($line) { return "warning: {$line}"; }, self::issueLines(array_filter($issues, function ($issue) { return $issue['level'] !== 'error'; })));
    }

    /** 웹 요청과 운영 환경에서는 파일을 바꾸지 않는다. 명령이 아닌 곳에서 불러도 막히게 여기서 본다 */
    private static function requireDeveloperCli(): void
    {
        if(!is_cli()) throw new RuntimeException('config files can be changed only from the command line');
        if(ENVIRONMENT === 'production') throw new RuntimeException('config files cannot be changed in production - apply it in development and deploy');
    }

    /**
     * 화면 하나에서 바뀌는 키: [[통합형 위치, 지금 값(파일에 없으면 null), 새 값], …]. 초안과 같은 검사를 지난다
     */
    private function wantedScreen(array $doc, array $route, array &$plan): array
    {
        $received = $doc['screen'];
        self::stopOn('wrong screen', self::issueLines(Page_draft::refuse($received)));
        if(strlen(json_encode($received, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > Page_draft::MAX_BYTES) throw new RuntimeException('the screen is larger than '.Page_draft::MAX_BYTES.' bytes');

        $method = $route['methods'][$doc['method']];
        $current = Page_draft::fromMethod($method);
        $cleaned = Page_draft::clean($received);
        // 파일에 이미 있던 HTML 은 다시 정화해 고치지 않는다. 그릴 때 정화한다
        $written = [];
        foreach ($current['widgets'] as $widget) if(is_string($widget['settings']['html'] ?? null)) $written[] = $widget['settings']['html'];

        $changed = [];
        foreach ($cleaned['widgets'] as $index => $widget) {
            $html = $received['widgets'][$index]['settings']['html'] ?? null;
            if($html !== null && $html !== $widget['settings']['html']) {
                if(in_array($html, $written, true)) $cleaned['widgets'][$index]['settings']['html'] = $html;
                else $changed[] = "widgets[{$index}].settings.html: not allowed HTML was removed";
            }
        }
        // 모양이 틀린 값은 견주기 전에 검사기가 거절한다
        self::stopOn('wrong screen', $this->draftErrors($cleaned, $doc));

        $wanted = [];
        $receivedNormal = Page_draft::fromMethod($received);
        $cleanedNormal = Page_draft::fromMethod($cleaned);
        foreach (Page_draft::KEYS as $key) {
            // 화면이 같으면(id 없는 블록의 위치 id 까지) 건드리지 않는다. 파일에 없던 키가 빈 값인 것도 여기 든다
            if($receivedNormal[$key] === $current[$key] || $cleanedNormal[$key] === $current[$key]) continue;
            $wanted[] = [['route', 'methods', $doc['method'], $key], $method[$key] ?? null, $cleaned[$key]];
            if($key === 'widgets') $plan['notes'] = array_merge($plan['notes'], $changed);
        }
        return $wanted;
    }

    private function draftErrors(array $screen, array $doc): array
    {
        $base = $this->config->config;
        $this->loader->loadMergedResources($doc['platform']);
        $issues = Page_draft::check($screen, $this->config->config, $doc['platform'], $doc['class'], $doc['method']);
        $this->config->config = $base;
        return self::issueLines(array_filter($issues, function ($issue) { return $issue['level'] === 'error'; }));
    }

    /** 받은 리소스의 맨 위 키와 methods 의 모양. 그 안은 검사기가 본다 */
    public static function requireResourceShape(array $resource): void
    {
        $problems = [];
        foreach ($resource as $key => $value) {
            if(!in_array($key, Resource_loader::MERGED_KEYS, true)) $problems[] = self::printable((string)$key).': unknown key';
            elseif($key === 'model' ? !is_string($value) : !is_array($value)) $problems[] = "{$key}: ".($key === 'model' ? 'must be a string' : 'must be an array');
        }
        self::stopOn('wrong resource', $problems);
        foreach ($resource['methods'] ?? [] as $method => $kinds) {
            $name = self::printable("methods.{$method}");
            if(!self::isName($method) || !is_array($kinds)) { $problems[] = "{$name}: must be a method name with an object"; continue; }
            foreach ($kinds as $kind => $value) {
                if(!in_array($kind, Resource_loader::METHOD_KINDS, true)) $problems[] = $name.'.'.self::printable((string)$kind).': unknown key';
                elseif(!is_array($value)) $problems[] = "{$name}.{$kind}: must be an array";
            }
        }
        self::stopOn('wrong resource', $problems);
    }

    /** 메서드마다의 설정(methods)을 적을 수 있는 이름 */
    private static function methodNames(array $resource): array
    {
        $methods = $resource['route']['methods'] ?? [];
        return array_merge(array_map('strval', array_keys(is_array($methods) ? $methods : [])), Resource_loader::ENTITY_KINDS);
    }

    /**
     * 리소스 전체에서 바뀌는 설정: 맨 위 키마다, methods 는 메서드의 종류마다 하나. JSON 에 없는 설정은 그대로 둔다
     */
    private function wantedSettings(string $flag, array $resource, array $current, array &$plan): array
    {
        self::requireResourceShape($resource);
        $problems = [];
        $received = self::flatten($resource);
        $written = self::flatten($current);
        $methods = self::methodNames(isset($resource['route']['methods']) ? $resource : $current);
        $wanted = [];
        foreach ($received as $name => [$path, $value]) {
            if(isset($written[$name])) {
                if($written[$name][1] !== $value) $wanted[] = [$path, $written[$name][1], $value];
            }elseif($value === [] || $value === '') {
                $plan['notes'][] = "{$name}: empty and not in the file - not written";
            }else{
                if($path[0] === 'methods' && !in_array($path[1], $methods, true)) $problems[] = "{$name}: no such method in the route";
                $wanted[] = [$path, null, $value];
            }
        }
        self::stopOn('wrong resource', $problems);
        foreach (array_diff_key($written, $received) as $name => $setting) $plan['notes'][] = self::printable($name).': not in the JSON - left as it is';
        $plan['access'] = $this->accessChanges($flag, $resource, $current);
        return $wanted;
    }

    /** 맨 위 키마다, methods 는 메서드의 종류마다: ['form' => [['form'], 값], 'methods.add.form' => …] */
    private static function flatten(array $resource): array
    {
        $flat = [];
        foreach ($resource as $key => $value) {
            if($key !== 'methods') { $flat[$key] = [[$key], $value]; continue; }
            foreach (is_array($value) ? $value : [] as $method => $kinds) {
                foreach (is_array($kinds) ? $kinds : [] as $kind => $config) $flat["methods.{$method}.{$kind}"] = [['methods', (string)$method, $kind], $config];
            }
        }
        return $flat;
    }

    /* --------------------------------------------------------------- */
    /* 접근 변화                                                         */
    /* --------------------------------------------------------------- */

    /**
     * 누가 여는지·무엇이 공개되는지가 달라지는 곳. 넓어지든 좁아지든 모두 알린다
     * @param bool $isNew 새 리소스. 견줄 앞의 값이 없어 모든 키가 달라지므로, 적어도 여는 사람이 그대로인 것(isPlainForNew)은 뺀다
     */
    private function accessChanges(string $flag, array $resource, array $current, bool $isNew = false): array
    {
        $lines = [];
        $isWeb = in_array($flag, Resource_checker::ACCESS_PLATFORMS, true);
        $old = $current['route'] ?? [];
        $new = $resource['route'] ?? $old;
        foreach (is_array($new['methods'] ?? null) ? $new['methods'] : [] as $method => $config) {
            $isNewScreen = !isset($old['methods'][$method]);
            $before = $isNewScreen ? null : get_route_access($old, (string)$method);
            $after = get_route_access($new, (string)$method);
            if($isWeb && $before !== $after) $lines[] = self::pathName(['route', 'methods', $method]).': opens to '.self::accessLine($before, $after, 'no screen');
            elseif(!$isWeb && $isNewScreen && !$isNew) $lines[] = self::pathName(['route', 'methods', $method]).': new screen';
        }
        $written = self::flatten($current);
        foreach (self::flatten($resource) as $setting => [$path, $value]) {
            // 탭의 user_cd 는 보이는 칸과 저장할 수 있는 칸을 함께 정한다
            if(!in_array(end($path), ['route', 'nav', 'public', 'model', 'tabs'], true)) continue;
            $before = $this->accessValues($written[$setting][1] ?? null, $path);
            $after = $this->accessValues($value, $path);
            foreach ($before + $after as $name => $unused) {
                if($isNew && self::isPlainForNew((string)$name, $new['methods'] ?? [])) continue;
                if(($before[$name] ?? null) !== ($after[$name] ?? null)) $lines[] = "{$name}: ".self::accessLine($before[$name] ?? null, $after[$name] ?? null);
            }
        }
        return $lines;
    }

    /** 새 리소스에서 여는 사람과 상관없는 값: 배치(layout), 주소의 모양(noIndex), 적지 않아도 같은 mode(MY_Builder_WEB::getPageAuthMode). 다른 mode 는 화면이 보는 권한을 바꾸므로 알린다 */
    private static function isPlainForNew(string $name, array $methods): bool
    {
        if(preg_match('~^route\.(?:methods\.\w+\.)?(?:properties\.)?(?:layout|noIndex)$~D', $name) && !preg_match('~^route\.methods\.\w+$~D', $name)) return true;
        if(!preg_match('~^route\.methods\.(\w+)\.mode$~D', $name, $match)) return false;
        $config = $methods[$match[1]] ?? [];
        $category = $config['category'] ?? '';
        if($category === 'list') return true;
        if($category === 'view') return $config['mode'] === 'read';
        return $config['mode'] === (['add' => 'create', 'edit' => 'update', 'excel' => 'import'][$match[1]] ?? null);
    }

    /** 줄여 적은 글이 같아 보이면 자세한 것은 change 줄에 있다 */
    private static function accessLine($before, $after, string $none = 'none'): string
    {
        [$old, $new] = [$before === null ? $none : self::short($before), $after === null ? $none : self::short($after)];
        return $old === $new ? "changed, see the change lines below ({$new})" : "{$old} -> {$new}";
    }

    /** 접근과 관계있는 값: [위치 => 값]. 공개 데이터와 모델은 통째로 본다 */
    private function accessValues($value, array $path): array
    {
        $key = end($path);
        if(($path === ['public'] || $path === ['model']) && $value === null) return [];
        if(count($path) > 1 && $path[0] === 'public' || $path === ['model'] || in_array($key, self::ACCESS_KEYS, true)) return [self::pathName($path) => $value];
        $found = [];
        foreach (is_array($value) && $key !== 'widgets' ? $value : [] as $name => $item) $found += $this->accessValues($item, array_merge($path, [$name]));
        return $found;
    }

    /* --------------------------------------------------------------- */
    /* 고칠 자리                                                         */
    /* --------------------------------------------------------------- */

    private function planFiles(string $flag, string $class, array $wanted, array $settings, array &$plan): array
    {
        $mergedFile = APPPATH."config/extra/{$flag}/resources/{$class}.php";
        $isMergedRoute = is_file($mergedFile) && !(isset($settings['route']) && $settings['route']['file'] !== $mergedFile);
        $merged = [];
        foreach ($settings as $setting) if($setting['file'] === $mergedFile) $merged[$setting['path'][0]] = $setting['value'];
        $newMerged = $merged;

        $files = $edits = [];
        foreach ($wanted as [$path, $old, $new]) {
            $setting = $settings[implode('.', $path[0] === 'route' ? ['route'] : $path)] ?? ($path[0] === 'methods' && isset($merged['methods']) ? $settings['methods'] : null);
            if($setting !== null ? $setting['file'] === $mergedFile : $isMergedRoute) {
                $newMerged = self::setValue($newMerged, $path, $new);
                continue;
            }
            if(in_array($path[0], ['nav', 'model'], true)) throw new RuntimeException("{$path[0]} can be written only in a merged file (resources/{$class}.php)");
            if($setting === null) {
                [$file, $keys] = $this->newSplitPlace($flag, $class, $path);
                $files[$file] = $files[$file] ?? ['before' => is_file($file) ? file_get_contents($file) : null, 'sets' => []];
                $files[$file]['append'][] = [$keys, $new];
            }else{
                $file = $setting['file'];
                if($setting['range'] === null) throw new RuntimeException("{$path[0]} is not written once as a plain array in ".self::relative($file));
                $keys = $this->splitKeys($class, $setting['path']);
                $inner = array_slice($path, count($setting['path']));
                $files[$file] = $files[$file] ?? ['before' => $setting['code'], 'sets' => []];
                // 화면의 키 여럿은 같은 route 의 변화로 모은다
                $name = implode('.', $setting['path']);
                $edits[$file][$name] = [$setting, count($inner) ? self::setValue($edits[$file][$name][1] ?? $setting['value'], $inner, $new) : $new];
                $keys = array_merge($keys, $inner);
            }
            $files[$file]['sets'][] = [$keys, $new];
        }
        if($newMerged !== $merged) {
            $code = file_get_contents($mergedFile);
            $range = $this->converter->findReturnValue($code);
            if($range === null) throw new RuntimeException(self::relative($mergedFile).' does not return one plain array');
            $files[$mergedFile] = ['before' => $code, 'sets' => [[[], $newMerged]]];
            $edits[$mergedFile][''] = [['path' => [], 'value' => $merged, 'range' => $range], $newMerged];
        }

        foreach ($files as $file => $change) {
            $code = (string)$change['before'];
            $found = [];
            foreach ($edits[$file] ?? [] as [$setting, $new]) $found = array_merge($found, $this->converter->findEdits($code, $setting['range'], $setting['value'], $new, $setting['path']));
            foreach ($found as $edit) {
                $this->requireWantedPath($edit['path'], $wanted, $file);
                $this->noteComments($file, $edit, $plan);
            }
            $code = $this->converter->applyEdits($code, $found);
            if(isset($change['append'])) $code = $this->append($code, $change['append'], $class, $file);
            $files[$file] = ['before' => $change['before'], 'after' => $code, 'sets' => $change['sets']];
        }
        ksort($plan['comments'], SORT_NATURAL);
        return $files;
    }

    /** 고치는 자리가 모두 받은 키 안인지. 화면 JSON 이 access·route 를 바꾸는 일이 없게 여기서 한 번 더 막는다 */
    private function requireWantedPath(array $path, array $wanted, string $file): void
    {
        foreach ($wanted as [$allowed]) {
            if(array_slice($path, 0, count($allowed)) === $allowed) return;
            // 통합형에 methods 나 그 메서드가 없으면 그 배열부터 적는다
            if(($path[0] ?? '') === 'methods' && array_slice($allowed, 0, count($path)) === $path) return;
        }
        throw new RuntimeException(self::relative($file).': '.(self::pathName($path) ?: 'the array').' is written in a form that cannot be changed key by key');
    }

    /** 분할형에 없던 설정을 적을 파일과 설정 키 */
    private function newSplitPlace(string $flag, string $class, array $path): array
    {
        $keys = $this->splitKeys($class, $path);
        foreach (glob(APPPATH."config/extra/{$flag}/[!.]*_config.php") ?: [] as $file) {
            if($path[0] !== 'route' && preg_match('/[\'"]'.$keys[0].'[\'"]/', file_get_contents($file))) throw new RuntimeException("{$keys[0]} is already in ".self::relative($file).' but does not belong to this resource');
        }
        return [APPPATH."config/extra/{$flag}/{$flag}_".Resource_converter::KIND_FILES[$path[0] === 'methods' ? $path[2] : $path[0]].'_config.php', $keys];
    }

    /** 통합형 위치 → 분할형 설정 키 */
    private function splitKeys(string $class, array $path): array
    {
        if($path[0] === 'route') return ['route_config', $this->loader->routeKey($class) ?: $class];
        if($path[0] !== 'methods') return [$this->loader->entityConfigName($path[0], $class)];
        return ["{$path[2]}_".builder_config_name($class).'_'.builder_config_name($path[1]).'_config'];
    }

    private function append(string $code, array $statements, string $class, string $file): string
    {
        if($code === '') $code = $this->converter->newSplitFileContent();
        $tokens = token_get_all($code);
        if(in_array(end($tokens)[0], [T_CLOSE_TAG, T_INLINE_HTML], true)) throw new RuntimeException(self::relative($file).' ends with ?> - remove it first');
        if(substr($code, -1) !== "\n") $code .= "\n";
        $code .= "\n// {$class}: resource_apply 로 더함\n";
        foreach ($statements as [$keys, $value]) {
            $code .= '$config'.implode('', array_map(function ($key) { return '['.var_export($key, true).']'; }, $keys)).' = '.$this->converter->literal($value, 0, $keys).";\n";
        }
        return $code;
    }

    /* --------------------------------------------------------------- */
    /* 결과 검사                                                         */
    /* --------------------------------------------------------------- */

    /**
     * 적용한 뒤의 설정 전체를 검사기로 본다. 이 리소스에 error 가 있거나 다른 설정에 새 error 가 생기면 예외.
     * 허용 목록에 없는 함수·규칙 이름은 warning 이어도 error 와 같다. 이름이 그대로여도 인자가 바뀔 수 있어 파일에 있던 것도 거부한다.
     * 화면 하나의 JSON 은 이름과 인자를 바꿀 수 없으므로 새로 생긴 것만 본다
     */
    private function checkResult(array $doc, array $wanted, array $settings, array &$plan, array $original): void
    {
        [$flag, $class] = [$doc['platform'], $doc['class']];
        $mergedFile = APPPATH."config/extra/{$flag}/resources/{$class}.php";
        $run = function (array $config, array $replace) use ($flag, $class, $mergedFile): array {
            $this->config->config = $config;
            $this->loader->loadMergedResources($flag, $replace);
            $checker = new Resource_checker(null, null, $flag);
            $data = $replace[$class] ?? (is_file($mergedFile) ? $this->loader->readMergedFile($mergedFile) : null);
            return array_merge($data === null ? [] : $checker->checkMergedFile($class, $data), $checker->checkPlatform($this->config->config, $flag));
        };

        $config = $original;
        $replace = [];
        foreach ($plan['files'] as $file => $change) {
            foreach ($change['sets'] as [$keys, $value]) {
                if($file === $mergedFile) $replace[$class] = $value;
                else $config = self::setValue($config, $keys, $value);
            }
        }

        $known = array_map([Resource_checker::class, 'format'], $run($original, []));
        $names = ["resources/{$class}.php"];
        $paths = array_merge(array_column($settings, 'path'), array_column($wanted, 0));
        foreach ($replace[$class]['methods'] ?? [] as $method => $kinds) foreach (array_keys((array)$kinds) as $kind) $paths[] = ['methods', (string)$method, $kind];
        foreach ($paths as $path) if(!in_array($path[0], ['route', 'nav', 'model'], true) && $path !== ['methods']) $names[] = $this->splitKeys($class, $path)[0];

        $errors = [];
        foreach ($run($config, $replace) as $issue) {
            $line = Resource_checker::format($issue);
            $isOwn = in_array($issue['config'], $names, true) || ($issue['config'] === 'route_config' && preg_match('/^'.$class.'(?:[.\[]|$)/D', $issue['path']));
            $isNew = !in_array($line, $known, true);
            if($issue['level'] === 'error' ? $isOwn || $isNew : !empty($issue['unlisted']) && ($isNew || $isOwn && isset($doc['resource']))) $errors[] = self::printable($line);
            elseif($issue['level'] !== 'error' && $isNew) $plan['warnings'][] = self::printable($line);
        }
        self::stopOn('the result has errors, nothing was written', $errors);
    }

    /* --------------------------------------------------------------- */
    /* 파일 쓰기                                                         */
    /* --------------------------------------------------------------- */

    /**
     * plan() 의 files 를 쓴다. 모든 파일을 같은 폴더의 임시 파일로 만들어 확인한 뒤 차례로 바꾸고, 하나라도 실패하면 모두 원래대로 돌린다.
     * 설정 파일 말고는 새 파일(before null)만 받는다: 페이지의 이미지(page_apply), 화면 컨트롤러(page_create, resource_create). 이 둘에는 sets 가 없다
     */
    public function write(array $files): void
    {
        self::requireDeveloperCli();
        register_shutdown_function([$this, 'removeTemporary']);
        $ready = $done = [];
        try {
            foreach ($files as $file => $change) {
                $this->requireSafePlace($file, $change['before']);
                $ready[$file] = $this->writeTemporary($file, $change['after']);
                $this->requireExpected($file, $ready[$file], $change);
            }
            // 되돌릴 때 디스크가 차 있어도 되게 원래 파일의 복사본을 먼저 만든다
            $backup = [];
            foreach ($files as $file => $change) $backup[$file] = $change['before'] === null ? null : $this->writeTemporary($file, $change['before']);

            foreach ($files as $file => $change) {
                clearstatcache();
                if((is_file($file) ? file_get_contents($file) : null) !== $change['before']) throw new RuntimeException(self::relative($file).' was changed by someone else meanwhile');
                $isReplaced = $change['before'] === null ? $this->addFile($ready[$file], $file) : $this->replaceFile($ready[$file], $file);
                // 그 사이 다른 사람이 만든 새 파일을 되돌리며 지우지 않는다
                if($isReplaced || $change['before'] !== null) $done[] = $file;
                if(!$isReplaced || file_get_contents($file) !== $change['after']) throw new RuntimeException('cannot replace '.self::relative($file));
            }
        } catch (Throwable $e) {
            $failed = [];
            foreach (array_reverse($done) as $file) {
                clearstatcache();
                $now = is_file($file) ? file_get_contents($file) : null;
                if($now === $files[$file]['before']) continue;
                // 내가 쓴 뒤에 다른 사람이 고친 것을 옛 내용으로 덮거나 지우지 않는다
                if($now !== $files[$file]['after']) {
                    if($backup[$file] !== null) $this->temporary = array_diff($this->temporary, [$backup[$file]]);
                    $failed[] = self::relative($file).' (changed by someone else after this command wrote it'.($backup[$file] === null ? ')' : ', original: '.self::relative($backup[$file]).')');
                    continue;
                }
                $isBack = $backup[$file] === null ? (!is_file($file) || @unlink($file)) : @rename($backup[$file], $file);
                if($isBack) continue;
                // 복사본이 남은 하나뿐인 원래 내용이므로 지우지 않는다
                $this->temporary = array_diff($this->temporary, [$backup[$file]]);
                $failed[] = self::relative($file).($backup[$file] === null ? ' (delete it)' : ' (original: '.self::relative($backup[$file]).')');
            }
            $message = $e->getMessage()."\n  ".(count($failed) ? 'could NOT restore: '.implode(', ', $failed) : 'no file was changed');
            throw new RuntimeException($message, 0, $e);
        } finally {
            $this->removeTemporary();
        }
    }

    /** 화면을 가진 플랫폼(admin, web …)인지. api·module 의 컨트롤러는 만들지 않는다 */
    public static function isScreenPlatform(string $flag): bool
    {
        return preg_match('/^[a-z]+$/D', $flag) && $flag !== 'builder' && is_file(APPPATH."config/extra/{$flag}/{$flag}_route_config.php") && is_file(APPPATH."controllers/{$flag}/Common.php");
    }

    /** 쓸 수 있는 자리의 종류: config | controller | image, 나머지는 '' */
    private static function findPlace(string $file): string
    {
        if(strpos($file, '..') !== false) return '';
        if(strpos($file, APPPATH.'config/extra/') === 0) return 'config';
        if(preg_match('~^'.preg_quote(APPPATH, '~').'controllers/([a-z]+)/[A-Z][A-Za-z0-9_]*\.php$~D', $file, $m) && self::isScreenPlatform($m[1])) return 'controller';
        return preg_match('~^'.preg_quote(FCPATH.Page_image::PAGE_DIR, '~').'[0-9a-f-]+\.(?:'.implode('|', array_keys(Page_image::TYPES)).')$~D', $file) ? 'image' : '';
    }

    /** 심볼릭 링크를 지나거나 정한 폴더 밖인 자리, 쓸 수 없는 파일, 그 사이 바뀐 파일은 거절한다 */
    private function requireSafePlace(string $file, ?string $before): void
    {
        $name = self::relative($file);
        $place = self::findPlace($file);
        if($place === '') throw new RuntimeException("{$name} is not a config file");
        if($place !== 'config' && $before !== null) throw new RuntimeException("{$name} already exists");
        if(!is_dir(dirname($file))) throw new RuntimeException('no such folder: '.self::relative(dirname($file)));
        $base = $place === 'image' ? FCPATH : APPPATH;
        if(realpath(dirname($file)) !== realpath($base).'/'.dirname(substr($file, strlen($base))) || is_link($file)) throw new RuntimeException("{$name} is behind a symbolic link");
        if((is_file($file) ? file_get_contents($file) : null) !== $before) throw new RuntimeException("{$name} was changed by someone else meanwhile");
        if(!is_writable(dirname($file)) || ($before !== null && !is_writable($file))) throw new RuntimeException("{$name} is not writable");
    }

    /** 대상과 같은 폴더의 임시 파일(이름이 점으로 시작해 설정으로 읽히지 않는다). 권한과 소유자는 대상과 같다 */
    private function writeTemporary(string $file, string $content): string
    {
        $path = dirname($file).'/.resource_apply.'.bin2hex(random_bytes(6)).'.'.pathinfo($file, PATHINFO_EXTENSION);
        $handle = @fopen($path, 'x');
        if($handle === false) throw new RuntimeException('cannot write in '.self::relative(dirname($file)));
        $this->temporary[] = $path;
        $isWritten = fwrite($handle, $content) === strlen($content);
        $isWritten = fclose($handle) && $isWritten;

        clearstatcache();
        $like = stat(is_file($file) ? $file : dirname($file));
        $own = stat($path);
        if($own['uid'] !== $like['uid']) @chown($path, $like['uid']);
        if($own['gid'] !== $like['gid']) @chgrp($path, $like['gid']);
        $mode = is_file($file) ? $like['mode'] & 07777 : 0644;
        $isWritten = chmod($path, $mode) && $isWritten;
        clearstatcache();
        $own = stat($path);
        if(!$isWritten || file_get_contents($path) !== $content) throw new RuntimeException('cannot write in '.self::relative(dirname($file)));
        if(is_file($file) && [$own['uid'], $own['gid'], $own['mode'] & 07777] !== [$like['uid'], $like['gid'], $mode]) throw new RuntimeException('cannot keep the owner and permissions of '.self::relative($file));
        return $path;
    }

    /** 임시 파일의 문법을 보고, 다시 읽은 값이 "지금 값에 바꿀 값만 넣은 것"과 같은지 본다. 이미지는 올릴 때의 정리를 이미 지난 것이어야 한다 */
    private function requireExpected(string $file, string $temporary, array $change): void
    {
        $place = self::findPlace($file);
        if($place === 'image') {
            if((Page_image::read($change['after'], pathinfo($file, PATHINFO_EXTENSION))['bytes'] ?? null) !== $change['after']) throw new RuntimeException(self::relative($file).' is not a clean image');
            return;
        }
        $output = [];
        $code = 1;
        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($temporary).' 2>&1', $output, $code);
        if($code !== 0) throw new RuntimeException('syntax check failed for '.self::relative($file).': '.self::printable(implode(' ', $output)));
        if($place === 'controller') return;

        $expected = $change['before'] === null ? [] : self::readConfig($file);
        foreach ($change['sets'] as [$keys, $value]) $expected = count($keys) ? self::setValue($expected, $keys, $value) : $value;
        if(self::comparable(self::readConfig($temporary)) !== self::comparable($expected)) throw new RuntimeException(self::relative($file).' does not read back as expected');
    }

    /** 통합형은 돌려준 배열, 분할형은 $config */
    private static function readConfig(string $file): array
    {
        $read = static function () { $config = []; $data = include func_get_arg(0); return is_array($data) ? $data : $config; };
        return $read($file);
    }

    /** 닫힘 함수 같은 객체는 읽을 때마다 다른 것이므로 종류만 견준다 */
    private static function comparable(array $value): array
    {
        array_walk_recursive($value, function (&$item) { if(is_object($item)) $item = [get_class($item)]; });
        return $value;
    }

    protected function replaceFile(string $temporary, string $file): bool
    {
        return @rename($temporary, $file);
    }

    /** 새 파일을 놓는다. rename 은 그 사이 생긴 파일을 덮으므로 link 를 먼저 쓴다(있으면 실패한다). link 를 쓸 수 없는 디스크에서만 rename */
    protected function addFile(string $temporary, string $file): bool
    {
        if(@link($temporary, $file)) return true;
        clearstatcache();
        return !file_exists($file) && !is_link($file) && $this->replaceFile($temporary, $file);
    }

    public function removeTemporary(): void
    {
        foreach ($this->temporary as $path) if(is_file($path)) @unlink($path);
        $this->temporary = [];
    }

    /* --------------------------------------------------------------- */
    /* 견주기·출력                                                       */
    /* --------------------------------------------------------------- */

    /** 두 값의 다른 곳을 한 줄씩: "route.methods.index.seo.title: "소개" -> "회사 소개"" */
    private static function differences($old, $new, array $path = []): array
    {
        if($old === $new) return [];
        $name = self::pathName($path);
        if(!is_array($old) || !is_array($new) || !count($old) || !count($new)) return ["{$name}: ".self::short($old).' -> '.self::short($new)];

        $isList = self::isList($old) && self::isList($new);
        $lines = [];
        if($isList && count($old) !== count($new)) $lines[] = "{$name}: ".count($old).' items -> '.count($new).' items';
        foreach ($old as $key => $value) {
            if(!array_key_exists($key, $new)) $lines[] = self::pathName(array_merge($path, [$key])).': removed '.self::short($value);
            else $lines = array_merge($lines, self::differences($value, $new[$key], array_merge($path, [$key])));
        }
        foreach (array_diff_key($new, $old) as $key => $value) $lines[] = self::pathName(array_merge($path, [$key])).': added '.self::short($value);
        return count($lines) ? $lines : ["{$name}: order changed"];
    }

    private static function isList(array $value): bool
    {
        return array_keys($value) === array_keys(array_keys($value));
    }

    private static function pathName(array $path): string
    {
        $name = '';
        foreach ($path as $key) $name .= is_int($key) ? "[{$key}]" : ($name === '' ? '' : '.').$key;
        return self::printable($name);
    }

    /** 값을 한 줄로, 100자까지 */
    public static function short($value): string
    {
        $text = self::printable((string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
        return mb_strlen($text) > 100 ? mb_substr($text, 0, 100).'...' : $text;
    }

    /** JSON 에서 온 글자가 터미널을 조작하거나 줄을 꾸며 내지 못하게 제어 문자·방향 문자를 바꾼다 */
    public static function printable(string $text): string
    {
        return preg_replace('/[\p{C}\x{2028}\x{2029}]/u', '?', $text) ?? preg_replace('/[^\x20-\x7E]/', '?', $text);
    }

    private static function issueLines(array $issues): array
    {
        return array_map(function ($issue) { return self::printable("{$issue['path']}: {$issue['message']}"); }, array_values($issues));
    }

    /** @param string[] $lines 파일과 JSON 의 차이 */
    private static function stopOnChangedFile(array $lines): void
    {
        throw new RuntimeException("the file has changed since this JSON was exported (base_hash does not match). Export it again and redo the change.\n  difference between the file and the JSON:\n  ".implode("\n  ", array_slice($lines, 0, 50)));
    }

    /** 새로 적는 자리에 있어 사라지는 주석 */
    private function noteComments(string $file, array $edit, array &$plan): void
    {
        foreach ($edit['comments'] as $comment) $plan['comments'][$file.$comment['line']] = self::relative($file).":{$comment['line']}: ".self::printable(preg_replace('/\s+/', ' ', $comment['text']));
    }

    /** @param string[] $problems */
    private static function stopOn(string $title, array $problems): void
    {
        if(count($problems)) throw new RuntimeException($title."\n  ".implode("\n  ", $problems));
    }

    private static function setValue(array $values, array $keys, $value): array
    {
        $target = &$values;
        foreach ($keys as $key) {
            if(!is_array($target[$key] ?? null)) $target[$key] = [];
            $target = &$target[$key];
        }
        $target = $value;
        return $values;
    }

    private static function relative(string $file): string
    {
        return str_replace([APPPATH, FCPATH], ['application/', ''], $file);
    }
}

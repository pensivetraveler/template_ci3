<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

class Cli extends Common
{
    public function __construct()
    {
        $this->accessWays = ['cli'];

        parent::__construct();
    }

    public function clear_expired_geoip_cache()
    {
        $this->load->model('Model_Geoip_Cache');

        $this->Model_Geoip_Cache->delete_expired();

        echo "Expired GeoIP cache deleted." . PHP_EOL;
    }

    /**
     * 결제하지 않고 시간이 지난 주문을 만료시키고 재고를 되돌린다. cron 으로 5분마다 부른다 (docs/builder/components.md 7-21).
     * 동시에 두 번 돌아도 된다. 주문 받기(.env WEB_ORDER)를 끈 뒤에도 남은 주문은 처리한다. 하나라도 실패하면 종료 코드 1
     */
    public function order_expire()
    {
        // 개발 환경에서도 한 주문의 DB 오류로 멈추지 않고 나머지를 계속한다
        $this->db->db_debug = false;
        $this->load->library('shop_order', null, 'shopOrder');
        if(!Shop_order::hasTables()) { echo 'no order tables - nothing to do'.PHP_EOL; return; }
        $result = $this->shopOrder->expireOverdue();
        echo "expired: {$result['expired']}, failed: {$result['failed']}".PHP_EOL;
        if($result['failed']) exit(1);
    }

    /* --------------------------------------------------------------- */
    /* 빌더 리소스 확인                                                  */
    /*   php index.php module/cli resource_dump admin administrators     */
    /*   php index.php module/cli resource_check admin                   */
    /* --------------------------------------------------------------- */

    /**
     * 플랫폼(flag)의 빌더 설정을 화면 요청과 같은 순서로 읽는다 (BuilderCommonTrait::loadConfigs 와 같음, 통합형은 충돌 검사 없이)
     */
    protected function loadBuilderPlatform(string $flag, bool $loadMerged = true): void
    {
        foreach (['builder_base_config', 'builder_form_config', 'builder_nav_config', 'builder_route_config', 'builder_method_config', 'builder_list_config', 'builder_filter_config', 'builder_view_config'] as $config) {
            $this->config->load('extra/builder/'.$config, false);
        }
        require_once APPPATH . 'config/extra/builder/builder_base_constants.php';
        $this->load->helper(['inflector', 'builder/builder_base', 'builder/builder_route']);
        foreach (glob(APPPATH . "config/extra/{$flag}/[!.]*_config.php") as $file) {
            $this->config->load("extra/{$flag}/" . basename($file, '.php'));
        }
        $this->load->library('resource_loader', null, 'resourceLoader');
        if($loadMerged) {
            $this->resourceLoader->loadMergedResources($flag);
            $this->resourceLoader->normalizeConfigs();
        }
    }

    /**
     * 리소스 하나가 어디에 정의돼 있고, 각 설정을 어떤 키로 읽는지 출력한다.
     */
    public function resource_dump($flag = 'admin', $class = '')
    {
        if($class === '') { echo "usage: php index.php module/cli resource_dump {flag} {class}".PHP_EOL; return; }

        $this->loadBuilderPlatform($flag);
        $loader = $this->resourceLoader;

        $source = $loader->resourceSource($class);
        echo "resource : {$class} ({$flag})".PHP_EOL;
        echo "source   : ".($source ?: 'not found').($source === 'merged' ? ' - '.$loader->mergedResources[$class] : '').PHP_EOL;

        $route = $loader->routeEntry($class);
        $methods = array_keys($route['methods'] ?? []);
        echo "route    : ".($route ? 'route_config['.$loader->routeKey($class).'], methods: '.implode(', ', $methods) : '-').PHP_EOL;

        foreach (array_unique(array_merge(['index'], $methods)) as $method) {
            echo PHP_EOL."[{$method}]".PHP_EOL;
            foreach (Resource_loader::ENTITY_KINDS as $kind) {
                $config = $loader->entityConfig($loader->entityConfigNames($kind, $class, $method), null);
                $name = $loader->lastConfigName ?: '-';
                $count = is_array($config) ? count($config).' items' : '';
                echo sprintf("  %-7s %s %s", $kind, $name, $count).PHP_EOL;
            }
        }

        echo PHP_EOL."api      : ".implode(', ', array_map(function ($kind) use ($loader, $class) {
            $name = $loader->entityConfigName($kind, $class);
            return $name.($this->config->item($name) !== null ? '' : ' (none)');
        }, ['form', 'list', 'view', 'tabs'])).PHP_EOL;

        $nav = $this->findNavItem($this->config->item("{$flag}_nav_menu") ?: [], $class);
        echo "nav      : ".($nav ? json_encode(array_intersect_key($nav, array_flip(['class', 'method', 'title', 'icon'])), JSON_UNESCAPED_UNICODE) : '-').PHP_EOL;
    }

    /**
     * 플랫폼 전체 리소스 설정을 검사한다. error 가 있으면 종료 코드 1 (warning 만 있으면 0).
     *  - 통합형 파일: 최상위 키, 분할형과 같은 엔티티 중복, model·nav
     *  - schema (Resource_checker): route·method·nav·form·list·filter·view·tabs·excel 설정의 키·타입·enum·구조 값·참조
     *  - route: admin 컨트롤러 파일이 없는 클래스 (warning)
     *  - 필드: 엔티티 설정의 field 가 API 컨트롤러 모델 테이블에 없음 (warning, DB 가 있을 때만)
     *  - 공개 데이터(public): 칸이 모델·표에 없음 (error, DB 가 있을 때만)
     * 검사는 로더가 값을 고치기(normalizeConfigs) 전의 설정을 본다 — 예전 mode add·edit 를 경고하려고.
     * 둘째 인자가 json 이면 표준 출력에 JSON 만 낸다. 종료 코드의 뜻은 같고, 검사하지 못하면 표준 출력이 빈다.
     */
    public function resource_check($flag = 'admin', $output = '')
    {
        if($output === 'json') ob_start(function (string $text) { fwrite(STDERR, $text); return ''; });
        elseif($output !== '') $this->cliFail('usage: php index.php module/cli resource_check {flag} [json]');
        $this->requirePlatform($flag);
        $this->loadBuilderPlatform($flag, false);
        $loader = $this->resourceLoader;
        require_once APPPATH.'libraries/Resource_checker.php';
        $checker = new Resource_checker(null, null, $flag);
        $issues = [];
        $problem = function (string $level, string $config, string $message) use (&$issues) {
            $issues[] = ['level' => $level, 'config' => $config, 'path' => '', 'message' => $message];
        };
        $broken = []; // 이미 알린 파일. 다시 읽으면 거기서 멈춰 나머지를 검사하지 못한다 (빌더-273)

        foreach (glob(APPPATH."config/extra/{$flag}/resources/[!.]*.php") ?: [] as $file) {
            $class = basename($file, '.php');
            try {
                $data = $loader->readMergedFile($file);
            } catch (Throwable $e) {
                $problem('error', "resources/{$class}.php", $e->getMessage());
                $broken[$class] = [];
                continue;
            }
            $conflicts = $loader->findSplitConflicts($class, $data);
            if(count($conflicts)) {
                $problem('error', "resources/{$class}.php", 'also defined in split config - '.implode(', ', $conflicts));
                $broken[$class] = [];
            }
            $issues = array_merge($issues, $checker->checkMergedFile($class, $data));
        }

        $loader->loadMergedResources($flag, $broken);

        $issues = array_merge($issues, $checker->checkPlatform($this->config->config, $flag));

        // route 키는 소문자로 적기도 하므로(myinfo ↔ MyInfo.php) 컨트롤러 파일명은 대소문자 없이 비교
        $controllers = array_map(function ($file) {
            return strtolower(basename($file, '.php'));
        }, glob(APPPATH."controllers/{$flag}/[!.]*.php") ?: []);
        foreach (array_keys($this->config->item('route_config') ?: []) as $class) {
            // 계획된 엔티티(설정 먼저, 컨트롤러 나중 — projects 등)를 적어 둘 수 있으므로 경고 (사용자 결정, 빌더-131)
            if(!in_array(strtolower($class), $controllers, true)) $problem('warning', 'route_config', "{$class}: controllers/{$flag}/".ucfirst($class).".php not found (the page returns 404 until it exists)");
        }

        $issues = array_merge($issues, $this->modelFieldIssues($loader), $this->publicFieldIssues(), $this->widgetWhereIssues($this->config->item('route_config') ?: []));

        $errors = array_filter($issues, function ($issue) { return $issue['level'] === 'error'; });
        if($output === 'json') {
            $json = $this->issuesToJson($flag, array_merge($errors, array_diff_key($issues, $errors)), count($errors));
            ob_end_flush();
            echo $json.PHP_EOL;
            if(count($errors)) exit(1);
            return;
        }
        foreach (['error', 'warning'] as $level) {
            foreach ($issues as $issue) if($issue['level'] === $level) echo Resource_checker::format($issue).PHP_EOL;
        }
        echo (count($errors) ? 'FAIL' : 'OK').': '.count($errors).' errors, '.(count($issues) - count($errors)).' warnings'.PHP_EOL;
        if(count($errors)) exit(1);
    }

    /** 메시지에는 설정과 DB 오류의 글이 들어간다. 파일로 남기고 다른 곳에 주는 JSON 이므로 .env 의 값과 이 컴퓨터의 경로를 뺀다 */
    protected function issuesToJson(string $flag, array $issues, int $errors): string
    {
        $hidden = [APPPATH => 'application/', FCPATH => ''];
        foreach (getenv() as $name => $value) {
            // 짧은 값(true, USR010)은 비밀번호·키만 뺀다. 메시지의 다른 글까지 지워진다
            if(strlen($value) < (preg_match('/PASS|SECRET|TOKEN|KEY/i', $name) ? 4 : 8)) continue;
            $hidden += [$value => '***', substr(var_export($value, true), 1, -1) => '***'];
        }
        foreach ($issues as $index => $issue) {
            // config 와 path 는 받는 쪽이 자리를 찾는 이름이다. DB 이름 같은 값과 겹쳐도 지우지 않는다
            foreach (['config', 'path'] as $key) $issues[$index][$key] = (string)$issue[$key];
            $issues[$index]['message'] = strtr((string)$issue['message'], $hidden);
        }
        $doc = ['format' => 1, 'platform' => $flag, 'errors' => $errors, 'warnings' => count($issues) - $errors, 'issues' => $issues];
        return json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /**
     * 엔티티 설정(form·list·view·filter)의 field 가 그 엔티티 모델 테이블(과 외래 키 테이블)에 있는지. 없으면 warning.
     * 모델은 통합형 model 키, 없으면 API 컨트롤러(controllers/api/{클래스}.php)의 validateModel('Model_…') 들.
     * 조인·별칭·화면 전용 칸이 있으므로 error 로 보지 않는다. DB 에 연결할 수 없으면 건너뛴다.
     * @param array $new 아직 파일이 없는 통합형 [클래스 => 배열] (resource_create)
     */
    protected function modelFieldIssues(Resource_loader $loader, array $new = []): array
    {
        $issues = [];
        try {
            $this->load->database();
            $this->db->db_debug = false;
        } catch (Throwable $e) {
            return [['level' => 'warning', 'config' => '', 'path' => '', 'message' => 'model field check skipped: no database']];
        }

        $columnsOf = function (string $model) {
            $this->load->model($model);
            $object = $this->{$model};
            $columns = [];
            foreach (array_merge([$object->table ?? ''], array_column($object->foreignKeyList ?? [], 'table')) as $table) {
                if($table === '' || !$this->db->table_exists($table)) continue;
                $columns = array_merge($columns, $this->db->list_fields($table));
            }
            return $columns;
        };

        foreach (array_keys($this->config->item('route_config') ?: []) as $class) {
            $models = [];
            if(isset($loader->mergedResources[$class])) {
                $data = $new[$class] ?? include $loader->mergedResources[$class];
                if(!empty($data['model'])) $models[] = $data['model'];
            }
            foreach (glob(APPPATH.'controllers/api/[!.]*.php') ?: [] as $file) {
                if(strtolower(basename($file, '.php')) !== strtolower($class)) continue;
                preg_match_all("/validateModel\(\s*'(Model_[A-Za-z0-9_]+)'/", file_get_contents($file), $m);
                $models = array_merge($models, $m[1]);
            }
            if(!$models) continue;

            try {
                $columns = [];
                foreach (array_unique($models) as $model) $columns = array_merge($columns, $columnsOf($model));
            } catch (Throwable $e) {
                $issues[] = ['level' => 'warning', 'config' => $class, 'path' => '', 'message' => 'model field check skipped: '.$e->getMessage()];
                continue;
            }
            if(!$columns) continue;
            $columns = array_flip($columns);

            $prefix = builder_config_name($class);
            foreach ($this->config->config as $name => $items) {
                if(!is_array($items) || !preg_match("/^(form|list|view|filter)_{$prefix}(_[a-z0-9_]+)?_config$/", $name)) continue;
                if(isset($items['filters'])) $items = $items['filters'];
                foreach ($items as $idx => $item) {
                    if(!is_array($item) || !is_string($item['field'] ?? null) || $item['field'] === '') continue;
                    if(in_array($item['type'] ?? '', ['common'], true)) continue;
                    // 묶어 보내는 그룹(group[칸])은 다른 표의 줄이거나 컨트롤러가 다루는 값이다
                    if(!empty($item['group_attributes']['envelope_name'])) continue;
                    if(in_array($item['filter_attributes']['type'] ?? '', ['like', 'date'], true)) continue;
                    // 확인 칸(password_confirm 등 matches[…])은 저장하지 않는 칸이다
                    if(preg_match('/(^|\|)(password_)?matches\[/', (string)($item['rules'] ?? ''))) continue;
                    $field = preg_replace('/^.*\./', '', $item['field']);
                    if(!isset($columns[$field])) {
                        $issues[] = ['level' => 'warning', 'config' => $name, 'path' => "[{$idx}].field", 'message' => "'{$item['field']}' is not a column of ".implode(', ', array_unique($models))];
                    }
                }
            }
        }
        return $issues;
    }

    /**
     * 차트·통계 카드의 조건(settings.where)의 칸이 그 리소스 API 의 주 모델과 표에 있는지. 없으면 숫자 대신 오류가 나오므로 error
     * @param array $routes [클래스 => route 설정] 가운데 볼 것
     */
    protected function widgetWhereIssues(array $routes): array
    {
        $issues = [];
        foreach ($routes as $class => $route) foreach ($route['methods'] ?? [] as $method => $config) foreach (is_array($config['widgets'] ?? null) ? $config['widgets'] : [] as $index => $widget) {
            $settings = $widget['settings'] ?? [];
            // 모양이 틀린 것은 Resource_checker 가 알렸다
            if(!in_array($widget['component'] ?? '', ['block.chart', 'block.stat'], true) || empty($settings['where']) || count(Public_reader::getWhereErrors($settings['where']))) continue;
            $path = "{$class}.methods.{$method}.widgets[{$index}].settings.where";
            $resource = ($settings['resource'] ?? '') ?: (string)$class;
            $model = $this->findApiModel(($settings['api'] ?? '') ?: $resource);
            try {
                if($model === '') throw new RuntimeException("no API controller with a main model for '{$resource}'");
                $this->load->database();
                $this->db->db_debug = false;
                $this->load->model($model);
                $types = $this->db->field_data($this->{$model}->table) ?: [];
                $columns = array_intersect($this->{$model}->getRequestColumnList(), array_column($types, 'name'));
                if(!$columns) throw new RuntimeException('no table or no database');
            } catch (Throwable $e) {
                $issues[] = ['level' => 'warning', 'config' => 'route_config', 'path' => $path, 'message' => 'column check skipped: '.$e->getMessage()];
                continue;
            }
            foreach (array_keys($settings['where']) as $field) {
                if(!in_array((string)$field, $columns, true)) $issues[] = ['level' => 'error', 'config' => 'route_config', 'path' => "{$path}.{$field}", 'message' => "'{$field}' is not a column of {$model}"];
            }
            foreach (get_widget_where_type_errors($settings['where'], $types) as $name => $message) $issues[] = ['level' => 'error', 'config' => 'route_config', 'path' => "{$class}.methods.{$method}.widgets[{$index}].settings.{$name}", 'message' => $message];
        }
        return $issues;
    }

    /** 받은 화면의 조건(widgetWhereIssues)에 잘못이 있으면 쓰기 전에 멈춘다. 확인하지 못한 것은 plan 의 warnings 에 더한다 */
    private function stopOnWidgetWhere(array $routes, array &$plan): void
    {
        $errors = [];
        foreach ($this->widgetWhereIssues($routes) as $issue) {
            $line = Resource_applier::printable(Resource_checker::format($issue));
            if($issue['level'] === 'error') $errors[] = $line;
            else $plan['warnings'][] = $line;
        }
        if(count($errors)) throw new RuntimeException("a condition of a widget is wrong, nothing was written\n  ".implode("\n  ", $errors));
    }

    /** API 컨트롤러의 주 모델(이름 Model 로 읽는 것). 못 찾으면 '' */
    private function findApiModel(string $class): string
    {
        foreach (glob(APPPATH.'controllers/api/[!.]*.php') ?: [] as $file) {
            if(strtolower(basename($file, '.php')) === strtolower($class) && preg_match("/(?:validateModel|load->model)\(\s*['\"](Model_[A-Za-z0-9_]+)['\"]\s*,\s*['\"]Model['\"]/", file_get_contents($file), $m)) return $m[1];
        }
        return '';
    }

    /** 공개 데이터 설정의 칸이 모델과 표에 있는지. 없으면 화면이 그 리소스를 닫거나 조회가 실패하므로 error */
    protected function publicFieldIssues(): array
    {
        $issues = [];
        $this->load->library('public_reader', null, 'publicReader');
        foreach ($this->config->config as $name => $section) {
            // 섹션 자체의 잘못은 Resource_checker 가 알렸다
            if(!preg_match('/^public_[a-z0-9_]+_config$/', (string)$name) || count(Public_reader::getSectionErrors($section))) continue;
            try {
                $errors = $this->publicReader->getModelErrors($section);
                // 쓰지 않는 기능의 표가 없는 것은 잘못이 아니다. 그 화면만 404 다
                if(isset($errors['table'])) throw new RuntimeException($errors['table']);
                $columns = $this->db->list_fields($this->{$section['model']}->table);
                if(!$columns) throw new RuntimeException('no table or no database');
                foreach (array_merge($section['fields'], array_keys($section['where'] ?? [])) as $field) {
                    if(!count($errors) && !in_array($field, $columns, true)) $errors[$field] = "'{$field}' is not in the table of {$section['model']}";
                }
                if(!count($errors)) $errors = get_widget_where_type_errors($section['where'] ?? [], $this->db->field_data($this->{$section['model']}->table) ?: []);
                if(isset($section['has'])) {
                    $child = $this->config->item('public_'.builder_config_name($section['has']['resource']).'_config');
                    if(!is_array($child) || count(Public_reader::getSectionErrors($child))) $errors['has.resource'] = "'{$section['has']['resource']}' is not public";
                    else {
                        $this->load->model($child['model']);
                        if(!in_array($section['has']['key'], $this->{$child['model']}->getRequestColumnList(), true)) $errors['has.key'] = "'{$section['has']['key']}' is not a column of {$child['model']}";
                    }
                }
                // 마이그레이션을 실행하지 않은 DB 에서는 화면이 500 이 된다
                $access = $section['access'] ?? null;
                if($access !== null && !count($errors)) {
                    $owner = $access['model'] ?? $section['model'];
                    if(!in_array($access['column'], $this->db->list_fields($this->{$owner}->table) ?: [], true)) $errors['access.column'] = "'{$access['column']}' is not in the table of {$owner} - run docs/migrations";
                }
            } catch (Throwable $e) {
                $issues[] = ['level' => 'warning', 'config' => $name, 'path' => '', 'message' => 'column check skipped: '.$e->getMessage()];
                continue;
            }
            foreach ($errors as $path => $message) $issues[] = ['level' => 'error', 'config' => $name, 'path' => $path, 'message' => $message];
        }
        return $issues;
    }

    /* --------------------------------------------------------------- */
    /* JSON 으로 내보내기                                                */
    /*   php index.php module/cli resource_export web home               */
    /*   php index.php module/cli resource_export web home index         */
    /*   php index.php module/cli resource_export web _site              */
    /*   php index.php module/cli resource_export admin _list            */
    /*   php index.php module/cli resource_export admin _menu            */
    /* --------------------------------------------------------------- */

    /**
     * 리소스 설정 전체, 메서드를 주면 그 화면의 {seo, sections, widgets}, class 가 _site 면 토큰과 위 메뉴·바닥글, _list 면 플랫폼의 리소스·화면·설정 이름, _menu 면 메뉴를 JSON 으로 표준 출력에 낸다 (docs/builder/resources.md 10장).
     * 그 밖의 글(값이 적힌 파일, 오류, PHP 경고)은 표준 오류로 낸다. 내보내지 못하면 표준 출력은 비고 종료 코드 1.
     */
    public function resource_export($flag = '', $class = '', $method = '')
    {
        ob_start(function (string $text) { fwrite(STDERR, $text); return ''; });
        if($class === '') $this->cliFail('usage: php index.php module/cli resource_export {flag} {class} [method]');
        // 밑줄로 시작하는 이름은 리소스와 겹치지 않는다
        if(in_array($class, ['_list', '_menu'], true) && $method === '') $this->requirePlatform($flag);
        else $this->requireResourceName($flag, $class);

        $this->loadBuilderPlatform($flag, $class === '_list');
        $this->load->library('resource_converter', null, 'resourceConverter');
        require_once APPPATH.'libraries/Resource_exporter.php';
        require_once APPPATH.'libraries/Resource_catalog.php';
        $exporter = new Resource_exporter($this->resourceLoader, $this->resourceConverter, $this->config->config);
        $catalog = new Resource_catalog($this->resourceLoader, $this->config);
        try {
            if($class === '_list') $doc = $catalog->exportList($flag);
            elseif($class === '_menu') $doc = $exporter->exportMenu($flag);
            elseif($class === Site_draft::NAME && $method === '') $doc = $exporter->exportSite($flag);
            else $doc = $method === '' ? $exporter->exportResource($flag, $class) : $exporter->exportScreen($flag, $class, $method);
            $json = $exporter->toJson($doc);
        } catch (RuntimeException | JsonException $e) {
            $this->cliFail($e->getMessage());
        }
        foreach (array_merge($exporter->notes, $catalog->describeLinks($doc['class'] ?? '', $exporter->methods)) as $note) echo $note.PHP_EOL;
        ob_end_flush();
        echo $json.PHP_EOL;
    }

    /** 다른 언어 구현이 읽는 정의·이름 목록을 JSON 하나로 표준 출력에 낸다. 그 밖의 글은 표준 오류로 (docs/builder/v7-docs-and-languages.md 3-2) */
    public function contract_export()
    {
        ob_start(function (string $text) { fwrite(STDERR, $text); return ''; });
        require_once APPPATH.'libraries/Builder_contract.php';
        try {
            $json = Builder_contract::toJson(Builder_contract::export());
        } catch (RuntimeException | JsonException $e) {
            $this->cliFail($e->getMessage());
        }
        ob_end_flush();
        echo $json.PHP_EOL;
    }

    protected function requireResourceName(string $flag, string $class): void
    {
        $this->requirePlatform($flag);
        require_once APPPATH.'libraries/Site_draft.php';
        if([$flag, $class] === [Site_draft::PLACE['platform'], Site_draft::NAME]) return;
        if(!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $class)) $this->cliFail("invalid class name: {$class}");
    }

    protected function requirePlatform(string $flag): void
    {
        if(!preg_match('/^[a-z]+$/D', $flag) || !is_dir(APPPATH."controllers/{$flag}") || !is_dir(APPPATH."config/extra/{$flag}")) $this->cliFail("no such platform: {$flag}");
    }

    /* --------------------------------------------------------------- */
    /* JSON 을 설정 파일에 적용                                           */
    /*   php index.php module/cli resource_apply web home < home.json    */
    /*   php index.php module/cli resource_apply web home apply < home.json */
    /*   php index.php module/cli resource_apply web _site < web-site.json */
    /* --------------------------------------------------------------- */

    /**
     * resource_export 의 JSON(리소스 전체, 화면 하나, 사이트 공통 모양 _site)을 표준 입력으로 받아 바뀐 값만 설정 파일에 쓴다 (docs/builder/resources.md 11장).
     * 마지막 인자가 apply 가 아니면 바꿀 내용만 출력한다. 못 하면 종료 코드 1 이고 파일은 그대로다.
     */
    public function resource_apply($flag = '', $class = '', $mode = 'dry')
    {
        $usage = 'usage: php index.php module/cli resource_apply {flag} {class} [apply] < file.json';
        if($class === '' || !in_array($mode, ['dry', 'apply'], true)) $this->cliFail($usage);
        if(ENVIRONMENT === 'production') $this->cliFail('config files cannot be changed in production - apply it in development and deploy');
        $this->requireResourceName($flag, $class);
        if(stream_isatty(STDIN)) $this->cliFail("no JSON on the standard input\n  {$usage}");

        $json = stream_get_contents(STDIN);
        if($mode === 'apply') $this->lockConfigFiles();
        $this->loadBuilderPlatform($flag, false);
        $this->load->helper('builder/builder_api');
        $this->load->library('resource_converter', null, 'resourceConverter');
        require_once APPPATH.'libraries/Resource_applier.php';
        $applier = new Resource_applier($this->resourceLoader, $this->resourceConverter, $this->config);
        try {
            $doc = Resource_applier::readDoc($json);
            // 받은 파일이 다른 리소스를 바꾸지 않게 명령에 적은 이름과 견준다
            $name = $doc['class'] ?? Site_draft::NAME;
            if([$doc['platform'], $name] !== [$flag, $class]) throw new RuntimeException("the JSON is for {$doc['platform']} {$name}, not {$flag} {$class}");
            $plan = $applier->plan($doc);
            if($class !== Site_draft::NAME) $this->stopOnWidgetWhere([$class => isset($doc['method']) ? ['methods' => [$doc['method'] => $doc['screen']]] : $doc['resource']['route'] ?? []], $plan);

            echo "resource_apply {$flag} {$class}".(isset($doc['method']) ? " {$doc['method']}" : '').PHP_EOL;
            $this->printPlan($plan);
            if(!count($plan['files'])) { echo 'nothing to change - the file already has these values'.PHP_EOL; return; }
            if($mode !== 'apply') { echo "dry run - 'apply'를 붙이면 실행".PHP_EOL; return; }

            $applier->write($plan['files']);
        } catch (RuntimeException $e) {
            $this->cliFail($e->getMessage());
        }
        echo 'done'.(count($plan['access']) ? ' - ACCESS changed, see above' : '')." - next: git diff, php index.php module/cli resource_check {$flag}".PHP_EOL;
    }

    /** Resource_applier::plan() 의 내용 */
    protected function printPlan(array $plan): void
    {
        foreach ($plan['access'] as $line) echo "  !! ACCESS : {$line}".PHP_EOL;
        foreach ($plan['changes'] as $line) echo "  change : {$line}".PHP_EOL;
        foreach ($plan['comments'] as $line) echo "  comment lost : {$line}".PHP_EOL;
        foreach ($plan['notes'] as $line) echo "  note   : {$line}".PHP_EOL;
        foreach ($plan['warnings'] as $line) echo "  new {$line}".PHP_EOL;
        foreach ($plan['files'] as $file => $change) echo '  '.($change['before'] === null ? 'create' : 'write ').' : '.str_replace([APPPATH, FCPATH], ['application/', ''], $file).PHP_EOL;
    }

    /* --------------------------------------------------------------- */
    /* 시각 빌더의 초안을 파일에 적용                                      */
    /*   php index.php module/cli page_apply 12                          */
    /*   php index.php module/cli page_apply 12 apply                    */
    /* --------------------------------------------------------------- */

    /**
     * 초안 번호로 화면이나 사이트 모양의 초안을 설정 파일에 적용한다. 편집기에서 올린 이미지는 배포하는 폴더로 복사한다 (docs/builder/resources.md 12장).
     * 마지막 인자가 apply 가 아니면 바꿀 내용만 출력한다. 못 하면 종료 코드 1 이고 파일은 그대로다. 초안은 지우지 않는다.
     */
    public function page_apply($id = '', $mode = 'dry')
    {
        if(ENVIRONMENT === 'production') $this->cliFail('config files cannot be changed in production - apply it in development and deploy');
        if(!preg_match('/^[1-9][0-9]{0,17}$/D', $id) || !in_array($mode, ['dry', 'apply'], true)) $this->cliFail('usage: php index.php module/cli page_apply {draft number} [apply]');
        $this->load->model('Model_Page_Draft');
        $row = $this->Model_Page_Draft->findById((int)$id);
        if(!$row) $this->cliFail("no such draft: {$id}");

        if($mode === 'apply') $this->lockConfigFiles();
        $this->loadBuilderPlatform('web', false);
        $this->load->helper(['builder/builder_api', 'builder/builder_page']);
        $this->load->library('resource_converter', null, 'resourceConverter');
        $this->load->library('storage');
        require_once APPPATH.'libraries/Page_applier.php';
        $applier = new Resource_applier($this->resourceLoader, $this->resourceConverter, $this->config);
        try {
            $doc = Resource_applier::readDoc(Page_applier::toJson($row, Site_draft::fromParts(Site_draft::readParts($this->resourceLoader, $this->config->config))));
            $images = Page_applier::fromConfig($this->storage, $this->config);
            $doc = $images->replaceImages($doc);
            $plan = $applier->plan($doc);
            // 이미지를 먼저 놓는다. 도중에 죽어도 없는 이미지를 가리키는 페이지는 생기지 않는다
            $plan['files'] = $images->files + $plan['files'];
            $plan['notes'] = array_merge($plan['notes'], $images->notes);

            echo "page_apply {$id}: ".(isset($doc['site']) ? 'web '.Site_draft::NAME : "web {$doc['class']} {$doc['method']}").PHP_EOL;
            $this->printPlan($plan);
            if(!count($plan['files'])) { echo 'nothing to change - the file already has these values'.PHP_EOL; return; }
            if($mode !== 'apply') { echo "dry run - 'apply'를 붙이면 실행".PHP_EOL; return; }

            $applier->write($plan['files']);
        } catch (RuntimeException | JsonException $e) {
            $this->cliFail($e->getMessage());
        }
        echo 'done - the draft is kept. next: git status, git diff, php index.php module/cli resource_check web'.PHP_EOL;
    }

    /* --------------------------------------------------------------- */
    /* 고객사가 게시한 값 가운데 원본이 바뀐 것                             */
    /*   php index.php module/cli page_overrides web                     */
    /* --------------------------------------------------------------- */

    /**
     * 게시한 값 가운데 배포로 원본이 바뀌어 고객사가 고를 것을 보인다 (docs/builder/resources.md 14장). 읽기만 하고 운영에서도 돈다.
     * 종료 코드: 0 없음, 2 있음, 그 밖(1 등)은 확인하지 못함(표가 없음, DB 에 연결하지 못함, 틀린 인자)
     */
    public function page_overrides($flag = '')
    {
        if($flag !== 'web') $this->cliFail('usage: php index.php module/cli page_overrides web');
        $this->loadBuilderPlatform($flag);
        // 운영에서는 분할형과 겹친 통합형을 로그만 남기고 건너뛴다. 빠진 화면을 없어진 화면으로 보면 "없음"으로 답하게 된다
        $files = array_map(function (string $file): string { return basename($file, '.php'); }, glob(APPPATH."config/extra/{$flag}/resources/[!.]*.php") ?: []);
        $skipped = array_diff($files, array_map('strval', array_keys($this->resourceLoader->mergedResources)));
        if(count($skipped)) $this->cliFail('some settings were not read ('.implode(', ', $skipped).") - see: php index.php module/cli resource_check {$flag}");
        $this->load->helper('builder/builder_api');
        require_once APPPATH.'libraries/Page_publish.php';
        require_once APPPATH.'libraries/Resource_applier.php';
        try {
            $this->load->model('Model_Page_Publish');
            $this->db->db_debug = false;
            $rows = $this->Model_Page_Publish->findAllLatest($flag);
        } catch (Throwable $e) {
            $this->cliFail('the published values cannot be read - check the database connection and docs/migrations/2026-12-25-page-publish.sql');
        }

        $explains = [
            'gone' => 'the block is no longer in the file - not shown',
            'closed' => 'this value can no longer be changed by the customer - visitors see the file',
            'position' => 'the block has no id in the file any more - write the id back before moving blocks',
            'invalid' => 'does not fit the block definition - visitors see the file',
            'changed' => 'the file also changed - visitors see the published value',
        ];
        $checker = new Resource_checker(null, null, $flag);
        $routes = $this->config->item('route_config') ?: [];
        $count = 0;
        echo "page_overrides {$flag}".PHP_EOL;
        if(page_editor_mode() !== 'publish') echo '  note : PAGE_EDITOR is not publish - visitors see the files now, not the published values'.PHP_EOL;
        foreach ($rows as $row) {
            $screen = Resource_applier::printable("{$row->class}/{$row->method}");
            $overrides = Page_publish::decode($row->doc);
            $config = $routes[$row->class]['methods'][$row->method] ?? null;
            if(!is_array($config['widgets'] ?? null)) {
                // 편집기로 열 수 없어 고를 길이 없다. 세면 배포할 때마다 같은 것으로 멈춘다
                if($overrides !== []) echo "  note : {$screen} is no longer an editable page - ".($overrides === null ? 'the published values cannot be read' : Page_publish::count($overrides).' published values are not shown').PHP_EOL;
                continue;
            }
            if($overrides === null) {
                $count++;
                echo "  {$screen} [unreadable] publish_id {$row->publish_id} cannot be read - visitors see the file".PHP_EOL;
                continue;
            }
            foreach (Page_publish::findDrift(Page_draft::fromMethod($config), $overrides, $checker, $this->resourceLoader->positionIds["{$row->class}/{$row->method}"] ?? []) as $item) {
                $count++;
                echo "  {$screen} ".Resource_applier::printable("{$item['id']}.{$item['name']}")." [{$item['type']}] {$explains[$item['type']]}".($item['message'] === '' ? '' : ' ('.Resource_applier::printable($item['message']).')').PHP_EOL;
                echo '      published : '.Resource_applier::short($item['value']).PHP_EOL;
                echo '      file      : '.Resource_applier::short($item['base']).' -> '.Resource_applier::short($item['file']).PHP_EOL;
            }
        }
        echo ($count ? "{$count} to review in /admin/pageEditor" : 'OK: nothing to review').' ('.count($rows).' published screens)'.PHP_EOL;
        if($count) exit(2);
    }

    /* --------------------------------------------------------------- */
    /* 새 사용자 페이지                                                   */
    /*   php index.php module/cli page_create web services 서비스        */
    /* --------------------------------------------------------------- */

    /**
     * 시각 빌더로 고칠 빈 페이지의 설정 파일과 컨트롤러를 만든다 (docs/builder/resources.md 13장). 이미 있는 파일은 바꾸지 않는다.
     * 인자는 주소의 글자 검사를 지나지 못하는 제목 때문에 URI 에 없다(core/MY_URI.php). 못 하면 종료 코드 1 이고 아무 파일도 남지 않는다.
     */
    public function page_create()
    {
        if(ENVIRONMENT === 'production') $this->cliFail('pages cannot be created in production - create it in development and deploy');
        $arguments = array_slice($_SERVER['argv'], 3);
        if(count($arguments) !== 3) $this->cliFail('usage: php index.php module/cli page_create web {name} {title} - put quotes around a title with spaces');
        [$flag, $class, $title] = $arguments;
        if($flag !== 'web') $this->cliFail('pages can be created only in web');

        $this->lockConfigFiles();
        $this->loadBuilderPlatform($flag);
        $this->load->helper('builder/builder_api');
        $this->load->library('resource_converter', null, 'resourceConverter');
        require_once APPPATH.'libraries/Page_creator.php';
        try {
            $files = (new Page_creator($this->resourceLoader, $this->resourceConverter, $this->config, $this->router->routes))->plan($class, $title);
            (new Resource_applier($this->resourceLoader, $this->resourceConverter, $this->config))->write($files);
        } catch (RuntimeException $e) {
            $this->cliFail($e->getMessage());
        }
        echo "page_create {$flag} {$class}".PHP_EOL;
        foreach (array_keys($files) as $file) echo '  create : '.str_replace(APPPATH, 'application/', $file).PHP_EOL;
        echo "  note   : 지금은 시스템 관리자(USR000)만 열 수 있다. 공개하려면 config/extra/web/resources/{$class}.php 의 'access' 를 'public' 으로 바꾼다".PHP_EOL;
        echo "  note   : 메뉴에는 넣지 않았다. 편집기의 \"사이트 모양\"이나 web_nav_config.php 에서 /{$class} 링크를 더한다".PHP_EOL;
        echo "done - next: /admin/pageEditor?class={$class}&method=index, git status".PHP_EOL;
    }

    /* --------------------------------------------------------------- */
    /* JSON 으로 새 리소스                                                */
    /*   php index.php module/cli resource_create admin contracts < contracts.json       */
    /*   php index.php module/cli resource_create admin contracts apply < contracts.json */
    /* --------------------------------------------------------------- */

    /**
     * 새 리소스의 JSON {format, platform, class, resource} 을 표준 입력으로 받아 통합형 설정 파일과 컨트롤러 뼈대를 만든다 (docs/builder/resources.md 16장).
     * 표·모델·API 는 만들지 않고, 화면은 시스템 관리자만 연다. 마지막 인자가 apply 가 아니면 만들 내용만 출력한다. 못 하면 종료 코드 1 이고 아무 파일도 남지 않는다.
     */
    public function resource_create($flag = '', $class = '', $mode = 'dry')
    {
        $usage = 'usage: php index.php module/cli resource_create {flag} {class} [apply] < file.json';
        if($class === '' || !in_array($mode, ['dry', 'apply'], true)) $this->cliFail($usage);
        if(ENVIRONMENT === 'production') $this->cliFail('resources cannot be created in production - create it in development and deploy');
        $this->requireResourceName($flag, $class);
        if(stream_isatty(STDIN)) $this->cliFail("no JSON on the standard input\n  {$usage}");

        $json = stream_get_contents(STDIN);
        if($mode === 'apply') $this->lockConfigFiles();
        $this->loadBuilderPlatform($flag, false);
        $this->load->helper('builder/builder_api');
        $this->load->library('resource_converter', null, 'resourceConverter');
        require_once APPPATH.'libraries/Resource_creator.php';
        require_once APPPATH.'libraries/Resource_catalog.php';
        $creator = new Resource_creator($this->resourceLoader, $this->resourceConverter, $this->config, $this->router->routes);
        try {
            $doc = Resource_applier::readDoc($json, true);
            if([$doc['platform'], $doc['class']] !== [$flag, $class]) throw new RuntimeException("the JSON is for {$doc['platform']} {$doc['class']}, not {$flag} {$class}");
            $plan = $creator->plan($flag, $class, $doc['resource']);
            $hasSavedMenu = $this->hasSavedMenu($flag, $class);
            if($hasSavedMenu === null) $plan['access'][] = 'no database - the menu list (tbl_menu) was not checked for this name. A saved menu of this name would open the new screen';
            if($hasSavedMenu) throw new RuntimeException("cannot use the name '{$class}': the menu list (tbl_menu) already has it - its permissions would open the new screen");

            // resource_check 가 표와 모델을 읽어 보는 것도 쓰기 전에 본다
            $resource = $plan['resource'];
            $this->resourceLoader->loadMergedResources($flag, [$class => $resource]);
            $names = array_merge([$class], array_keys($this->resourceLoader->mergedConfigKeys($class, $resource)));
            $errors = [];
            foreach (array_merge($this->modelFieldIssues($this->resourceLoader, [$class => $resource]), $this->publicFieldIssues()) as $issue) {
                if(!in_array($issue['config'], $names, true)) continue;
                $line = Resource_applier::printable(Resource_checker::format($issue));
                if($issue['level'] === 'error') $errors[] = $line;
                else $plan['warnings'][] = $line;
            }
            if(count($errors)) throw new RuntimeException("the new resource has errors, nothing was written\n  ".implode("\n  ", $errors));
            $this->stopOnWidgetWhere([$class => $resource['route']], $plan);
            $plan['notes'] = array_merge($plan['notes'], (new Resource_catalog($this->resourceLoader, $this->config))->describeLinks($class, $resource['route']['methods']));

            echo "resource_create {$flag} {$class}".PHP_EOL;
            $this->printPlan($plan);
            foreach ($creator->findNextSteps($flag, $class, $plan) as $line) echo "  next   : {$line}".PHP_EOL;
            if($mode !== 'apply') { echo "dry run - 'apply'를 붙이면 실행".PHP_EOL; return; }

            $creator->write($plan);
        } catch (RuntimeException $e) {
            $this->cliFail($e->getMessage());
        }
        echo "done - next: git status, git diff, php index.php module/cli resource_check {$flag}".PHP_EOL;
    }

    /** 메뉴 관리에서 만든 메뉴가 이 이름을 쓰는지. 권한 행이 있으면 새 화면이 바로 열린다. DB 에 연결할 수 없으면 null */
    protected function hasSavedMenu(string $flag, string $class): ?bool
    {
        if(in_array($flag, Resource_checker::ACCESS_PLATFORMS, true)) return false;
        try {
            $this->load->database();
            $this->db->db_debug = false;
            $this->load->model('Model_Menu');
            return $this->db->table_exists($this->Model_Menu->table) && $this->Model_Menu->getCnt(['where' => ['class' => $class]]) > 0;
        } catch (Throwable $e) {
            return null;
        }
    }

    /* --------------------------------------------------------------- */
    /* 리소스 형식 변환                                                  */
    /*   php index.php module/cli resource_to_merged admin projects       */
    /*   php index.php module/cli resource_to_merged admin projects apply */
    /*   php index.php module/cli resource_to_split admin projects apply  */
    /* 마지막 인자가 apply 가 아니면 바꿀 내용만 출력한다 (dry run).       */
    /* --------------------------------------------------------------- */

    /**
     * 분할형 → 통합형: 분할형 파일({flag}/*_config.php)에서 엔티티 설정을 지우고 resources/{class}.php 를 만든다.
     * 메뉴 트리는 그대로 둔다(트리 값이 우선하므로 화면은 같다).
     */
    public function resource_to_merged($flag = 'admin', $class = '', $mode = 'dry')
    {
        if($class === '') { echo "usage: php index.php module/cli resource_to_merged {flag} {class} [apply]".PHP_EOL; return; }

        if($mode === 'apply') $this->lockConfigFiles();
        $this->loadBuilderPlatform($flag, false);
        $this->load->library('resource_converter', null, 'resourceConverter');
        $loader = $this->resourceLoader;
        $converter = $this->resourceConverter;

        $mergedFile = APPPATH."config/extra/{$flag}/resources/{$class}.php";
        if(file_exists($mergedFile)) $this->cliFail("already merged: {$mergedFile}");

        // 1. 옮길 설정 모으기 (실행 중 설정 값 기준)
        $routeKey = $loader->routeKey($class);
        [$data, $configKeys] = $loader->splitResource($class);
        $configKeys = array_keys($configKeys);
        if(!count($data)) $this->cliFail("no split config found for '{$class}'");

        // 2. 분할형 파일에서 지울 위치 찾기
        $changes = [];
        $located = [];
        foreach (glob(APPPATH."config/extra/{$flag}/[!.]*_config.php") as $file) {
            $code = file_get_contents($file);
            [$newCode, $removed] = $converter->removeEntity($code, $configKeys, $routeKey);
            if(count($removed)) {
                $changes[$file] = $newCode;
                foreach ($removed as $item) $located[] = basename($file).': '.$item;
            }
        }
        $expected = count($configKeys) + ($routeKey !== '' ? 1 : 0);
        if(count($located) !== $expected) {
            $this->cliFail("found {$expected} settings but located ".count($located)." in config/extra/{$flag}/ (defined in builder files or written in an unsupported form?)\n  keys: ".implode(', ', array_merge($configKeys, $routeKey !== '' ? ["route_config[{$routeKey}]"] : []))."\n  located: ".implode(', ', $located));
        }

        echo "resource_to_merged {$flag} {$class}".PHP_EOL;
        echo "  create : ".str_replace(APPPATH, 'application/', $mergedFile).PHP_EOL;
        foreach ($located as $item) echo "  remove : {$item}".PHP_EOL;
        echo "  nav    : 메뉴 트리({$flag}_nav_config.php)는 그대로 둠".PHP_EOL;

        if($mode !== 'apply') { echo "dry run - 'apply'를 붙이면 실행".PHP_EOL; return; }

        $changes[$mergedFile] = $converter->mergedFileContent($class, $data);
        $this->writeChangesOrRestore($changes);
        echo "done".PHP_EOL;
    }

    /**
     * 통합형 → 분할형: resources/{class}.php 의 섹션을 분할형 파일 끝에 설정 문장으로 붙인다.
     * nav 는 분할형에 자리가 없으므로(트리는 nav 설정) 통합형 파일에 nav 만 남긴다. nav 가 없으면 파일을 지운다.
     */
    public function resource_to_split($flag = 'admin', $class = '', $mode = 'dry')
    {
        if($class === '') { echo "usage: php index.php module/cli resource_to_split {flag} {class} [apply]".PHP_EOL; return; }

        if($mode === 'apply') $this->lockConfigFiles();
        $this->loadBuilderPlatform($flag, false);
        $this->load->library('resource_converter', null, 'resourceConverter');
        $loader = $this->resourceLoader;
        $converter = $this->resourceConverter;

        $mergedFile = APPPATH."config/extra/{$flag}/resources/{$class}.php";
        if(!file_exists($mergedFile)) $this->cliFail("merged file not found: {$mergedFile}");

        $data = $loader->readMergedFile($mergedFile);
        $conflicts = $loader->findSplitConflicts($class, $data);
        if(count($conflicts)) $this->cliFail("split config already has: ".implode(', ', $conflicts));

        // 분할형 파일별로 붙일 문장
        $append = [];
        if(isset($data['route'])) $append['route'][] = [['route_config', $class], $data['route']];
        foreach ($loader->mergedConfigKeys($class, $data) as $key => $value) {
            $kind = explode('_', $key, 2)[0];
            $append[$kind][] = [[$key], $value];
        }
        if(!count($append)) $this->cliFail("nothing to move (only nav/model in {$mergedFile})");

        $changes = [];
        echo "resource_to_split {$flag} {$class}".PHP_EOL;
        foreach ($append as $kind => $statements) {
            $file = APPPATH."config/extra/{$flag}/{$flag}_".Resource_converter::KIND_FILES[$kind].'_config.php';
            // 탭 정의는 form 파일에 붙으므로 같은 파일에 앞서 붙인 내용에 이어 붙인다
            $code = $changes[$file] ?? (file_exists($file) ? file_get_contents($file) : $converter->newSplitFileContent());
            $changes[$file] = $converter->appendStatements($code, $statements, "{$class}: resource_to_split 로 통합형에서 옮김");
            foreach ($statements as [$keys]) echo "  append : ".basename($file).": \$config['".implode("']['", $keys)."']".PHP_EOL;
        }

        $rest = array_intersect_key($data, array_flip(['nav', 'model']));
        if(isset($rest['nav'])) {
            $changes[$mergedFile] = $converter->mergedFileContent($class, $rest);
            echo "  keep   : ".str_replace(APPPATH, 'application/', $mergedFile)." (nav".(isset($rest['model']) ? ', model' : '')." 만 남김)".PHP_EOL;
        }else{
            echo "  delete : ".str_replace(APPPATH, 'application/', $mergedFile).PHP_EOL;
        }

        if($mode !== 'apply') { echo "dry run - 'apply'를 붙이면 실행".PHP_EOL; return; }

        $this->writeChangesOrRestore($changes, isset($rest['nav']) ? [] : [$mergedFile]);
        echo "done".PHP_EOL;
    }

    /**
     * 파일을 쓰고 php -l 로 확인한다. 하나라도 실패하면 전부 원래대로 되돌린다.
     */
    protected function writeChangesOrRestore(array $changes, array $deletes = []): void
    {
        $backup = [];
        foreach (array_merge(array_keys($changes), $deletes) as $file) $backup[$file] = file_exists($file) ? file_get_contents($file) : null;

        $restore = function () use ($backup) {
            foreach ($backup as $file => $content) {
                if($content === null) { if(file_exists($file)) unlink($file); }
                else file_put_contents($file, $content);
            }
        };

        foreach ($changes as $file => $content) {
            if(!is_dir(dirname($file))) mkdir(dirname($file), 0755, true);
            file_put_contents($file, $content);
            exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1', $output, $code);
            if($code !== 0) {
                $restore();
                $this->cliFail("syntax check failed for {$file}, all files restored:\n".implode("\n", $output));
            }
        }
        foreach ($deletes as $file) if(file_exists($file)) unlink($file);
    }

    /* --------------------------------------------------------------- */
    /* 개발 문서의 표를 설정에서 채우기                                    */
    /*   php index.php module/cli doc_sync docs/spec/boards.md          */
    /*   php index.php module/cli doc_sync docs/spec/boards.md apply    */
    /* --------------------------------------------------------------- */

    /**
     * 문서의 <!-- builder:종류 대상 --> 자리를 설정에서 만든 표와 견주고, apply 면 채운다 (docs/builder/resources.md 15장).
     * 다르거나(dry run) 못 하면 종료 코드 1. 경로는 주소의 글자 검사를 지나지 않게 argv 에서 읽는다(core/MY_URI.php).
     */
    public function doc_sync()
    {
        $arguments = array_slice($_SERVER['argv'], 3);
        if(!in_array(count($arguments), [1, 2], true) || ($arguments[1] ?? 'apply') !== 'apply') $this->cliFail('usage: php index.php module/cli doc_sync docs/{file}.md [apply]');
        require_once APPPATH.'libraries/Doc_sync.php';
        $sync = new Doc_sync(function (string $flag): void { $this->loadBuilderPlatform($flag); });
        try {
            $plan = $sync->plan($arguments[0]);
            echo implode(PHP_EOL, array_merge(["doc_sync {$arguments[0]}"], $plan['report'])).PHP_EOL;
            if($plan['before'] === $plan['after']) { echo (count($plan['report']) ? 'OK: 설정과 같다' : 'OK: 표시 자리가 없다').PHP_EOL; return; }
            if(!isset($arguments[1])) { echo "dry run - 'apply'를 붙이면 채운다".PHP_EOL; exit(1); }
            $sync->write($plan);
        } catch (RuntimeException $e) {
            $this->cliFail($e->getMessage());
        }
        echo 'done - next: git diff'.PHP_EOL;
    }

    /** @var resource|null 설정 파일을 쓰는 명령의 잠금. 명령이 끝나면 풀린다 */
    private $configLock = null;

    /**
     * 설정 파일을 쓰는 명령을 한 번에 하나만 돌린다. 설정을 읽기 전에 부른다: 다른 명령이 반쯤 쓴 것을 읽고 고치거나, 그 명령이 되돌리며 내 것을 지우지 않게.
     * 같은 컴퓨터(컨테이너) 안의 명령끼리만 안다. 편집기로 고치는 사람은 Resource_applier::write() 가 내용을 견주어 안다
     */
    protected function lockConfigFiles(): void
    {
        $this->configLock = fopen(__FILE__, 'r');
        for ($i = 0; $i < 50; $i++) {
            if(flock($this->configLock, LOCK_EX | LOCK_NB)) return;
            usleep(200000);
        }
        $this->cliFail('another command is changing the config files - try again when it ends');
    }

    protected function cliFail(string $message): void
    {
        echo "ERROR: {$message}".PHP_EOL;
        exit(1);
    }

    protected function findNavItem(array $menu, string $class): array
    {
        foreach ($menu as $item) {
            if(($item['class'] ?? '') === $class) return $item;
            if(!empty($item['subMenu'])) {
                $found = $this->findNavItem($item['subMenu'], $class);
                if($found) return $found;
            }
        }
        return [];
    }
}

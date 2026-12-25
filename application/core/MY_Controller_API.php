<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once APPPATH . "libraries/RestController.php"; // ⭐ 추가

class MY_Controller_API extends RestController
{
    /**
     * 현재 요청에 적용된 api_method_config 값 (auth, key, log, limit, time, level, permission)
     * permission 은 API 권한 검사(TODO.md 2장)를 넣을 때 여기서 읽는다.
     */
    protected array $apiMethodFeature = [];

    /**
     * 이 컨트롤러가 속한 API 폴더 (custom_routes.php 의 api_folders 중 하나, 예: 'api')
     * 엔드포인트 기능 설정은 config/extra/{폴더}/{폴더}_method_config.php 의 $config['{폴더}_method_config']
     */
    protected string $apiFolder = '';

    public function __construct()
    {
        // RestController 생성자 안에서 인증을 검사하므로, 엔드포인트별 auth 설정은 부모 생성자 전에 넣는다
        $this->applyApiMethodAuth();

        parent::__construct('extra/rest_config');

        $this->applyApiMethodFeatures();

        $this->checkRequestOrigin();

        $this->checkSessionToken();

        if(strcasecmp($this->router->class, 'common') === 0) redirect('/welcome');

        $this->lang->load('status_code', $this->config->item('language'));

        $this->config->set_item('compress_output', FALSE);
    }

    public function __destruct()
    {
        parent::__destruct();
    }

    /* --------------------------------------------------------------- */
    /* api_method_config: 엔드포인트별 REST 기능 설정                    */
    /* --------------------------------------------------------------- */

    /**
     * 현재 요청(클래스·메서드·HTTP)에 맞는 api_method_config 항목을 합친다.
     * [*][*] → [*][http] → [메서드][*] → [메서드][http] 순으로 덮어쓴다.
     */
    protected function resolveApiMethodFeature(array $classConfig, string $method, string $http): array
    {
        $feature = [];
        foreach ([['*', '*'], ['*', $http], [$method, '*'], [$method, $http]] as [$methodKey, $httpKey]) {
            if(isset($classConfig[$methodKey][$httpKey]) && is_array($classConfig[$methodKey][$httpKey])) {
                $feature = array_replace_recursive($feature, $classConfig[$methodKey][$httpKey]);
            }
        }
        return $feature;
    }

    /**
     * 부모 생성자 전에 실행: {API 폴더}_method_config 를 읽어 현재 요청의 기능 설정을 정하고,
     * auth 값은 rest_config 의 auth_override_class_method_http 에 넣는다.
     * rest_config 를 먼저 읽어 두므로 RestController 가 다시 읽어 덮어쓰지 않는다 (CI_Config::load 는 같은 파일을 한 번만 읽음).
     */
    protected function applyApiMethodAuth(): void
    {
        $config =& load_class('Config', 'core');
        $router =& load_class('Router', 'core');
        $input =& load_class('Input', 'core');

        $this->apiFolder = trim((string)$router->directory, '/');
        $methodConfigName = $this->apiFolder.'_method_config';

        $config->load('extra/rest_config');
        if($this->apiFolder !== '') $config->load("extra/{$this->apiFolder}/{$methodConfigName}", false, true);

        $class = $router->class;
        $method = $router->method;
        $http = strtolower($input->method());

        // 주소 검사와 실행이 같은 이름을 보게 한다 (v3.0 재감사).
        // - 메서드 세그먼트의 형식 접미사(.json 등): RestController 는 떼고 실행하지만 설정·권한·noIndexMethod 검사는
        //   붙은 이름으로 봐서 빠졌다(/auth/7.json 로 회원 수정 등). 접미사 주소는 받지 않는다
        // - 클래스 이름 대소문자: 대소문자를 가리지 않는 파일 시스템에서 /ARTICLES 가 열리면 form 설정 이름이 달라져 검증이 빠진다
        // - 허용 목록 밖 HTTP 메서드: RestController 가 get 으로 실행하지만 권한 자리는 비어 있었다
        if(strpos((string)$method, '.') !== false || strpos((string)$class, '.') !== false) show_404();
        if(lcfirst((string)$class) !== lcfirst(get_class($this))) show_404();
        if(!in_array($http, ['get', 'post', 'put', 'patch', 'delete', 'options', 'head'], true)) show_error('Method Not Allowed', 405);

        // PHP 메서드 이름은 대소문자를 가리지 않아 /PREPAREEXPORTS 처럼 부르면 실행은 되지만 설정·권한·범위 검사는
        // 대소문자를 가려 빠진다 (v3.0 감사). 선언한 이름과 대소문자가 다르면 없는 주소로 본다
        if(method_exists($this, "{$method}_{$http}") && (new ReflectionMethod($this, "{$method}_{$http}"))->getName() !== "{$method}_{$http}") show_404();

        // 없는 메서드는 RestController 가 index_{http} 로 처리하므로 설정도 index 기준으로 찾는다
        $featureMethod = method_exists($this, "{$method}_{$http}") ? $method : 'index';

        // URL 대소문자로 설정을 피하지 못하도록 API 이름은 대소문자 없이 찾는다
        $classConfig = [];
        foreach (($config->item($methodConfigName) ?: []) as $name => $item) {
            if(strcasecmp((string)$name, $class) === 0) $classConfig = $item;
        }
        $this->apiMethodFeature = $this->resolveApiMethodFeature($classConfig, $featureMethod, $http);
        $this->apiMethodFeature['_method'] = $featureMethod;
        // permission.web 'member' 는 그 엔드포인트·HTTP 메서드에 직접 적은 것만 센다 (BuilderApiPermissionTrait::checkPlatformAccess)
        $this->apiMethodFeature['_member'] = ($classConfig[$featureMethod][$http]['permission']['web'] ?? null) === 'member';

        if(isset($this->apiMethodFeature['auth'])) {
            $overrides = $config->item('auth_override_class_method_http') ?: [];
            // RestController::_auth_override_check() 는 router 의 class·method 원본 값으로 찾는다
            $overrides[$class][$method][$http] = $this->apiMethodFeature['auth'];
            $config->set_item('auth_override_class_method_http', $overrides);
        }
    }

    /**
     * 세션으로 들어온 요청은 세션 토큰이 그 회원의 현재 토큰이고, 보낸 API 키가 그 토큰일 때만 받는다 (v3.0 감사).
     * 예전에는 세션은 user_id 유무만, 키는 키 행만 따로 봐서 남의 세션 쿠키 + 자기 토큰, 또는 다른 곳 로그인으로
     * 밀려난 세션으로도 API 를 쓸 수 있었다. 로그인 전 엔드포인트(auth none)와 로그아웃은 보지 않는다
     */
    protected function checkSessionToken(): void
    {
        if(!$this->session->userdata('user_id')) return;
        if(($this->apiMethodFeature['auth'] ?? null) === 'none') return;
        if(($this->apiMethodFeature['_method'] ?? '') === 'logout') return;

        $ok = $this->isSessionTokenCurrent();
        if($ok && !empty($this->rest->key)) $ok = (string)$this->rest->key === (string)$this->session->userdata('token');
        if(!$ok) {
            $this->response([
                $this->config->item('rest_status_field_name') => FALSE,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_unauthorized'),
            ], self::HTTP_UNAUTHORIZED);
        }
    }

    /**
     * 로그인 세션으로 들어온 GET 외 요청과 로그인 전 엔드포인트(auth none: 로그인·가입·찾기 등)의 요청은 다른 사이트에서
     * 보낸 것이면 403 (CSRF, v3.0 감사 사용자 결정 2026-12-03). 로그인 전 요청도 보는 까닭은 다른 사이트가 방문자를
     * 자기 계정으로 로그인시키는 것(login CSRF)과 방문자의 브라우저로 가입·대입 요청을 보내는 것을 막기 위해서다 (빌더-201).
     * 세션 쿠키는 SameSite=Lax 라 대부분의 브라우저가 다른 사이트의 POST 에 쿠키를 붙이지 않지만, 같은 사이트의 다른
     * 하위 도메인·옛 브라우저와 세션만으로 통과하는 엔드포인트(key=false: withdraw·passwordCheck 등, 개발 모드는 전체)를 막는다.
     * Origin(없으면 Referer)의 호스트가 요청 Host·APP_URL·CORS_ALLOWED_ORIGINS 중 하나여야 한다.
     * 둘 다 없는 요청(서버 간 호출·앱)과, 인증이 필요한 엔드포인트에 세션 없이 온 요청(API 키만 쓰는 클라이언트)은 보지 않는다
     */
    protected function checkRequestOrigin(): void
    {
        if(in_array(strtolower($this->input->method()), ['get', 'head', 'options'], true)) return;
        if(!$this->session->userdata('user_id') && ($this->apiMethodFeature['auth'] ?? null) !== 'none') return;

        $source = (string)$this->input->server('HTTP_ORIGIN');
        if($source === '') $source = (string)$this->input->server('HTTP_REFERER');
        if($source === '') return;

        $allowed = array_merge(
            [(string)$this->input->server('HTTP_HOST'), (string)getenv('APP_URL')],
            (array)($this->config->item('allowed_cors_origins') ?: [])
        );
        $sourceHost = self::originHost($source);
        foreach ($allowed as $item) {
            if($sourceHost !== '' && $sourceHost === self::originHost((string)$item)) return;
        }

        $this->response([
            $this->config->item('rest_status_field_name') => FALSE,
            $this->config->item('rest_message_field_name') => 'Forbidden origin',
        ], self::HTTP_FORBIDDEN);
    }

    /**
     * 주소·Origin·Host 값을 비교용 "호스트[:포트]" 로. 그 스킴의 기본 포트만 뺀다 — https://사이트:80 은 https://사이트 와 다른 출처다. 스킴이 없는 Host 헤더는 80·443 을 모두 뺀다(프록시 뒤에서는 스킴을 알 수 없다). 호스트가 없으면 빈 문자열 (Origin: null 은 호스트 "null" 로 읽혀 어느 값과도 맞지 않음)
     */
    protected static function originHost(string $value): string
    {
        $value = trim($value);
        if($value === '') return '';
        $hasScheme = strpos($value, '://') !== false;
        $parts = parse_url($hasScheme ? $value : 'http://'.$value);
        if(!is_array($parts) || empty($parts['host'])) return '';
        $defaults = !$hasScheme ? [80, 443] : (strtolower($parts['scheme']) === 'https' ? [443] : [80]);
        $port = isset($parts['port']) && !in_array((int)$parts['port'], $defaults, true) ? ':'.$parts['port'] : '';
        return strtolower($parts['host']).$port;
    }

    /**
     * 부모 생성자 후에 실행: key·log·limit·time·level 을 $this->methods['{메서드}_{HTTP}'] 로 넣는다.
     * 컨트롤러가 $this->methods 를 직접 지정한 값이 있으면 그 값이 우선한다.
     */
    protected function applyApiMethodFeatures(): void
    {
        $features = array_intersect_key($this->apiMethodFeature, array_flip(['key', 'log', 'limit', 'time', 'level', 'limit_always']));
        if(!count($features)) return;

        $controllerMethod = $this->apiMethodFeature['_method'].'_'.strtolower($this->input->method());
        $this->methods[$controllerMethod] = array_merge($features, $this->methods[$controllerMethod] ?? []);
    }

    /* --------------------------------------------------------------- */

    public function index_get($key = 0)
    {
        $this->handleGet($key);
    }

    public function index_post($key = 0)
    {
        $this->handlePost($key);
    }

    public function index_put($key = 0)
    {
        $this->handlePut($key);
    }

    public function index_patch($key = 0)
    {
        $this->handlePatch($key);
    }

    public function index_delete($key = 0)
    {
        $this->handleDelete($key);
    }

    /* --------------------------------------------------------------- */

    protected function handleGet($key = 0)
    {
        list($key, $data) = $this->beforeGet($key);

        $this->afterGet($key, $data);
    }

    protected function handlePost($key = 0)
    {
        list($key, $data) = $this->beforePost($key);

        $this->afterPost($key, $data);
    }

    protected function handlePut($key = 0)
    {
        list($key, $data) = $this->beforePut($key);

        $this->afterPut($key, $data);
    }

    protected function handlePatch($key = 0)
    {
        list($key, $data) = $this->beforePatch($key);

        $this->afterPatch($key, $data);
    }

    protected function handleDelete($key = 0)
    {
        list($key, $data) = $this->beforeDelete($key);

        $this->afterDelete($key, $data);
    }

    /* --------------------------------------------------------------- */

    protected function beforeGet($key = 0)
    {
        return [$key, $this->input->get()];
    }

    protected function afterGet($key, $data = [])
    {
        $this->response([
            'code' => DATA_RETRIEVED,
            'key' => $key,
            'data' => $data,
        ]);
    }

    protected function beforePost($key = 0, $model = null)
    {
        return [$key, $this->getRequestBody('post')];
    }

    protected function afterPost($key, $data = [])
    {
        $this->response([
            'code' => DATA_RETRIEVED,
            'key' => $key,
            'data' => $data,
        ]);
    }

    protected function beforePut($key = 0, $model = null)
    {
        return [$key, $this->getRequestBody('put')];
    }

    protected function afterPut($key, $data = [])
    {
        $this->response([
            'code' => DATA_RETRIEVED,
            'key' => $key,
            'data' => $data,
        ]);
    }

    protected function beforePatch($key = 0, $model = null)
    {
        return [$key, $this->getRequestBody('patch')];
    }

    protected function afterPatch($key, $data = [])
    {
        $this->response([
            'code' => DATA_RETRIEVED,
            'key' => $key,
            'data' => $data,
        ]);
    }

    protected function beforeDelete($key = 0)
    {
        return [$key, $this->getRequestBody('delete')];
    }

    protected function afterDelete($key, $data = [])
    {
        $this->response([
            'code' => DATA_RETRIEVED,
            'key' => $key,
            'data' => $data,
        ]);
    }

    /**
     * 요청 바디를 읽는다. Content-Type 이 application/json 이면 JSON 바디를, 아니면 form(urlencoded·multipart) 값을 쓴다.
     * MY_Input::post()/put()/patch()/delete() 는 값이 없어도 빈 배열을 돌려주므로 `?? json()` 폴백은 동작하지 않는다.
     */
    protected function getRequestBody(string $method): array
    {
        $contentType = strtolower((string)$this->input->server('CONTENT_TYPE'));
        if(strpos($contentType, 'application/json') === 0) {
            $json = $this->input->json();
            if(is_array($json)) return $json;
        }

        $data = $this->input->{$method}();
        return is_array($data) ? $data : [];
    }

    /**
     * 쓰기 요청 하나를 묶는 바깥 트랜잭션이 열려 있는지 (MY_Builder_API::_remap 이 연다)
     */
    protected bool $requestTransactionOpen = false;

    /** 커밋한 뒤에 할 일 (afterCommit) */
    private array $afterCommitTasks = [];

    protected function beginRequestTransaction(): void
    {
        if($this->requestTransactionOpen) return;
        $this->requestTransactionOpen = $this->db->trans_begin();
    }

    /**
     * 응답 직전에 바깥 트랜잭션을 끝낸다: 2xx·3xx 커밋, 그 밖 롤백.
     * 모델의 트랜잭션(MY_Model::addDataPDO 등)은 그 안에 중첩되어 실제 커밋·롤백은 여기서만 일어난다.
     * 응답 없이 끝나면(show_error·치명적 오류) 커밋하지 않은 트랜잭션은 DB 연결이 닫힐 때 롤백된다.
     * 쿼리가 하나라도 실패했으면 성공 응답이어도 롤백한다. CI 의 trans_commit() 은 실패한 쿼리를 보지 않고 나머지만 커밋한다 (v3.4 감사)
     * @return bool 저장하지 못했으면 false. 파일을 지우는 것처럼 되돌릴 수 없는 일은 true 일 때만 한다
     */
    protected function finishRequestTransaction(int $httpCode): bool
    {
        if(!$this->requestTransactionOpen) return true;
        $this->requestTransactionOpen = false;
        $tasks = $this->afterCommitTasks;
        $this->afterCommitTasks = [];

        if($httpCode >= 200 && $httpCode < 400) {
            if($this->db->trans_status() === false) {
                $this->db->trans_rollback();
                return false;
            }
            // 연결이 끊겨 실패하면 반영됐는지 알 수 없으므로 뒤의 일은 하지 않는다 (파일도 남긴다)
            if($this->db->trans_commit() === false) {
                $this->db->trans_rollback();
                return false;
            }
            if(count($tasks)) $this->runAfterCommitTasks($tasks);
            return true;
        }
        $this->db->trans_rollback();
        return true;
    }

    /**
     * 되돌릴 수 없는 일(파일 삭제·공용 캐시·세션 정리)을 커밋한 뒤로 미룬다. 롤백하거나 커밋이 실패하면 하지 않는다 (빌더-234).
     * 미룬 일은 응답을 내보내기 직전에 돌고, 거기서 난 오류는 로그만 남긴다. 그 안에서 response() 를 부르지 않는다
     */
    protected function afterCommit(callable $task): void
    {
        if($this->requestTransactionOpen) $this->afterCommitTasks[] = $task;
        else parent::afterCommit($task);
    }

    private function runAfterCommitTasks(array $tasks): void
    {
        // 이미 저장된 요청이 DB 오류 화면(db_debug)으로 끝나지 않게 한다
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        foreach ($tasks as $task) {
            try {
                $task();
            } catch (Throwable $e) {
                log_message('error', 'after commit task failed - '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine());
            }
        }
        $this->db->db_debug = $debug;
    }

    /** 먼저 지우면 되돌린 행이 없는 파일을 가리킨다 (빌더-234) */
    protected function deleteStoredFile(string $path): void
    {
        if(!$this->requestTransactionOpen) {
            parent::deleteStoredFile($path);
            return;
        }
        $this->afterCommit(function () use ($path) {
            $this->load->library('storage');
            if(!$this->storage->delete($this->storage->keyFromUri($path))) log_message('error', "file was not deleted: {$path}");
        });
    }

    public function response($data = null, $http_code = null, $exit = true)
    {
        // code 없이 부르면 floor(0/10)=0 → RestController 가 200으로 바꾸므로 500으로 응답한다
        if($http_code === null) $http_code = empty($data['code']) ? RestController::HTTP_INTERNAL_SERVER_ERROR : floor((int)$data['code']/10);
        if(!$this->finishRequestTransaction((int)$http_code)) {
            // 저장되지 않았는데 성공으로 답하지 않는다 (빌더-234)
            log_message('error', "{$this->router->class}/{$this->router->method}: request was not saved (query or commit failed)");
            $data = ['code' => INTERNAL_SERVER_ERROR];
            $http_code = RestController::HTTP_INTERNAL_SERVER_ERROR;
        }
        $response = $this->setResponseData($data, $http_code);
        RestController::response($response, $http_code);

        if ($exit) {
            // 최종 헤더+본문을 즉시 전송
            $this->output->_display();
            // FPM 환경이면 클라이언트 요청 마무리(선응답)
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            exit; // 이후 코드 실행 방지
        }
    }

    /**
     * 응답을 먼저 내보내고 돌아온다. 메일 발송처럼 오래 걸리는 일을 그 뒤에 한다 — 걸린 시간이 응답에 드러나지 않는다.
     * 요청 트랜잭션은 여기서 끝나므로 뒤의 저장은 beginRequestTransaction() 으로 다시 연다. 세션도 닫는다(뒤의 값은 저장되지 않음).
     * 열어 두면 같은 방문자의 다음 요청이 세션 잠금을 기다려 늦어진다. 부른 쪽은 일을 마친 뒤 exit 한다.
     * FPM 은 응답을 완전히 끝낸다. Apache mod_php 는 길이를 알려 브라우저가 본문을 다 받은 것으로 보게 할 뿐이고 연결은 일이 끝나야 닫힌다.
     * 응답을 모아 두는 프록시·압축이 앞에 있으면 늦게 갈 수 있다
     */
    protected function sendResponseNow(array $data): void
    {
        $this->response($data, null, false);
        if(session_status() === PHP_SESSION_ACTIVE) session_write_close();
        ignore_user_abort(true);

        if(function_exists('fastcgi_finish_request')) {
            $this->output->_display();
            fastcgi_finish_request();
            return;
        }

        // 압축하면 길이가 달라져 mod_deflate 가 Content-Length 를 뺀다
        if(function_exists('apache_setenv')) apache_setenv('no-gzip', '1');
        ini_set('zlib.output_compression', '0');
        $this->output->set_header('Connection: close');
        $this->output->set_header('Content-Length: '.strlen((string)$this->output->get_output()));
        $this->output->_display();
        while (ob_get_level() > 0) ob_end_flush();
        flush();
    }

    public function responseError($error = [], $response = [], $http_code = RestController::HTTP_INTERNAL_SERVER_ERROR)
    {
        if(is_list_type($error)) {
            $errors = $error;
        }else{
            $errors = [array_merge([
                'location' => null,
                'param' => null,
                'value' => null,
                'type' => null,
                'msg' => null,
            ], $error)];
        }

        // 보낸 비밀번호 등을 오류 응답으로 되돌려주지 않는다. 엑셀 오류의 value 는 행 번호라 그대로
        $errors = array_map(function ($item) {
            if(is_array($item) && is_string($item['value'] ?? null) && is_sensitive_field($item['param'] ?? '')) $item['value'] = null;
            return $item;
        }, $errors);

        // 오류 하나를 글로 적어 보냈으면 그 글을 답의 글로도 쓴다. 화면은 422 가 아닌 답에서 msg 만 보인다.
        // param 이 배열인 것은 개발자용 글(Method Not Allowed 등)이라 errors 에만 둔다
        if(!is_list_type($error) && is_empty($response, 'code') && !is_array($error['param'] ?? null) && !isset($response['msg'])) $response['msg'] = $error['msg'] ?? null;

        if(!is_empty($response, 'code')) $http_code = null;
        $this->response([
            'code' => $response['code'] ?? null,
            'msg' => $response['msg'] ?? null,
            'data' => mask_sensitive_fields($response['data'] ?? []),
            'errors' => $errors,
        ], $http_code);
    }

    protected function keyNotExist()
    {
        $this->response([
            'code' => EMPTY_REQUIRED_KEY,
            'errors' => [[
                'location' => __METHOD__,
                'param' => 'key',
                'value' => '',
                'type' => 'missing data',
                'msg' => 'required',
            ]]
        ], RestController::HTTP_BAD_REQUEST);
    }

    protected function uploader($name, $fileDto = null)
    {
        $response = parent::uploader($name, $fileDto);

        if($response['result']) {
            return $response['data'];
        }else{
            if($response['code'] === UPLOAD_DATA_NOT_EXIST) {
                return [];
            }else{
                $this->response([
                    'code' => $response['code'],
                    'msg' => strip_tags($response['message']),
                    'data' => uploaded_files_summary(),
                    'errors' => [[
                        'location' => __METHOD__,
                        'param' => $name,
                        'type' => 'upload error',
                    ]]
                ], RestController::HTTP_INTERNAL_SERVER_ERROR);
            }
        }
    }

    public function validateModel($model, $name = '', $db_conn = FALSE): object
    {
        $obj = $this->load->model($model, $name, $db_conn);

        $targetModel = $this->{$name?:$model};

        // model check
        if(!$targetModel->validateModelDefinition()) {
            $this->response([
                'code' => MODEL_DATA_NOT_COINCIDENCE,
                'errors' => [[
                    'location' => __METHOD__,
                    'type' => 'model error',
                    'value' => [
                        'table' => $targetModel->table,
                        'identifier' => $targetModel->identifier,
                        'primaryKeyList' => $targetModel->primaryKeyList,
                        'isAutoIncrement' => $targetModel->isAutoIncrement,
                        'columnList' => $targetModel->getColumnList(),
                        'strList' => $targetModel->strList,
                        'intList' => $targetModel->intList,
                        'fileList' => $targetModel->fileList,
                        'diffList' => $targetModel->determineDiffColumns(),
                    ]
                ]]
            ], RestController::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $obj;
    }
}

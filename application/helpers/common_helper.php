<?php
if ( ! function_exists('print_data'))
{
    function print_data($data, $exit = true)
    {
        print_r('<pre>');
        print_r($data);
        print_r('</pre>');
        if($exit) exit;
    }
}

if ( ! function_exists('is_empty'))
{
    function is_empty($data, $key = ''): bool
    {
        if(is_null($data)) return true;
        if(!trim($key)) {
            switch(gettype($data)) {
                case 'boolean' :
                    return !$data;
                case 'object' :
                    $data = get_object_vars($data);
                case 'array' :
                    if(empty($data)) return true;
                    break;
                default :
                    // 0 을 구분하기 위해 strlen 조건 추가
                    if(empty($data) && strlen((string)$data) === 0) return true;
            }
            return false;
        }else{
            if(gettype($data) === 'object' || gettype($data) === 'array') {
                if(gettype($data) === 'object') {
                    if(!property_exists($data, $key)) return true;
                    $data = get_object_vars($data);
                }else{
                    if(!array_key_exists($key, $data)) return true;
                }

                if(gettype($data[$key]) === 'array' || gettype($data[$key]) === 'object') {
                    if(gettype($data[$key]) === 'object') $data[$key] = get_object_vars($data[$key]);
                    return empty($data[$key]);
                }else{
                    return empty($data[$key])&&!strlen($data[$key]);
                }
            }else{
                return true;
            }
        }
    }
}

if ( ! function_exists('unravel_list'))
{
    function unravel_list($list) : array
    {
        $result = [];
        foreach ($list as $item) {
            if(is_array($item)) {
                foreach ($item as $subitem) {
                    $result[] = $subitem;
                }
            }else{
                $result[] = $item;
            }
        }
        return array_values(array_unique($result));
    }
}

if ( ! function_exists('get_yn'))
{
    function get_yn($bool): string
    {
        return $bool?'Y':'N';
    }
}

if ( ! function_exists('reformat_bool_type_list'))
{
    function reformat_bool_type_list($list) : array
    {
        return array_keys(array_filter($list, function ($value) {
            return $value === true || $value === 1;
        }));
    }
}

if ( ! function_exists('str_contains'))
{
    /*
	 * str_contains() 함수의 polyfill 예제
	 * 출처: https://core.trac.wordpress.org/browser/trunk/src/wp-includes/compat.php#L423
    */
    function str_contains($haystack, $needle) {
        if ('' === $needle) {
            return true;
        }

        return false !== strpos($haystack, $needle);
    }
}

if ( ! function_exists( 'str_ends_with' ) )
{
    /**
     * PHP 8.0에서 추가된 `str_ends_with()` 함수의 폴리필.
     *
     * 대소문자를 구분하여 주어진 문자열(haystack)이
     * 특정 부분 문자열(needle)로 끝나는지 확인합니다.
     *

     * @param string $haystack 검색할 문자열.
     * @param string $needle   `$haystack`에서 검색할 부분 문자열.
     * @return bool `$haystack`가 `$needle`로 시작하면 true를, 그렇지 않으면 false를 반환.
     */
    function str_ends_with( $haystack, $needle ) {
        if ( '' === $haystack ) {
            return '' === $needle;
        }

        $len = strlen( $needle );

        return mb_substr( $haystack, -$len, $len ) === $needle;
    }
}

if ( ! function_exists('is_serialized_string'))
{
    function is_serialized_string( $data ) {
        // 문자열이 아니면 바로 false
        if ( ! is_string( $data ) ) {
            return false;
        }
        $data = trim( $data );

        // serialize 포맷의 최소 길이 (예: b:0;)
        if ( strlen( $data ) < 4 ) {
            return false;
        }

        // 시작 문자 및 마지막 세미콜론/중괄호 검사
        if ( ! preg_match( '/^(?:s|a|O|b|i|d):/', $data ) ) {
            return false;
        }
        $last = substr( $data, -1 );
        if ( $last !== ';' && $last !== '}' ) {
            return false;
        }

        // 실제로 unserialize 해보고 에러 없이 값이 돌아오면 true
        try {
            $unserialized = @unserialize( $data );
            return $unserialized !== false || $data === 'b:0;';
        } catch ( Exception $e ) {
            return false;
        }
    }
}

if ( ! function_exists('get_time_text'))
{
    function get_time_text($datetime) {
        if(strtotime($datetime) + 60 > time()) {
            // 1분 내
            return lang('just now');
        }else {
            $div = strtotime($datetime) - time();
            if(strtotime($datetime) + 60*60 > time()) {
                // 1시간 내
                $div = floor(abs($div)/60);
                return $div.lang('m ago');
            }else if(strtotime($datetime) + 60*60*24 > time()) {
                // 1일 내
                $div = floor(abs($div) / (60 * 60));
                return $div . lang('h ago');
            }else{
                // 수일
                $div = floor(abs($div)/(60*60*24));
                if($div > 1) {
                    return $div.lang('days ago');
                }else{
                    return $div.lang('day ago');
                }
            }
        }
    }
}

if ( ! function_exists('str_contains'))
{
    function str_contains($haystack, $needle) {
        return strpos($haystack, $needle) !== false;
    }
}

if ( ! function_exists('is_ajax'))
{
    function is_ajax(): bool
    {
        $ci =& get_instance();

        return $ci->input->is_ajax_request();
    }
}

if ( ! function_exists('is_web'))
{
    function is_web(): bool
    {
        $ci =& get_instance();

        // AJAX면 웹 페이지 호출로 보지 않음
        if ($ci->input->is_ajax_request()) {
            return false;
        }

        $accept = $ci->input->server('HTTP_ACCEPT') ?? '';
        $secFetchMode = $ci->input->server('HTTP_SEC_FETCH_MODE') ?? '';
        $secFetchDest = $ci->input->server('HTTP_SEC_FETCH_DEST') ?? '';

        // 브라우저의 일반 페이지 이동 요청일 가능성이 높음
        if (stripos($accept, 'text/html') !== false) {
            return true;
        }

        // 최신 브라우저에서 페이지 이동 요청일 때 들어오는 경우가 많음
        if ($secFetchMode === 'navigate') {
            return true;
        }

        if ($secFetchDest === 'document') {
            return true;
        }

        return false;
    }
}

if ( ! function_usable('search_item'))
{
    function search_item($list, $field, $value)
    {
        $columns = array_column($list, $field);
        $index = array_search($value, $columns);
        return $index !== FALSE
            ? $list[$index]
            : null;
    }
}

if ( ! function_usable('recursive_ksort')) {
    function recursive_ksort(array &$array): void
    {
        ksort($array);

        foreach ($array as &$value) {
            if (is_array($value)) {
                recursive_ksort($value);
            }
        }

        unset($value);
    }
}

if ( ! function_exists('is_sensitive_field'))
{
    /**
     * 로그·오류 응답에 값을 남기면 안 되는 필드 (password 가 들어간 이름, 토큰·키류, 요청 헤더 Cookie — 세션 ID,
     * X-Order-Receiver — 관리자가 찾는 받는 사람의 이름). rest_logs 는 요청 헤더도 저장한다.
     * 환경값(cfg_val)은 요청에 유형이 없을 수 있어 비밀번호 유형인지 알 수 없으므로 늘 가린다
     */
    function is_sensitive_field($name): bool
    {
        $name = strtolower((string)$name);
        return strpos($name, 'password') !== false
            || $name === 'x-order-receiver'
            || (bool)preg_match('/(^|[_\[])(token|secret|api_key|authorization|cookie|cfg_val)($|[_\]])/', $name);
    }
}

if ( ! function_exists('mask_sensitive_fields'))
{
    /**
     * 민감한 필드의 값을 *** 로 바꾼다. 중첩 배열·객체까지
     */
    function mask_sensitive_fields($data)
    {
        if (is_object($data)) $data = (array)$data;
        if (!is_array($data)) return $data;

        foreach ($data as $key => $value) {
            $data[$key] = is_string($key) && is_sensitive_field($key) ? '***' : mask_sensitive_fields($value);
        }
        return $data;
    }
}

if ( ! function_exists('js_string')) {
    /**
     * script 블록 안 JS 문자열 리터럴(따옴표 포함). 따옴표·</script>·& 를 \u 로 바꾼다 (v3.0 감사 영역 4)
     */
    function js_string($value): string
    {
        $json = json_encode((string)$value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        return $json === false ? '""' : $json;
    }
}

if ( ! function_exists('uploaded_files_summary'))
{
    /**
     * 오류 응답에 실을 업로드 정보: 이름·크기·오류 코드만. $_FILES 를 그대로 실으면 서버 임시 경로(tmp_name)가 나간다 (v3.0 감사 영역 3)
     */
    function uploaded_files_summary(): array
    {
        $out = [];
        foreach ($_FILES as $field => $file) {
            if(!is_array($file)) continue;
            $out[$field] = [
                'name' => $file['name'] ?? null,
                'size' => $file['size'] ?? null,
                'error' => $file['error'] ?? null,
            ];
        }
        return $out;
    }
}

require_once __DIR__.'/csp_helper.php';

if ( ! function_exists('user_cfg'))
{
    /**
     * 사용자 관련 환경값 (tbl_sys_cfg big_cfg = SYS_USER, 관리자 > 시스템 > 환경값 설정).
     * 표가 없는 설치 전이나 값이 없으면 기본값. 한 요청 안에서는 한 번만 읽는다.
     */
    function user_cfg(string $name, string $default = ''): string
    {
        static $values = null;

        if ($values === null) {
            $values = [];
            $CI =& get_instance();
            if (isset($CI->db) && $CI->db->table_exists('sys_cfg')) {
                $rows = $CI->db->select('sml_cfg, cfg_val')->where('big_cfg', 'SYS_USER')->get('sys_cfg')->result();
                foreach ($rows as $row) $values[$row->sml_cfg] = trim((string)$row->cfg_val);
            }
        }

        return ($values[$name] ?? '') !== '' ? $values[$name] : $default;
    }
}

if ( ! function_exists('signup_field_enabled'))
{
    /**
     * 가입 필드 사용 여부 (email, tel). 설정이 없으면 사용
     */
    function signup_field_enabled(string $field): bool
    {
        return user_cfg('SIGNUP_'.strtoupper($field).'_YN', 'Y') !== 'N';
    }
}

if ( ! function_exists('signup_approval_enabled'))
{
    /**
     * 가입 승인 사용 여부 (환경값 SYS_USER_APPROVE_YN). 설정이 없거나 비었으면 사용하지 않음
     */
    function signup_approval_enabled(): bool
    {
        return user_cfg('APPROVE_YN', 'N') === 'Y';
    }
}

if ( ! function_exists('is_approval_pending'))
{
    /**
     * 승인 전이라 로그인할 수 없는 회원인지. 비밀번호 로그인·자동 로그인·열린 세션이 모두 이 함수로 본다.
     * 승인을 쓰지 않으면 approve_yn 과 관계없이 false
     */
    function is_approval_pending($user): bool
    {
        return is_object($user) && ($user->approve_yn ?? 'Y') === 'N' && signup_approval_enabled();
    }
}

if ( ! function_exists('can_approve_signup'))
{
    /**
     * 가입을 승인할 수 있는 회원 등급: 시스템 관리자(USR000)·관리자(USR001). 메뉴 권한과 관계없다
     */
    function can_approve_signup($userCd): bool
    {
        return in_array($userCd, ['USR000', 'USR001'], true);
    }
}

if ( ! function_exists('web_auth_enabled'))
{
    /**
     * 사용자 페이지의 로그인을 쓰는 프로젝트인지 (.env WEB_AUTH_API). api_method_config 의 auth 와 같은 값이다
     */
    function web_auth_enabled(): bool
    {
        return filter_var(getenv('WEB_AUTH_API'), FILTER_VALIDATE_BOOLEAN);
    }
}

if ( ! function_exists('page_editor_mode'))
{
    /**
     * 시각 빌더를 여는 단계 (.env PAGE_EDITOR, docs/builder/v6-visual-builder.md 3-5): 'file' 개발자 단계, 'publish' 고객사 단계, '' 닫힘.
     * 모르는 값은 닫힘이고, 운영에서는 'file' 도 닫힌다. 게시한 값은 'publish' 일 때만 화면에 나온다
     */
    function page_editor_mode(): string
    {
        $mode = getenv('PAGE_EDITOR');
        if($mode === 'publish') return 'publish';
        return ENVIRONMENT !== 'production' && $mode === 'file' ? 'file' : '';
    }
}

if ( ! function_exists('find_id_enabled'))
{
    function find_id_enabled(): bool
    {
        return signup_field_enabled('tel');
    }
}

if ( ! function_exists('find_password_enabled'))
{
    function find_password_enabled(): bool
    {
        if(!signup_field_enabled('email')) return false;
        if(user_cfg('PASSWORD_FIND_MODE') !== 'reset' || password_reset_mail_ready()) return true;
        $CI =& get_instance();
        $CI->load->model('Model_User');
        return password_find_without_mail_allowed($CI->Model_User->uniqueKeyList);
    }
}

if ( ! function_exists('password_find_without_mail_allowed'))
{
    /**
     * 재설정 방식인데 메일을 보낼 수 없을 때 비밀번호 찾기를 열지 (2026-11-29 사용자 결정, v3.0 감사).
     * 회원 표에 id 말고도 고유 칸(email 등)이 있으면 열고, 일부를 가린 비밀번호를 보여 준다. 없으면 닫는다.
     * 재설정 토큰은 메일로만 보낸다
     */
    function password_find_without_mail_allowed(array $uniqueKeyList): bool
    {
        return count(array_diff($uniqueKeyList, ['id'])) > 0;
    }
}

if ( ! function_exists('password_reset_mail_ready'))
{
    /**
     * 재설정 링크를 메일로 보낼 수 있는지. 링크는 요청 Host 가 아니라 APP_URL 로만 만든다 (Host 조작 방지)
     */
    function password_reset_mail_ready(): bool
    {
        return (bool)getenv('MAIL_HOST') && (bool)getenv('APP_URL');
    }
}

if ( ! function_exists('web_find_enabled'))
{
    /**
     * 사용자 페이지의 아이디·비밀번호 찾기와 재설정을 여는지 (화면·API·링크가 함께 본다). 결과를 가입한 이메일로만 보내므로
     * 이메일을 가입에 쓰고 메일을 보낼 수 있을 때만 연다. 관리자 쪽(find_id_enabled·find_password_enabled·PASSWORD_FIND_MODE)과는 따로다
     */
    function web_find_enabled(): bool
    {
        return web_auth_enabled() && signup_field_enabled('email') && password_reset_mail_ready()
            && get_instance()->db->table_exists('password_reset');
    }
}

if ( ! function_exists('filter_auth_form'))
{
    /**
     * 가입 필드 설정에 맞춰 가입·찾기·내 정보 폼 항목을 고른다 (signup, find_id, find_password, myinfo).
     * 이메일을 쓰지 않으면 아이디 찾기는 이름·전화번호로 확인한다.
     */
    function filter_auth_form(array $items, string $form): array
    {
        $except = [];
        if (!signup_field_enabled('email') && $form !== 'find_id') $except[] = 'email';
        if (!signup_field_enabled('tel')) $except[] = 'tel';
        if ($form === 'find_id') $except[] = signup_field_enabled('email') ? 'name' : 'email';
        // 내 정보에서 회원이 스스로 바꿀 수 없는 칸. 폼 설정에 잘못 적어도 저장하지 않는다.
        // 이메일은 재설정 링크를 받는 주소라 바꾸면 계정을 가져갈 수 있다. 비밀번호는 현재 비밀번호를 확인하는 changePassword 로만 바꾼다
        if ($form === 'myinfo') array_push($except, 'user_id', 'user_cd', 'id', 'email', 'password', 'password_confirm', 'user_api_key',
            'approve_yn', 'withdraw_yn', 'withdraw_dt', 'del_yn', 'memo', 'created_id', 'created_dt', 'updated_id', 'updated_dt');

        return array_values(array_filter($items, function ($item) use ($except) {
            return !in_array($item['field'] ?? '', $except, true);
        }));
    }
}

if ( ! function_exists('is_admin_screen_grade'))
{
    /**
     * 관리자 화면에 들어갈 수 있는 등급인지 (admin_base_config 의 allowedUserCds). 사용자 페이지는 관리자 설정을 읽지 않으므로 그 파일을 따로 읽는다
     */
    function is_admin_screen_grade(string $userCd): bool
    {
        $CI =& get_instance();
        $name = 'extra/admin/admin_base_config';
        if ($CI->config->item($name) === null) {
            // CI 는 한 번 읽은 파일을 다시 읽지 않는다. 관리자 화면이 자기 설정을 읽기 전에 불러도, 읽은 뒤에 불러도 되게 읽은 표시를 남기지 않는다
            $loaded = $CI->config->is_loaded;
            $CI->config->is_loaded = [];
            $CI->config->load($name, true, true);
            $CI->config->is_loaded = $loaded;
        }
        $config = $CI->config->item($name) ?: [];
        return in_array($userCd, $config['platform_config']['allowedUserCds'] ?? ['USR000', 'USR001', 'USR002'], true);
    }
}

if ( ! function_exists('token_lifetime'))
{
    /**
     * 인증 토큰 유효 시간(초), 0 이면 만료 없음.
     * 시스템 환경값(tbl_sys_cfg SYS_USER_TOKEN_LIFETIME, 관리자 > 시스템 > 환경값 설정) → .env TOKEN_LIFETIME → 기본 12시간(43200).
     * 환경값이 비었거나 숫자가 아니면 다음 순서로 넘어간다. 한 요청 안에서는 한 번만 읽는다
     */
    function token_lifetime(): int
    {
        static $lifetime = null;
        if ($lifetime !== null) return $lifetime;

        $value = null;
        $CI =& get_instance();
        if (isset($CI->db)) {
            $row = $CI->db->select('cfg_val')->where('cmb_cfg', 'SYS_USER_TOKEN_LIFETIME')->get('sys_cfg')->row();
            $value = $row ? trim((string)$row->cfg_val) : null;
            if ($value !== null && $value !== '' && !ctype_digit($value)) {
                log_message('error', 'sys_cfg SYS_USER_TOKEN_LIFETIME is not a number: '.$value);
                $value = null;
            }
        }

        if ($value === null || $value === '') {
            $value = getenv('TOKEN_LIFETIME');
            if ($value === false || $value === '') $value = 43200;
        }

        return $lifetime = max(0, (int)$value);
    }
}

if ( ! function_exists('is_token_expired'))
{
    /**
     * 발급 시각(user_token.created_dt)부터 token_lifetime() 이 지났는지 (발급 후 고정 시간 방식)
     */
    function is_token_expired($createdDt): bool
    {
        $lifetime = token_lifetime();
        if ($lifetime === 0) return false;
        $issued = $createdDt ? strtotime((string)$createdDt) : false;
        if ($issued === false) return true;
        return $issued + $lifetime < time();
    }
}


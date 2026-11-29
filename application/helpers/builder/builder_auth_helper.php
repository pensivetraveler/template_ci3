<?php
function auth_char_map()
{
    return [
        0 => 'create',
        1 => 'read',
        2 => 'update',
        3 => 'delete',
        4 => 'export',
        5 => 'import',
    ];
}

function get_auth_value($mode, $auth, $default = true)
{
    $auth_map = auth_char_map();
    if(!in_array($mode, $auth_map)) return $default;
    $key = array_search($mode, $auth_map);
    return (int)substr($auth, $key, 1);
}

function is_auth_avaliable($mode, $auth, $default = true)
{
    $auth_map = auth_char_map();
    if(!in_array($mode, $auth_map)) return $default;
    $key = array_search($mode, $auth_map);
    return (int)substr($auth, $key,1) > 0;
}

function modify_auth_char($mode, $auth, $value)
{
    $auth_map = auth_char_map();
    if(!in_array($mode, $auth_map)) return $auth;
    $key = array_search($mode, $auth_map);
    $value = (string)$value;

    if($key === 0) {
        $prefix = '';
        $subfix = substr($auth, $key+1);
    }else if($key === strlen($auth) - 1) {
        $prefix = substr($auth, 0, $key);
        $subfix = '';
    }else {
        $prefix = substr($auth, 0, $key);
        $subfix = substr($auth, $key+1);
    }

    return $prefix.$value.$subfix;
}

/**
 * 권한 표(menuAuth·partnerAuth) 수정 요청을 저장할 값으로 바꾼다 (v3.0 감사).
 * - 받는 키: create·read·update·delete·export·import(0/1), is_show(0/1), scope_cd. menu_auth 직접 값 등 나머지는 버린다.
 * - 각 자리는 상한 $cap(메뉴 base_auth, 파트너는 파트너 등급 권한)을 넘지 못한다.
 * - 보임을 켜면 상한 그대로, 끄면 BASE_AUTH_CHAR.
 */
function build_menu_auth_update(array $dto, string $current, string $cap): array
{
    $out = [];
    $auth = $current;
    foreach (auth_char_map() as $i => $mode) {
        if(!array_key_exists($mode, $dto)) continue;
        $value = (string)$dto[$mode] === '1' && substr($cap, $i, 1) === '1' ? '1' : '0';
        $auth = modify_auth_char($mode, $auth, $value);
        $out['menu_auth'] = $auth;
    }
    if(array_key_exists('is_show', $dto)) {
        $show = (string)$dto['is_show'] === '1' ? 1 : 0;
        $out['is_show'] = $show;
        $out['menu_auth'] = $show ? $cap : BASE_AUTH_CHAR;
    }
    if(array_key_exists('scope_cd', $dto) && is_string($dto['scope_cd'])) $out['scope_cd'] = $dto['scope_cd'];
    return $out;
}

/**
 * 권한 문자열을 상한 안으로 자른다(자리마다 둘 다 1 일 때만 1). 부모 메뉴 값을 자식에 퍼뜨릴 때 쓴다
 */
function cap_menu_auth(string $auth, string $cap): string
{
    $out = '';
    foreach (array_keys(auth_char_map()) as $i) {
        $out .= substr($auth, $i, 1) === '1' && substr($cap, $i, 1) === '1' ? '1' : '0';
    }
    return $out;
}

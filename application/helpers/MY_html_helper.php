<?php
function get_site_title($site_name, $title_list = [])
{
    if(isset($title_list) && count($title_list) > 0){
        return implode(' < ', array_reverse($title_list)).' - '.$site_name;
    }else{
        return $site_name;
    }
}

function is_current_uri($nav_link, $params = [], $current_uri = '')
{
    if(!$current_uri) $current_uri = $_SERVER['PATH_INFO'] ?? '/';
    if(count($params) > 0) {
        $queries = array_reduce(explode('&', $_SERVER['QUERY_STRING'] ?? ''),
            function($carry, $item) {
                if(!is_empty($item)) {
                    $data = explode('=', $item, 2);
                    $carry[$data[0]] = $data[1] ?? '';
                }
                return $carry;
            }, []);
        // 쿼리에 없는 params(예: ?layout=side-menu 없이 진입)는 비교하지 않고, 있는 값만 일치해야 함
        return $current_uri === $nav_link && empty(array_diff_assoc(array_intersect_key($params, $queries), $queries));
    }else{
        return $current_uri === $nav_link;
    }
}

function add_stylesheet($list)
{
    foreach ($list as $item) {
        if(is_array($item)) {
            foreach ($item as $subitem) echo '<link type="text/css" rel="stylesheet" media="all" href="' . $subitem . '">'."\n";
        }else{
            echo '<link type="text/css" rel="stylesheet" media="all" href="' . $item . '">'."\n";
        }
    }
}

function add_javascript($list)
{
    foreach ($list as $item) {
        if(is_array($item)) {
            foreach ($item as $subitem) echo '<script type="text/javascript" src="' . $subitem . '"></script>'."\n";
        }else{
            echo '<script type="text/javascript" src="' . $item . '"></script>'."\n";
        }
    }
}

/**
 * 로컬 js/css 주소에 ?v=파일수정시각 추가 (배포 후 브라우저 캐시로 이전 파일이 쓰이는 것 방지)
 *
 * - 대상: base_url() 또는 '/'로 시작하는 같은 서버의 .js / .css 주소
 * - 외부 주소, 파일이 없는 주소, 이미 v= 쿼리가 있는 주소는 변경하지 않음
 *
 * @param string $html
 * @return string
 */
function add_asset_version(string $html): string
{
    $baseUrl = base_url();
    $basePath = (string)parse_url($baseUrl, PHP_URL_PATH);

    return preg_replace_callback(
        '/\b(src|href)\s*=\s*(["\'])([^"\'?#]+\.(?:js|css))(\?[^"\'#]*)?\2/i',
        function (array $matches) use ($baseUrl, $basePath): string {
            $url = $matches[3];
            $query = $matches[4] ?? '';

            if (preg_match('/[?&]v=/', $query)) return $matches[0];

            if (strpos($url, $baseUrl) === 0) {
                $path = substr($url, strlen($baseUrl));
            } elseif ($url[0] === '/' && strpos($url, '//') !== 0) {
                $path = $basePath !== '' && strpos($url, $basePath) === 0 ? substr($url, strlen($basePath)) : $url;
            } else {
                return $matches[0];
            }

            $file = FCPATH . ltrim(rawurldecode($path), '/');
            $mtime = is_file($file) ? filemtime($file) : false;
            if (!$mtime) return $matches[0];

            $query = ($query === '' ? '?' : $query . '&') . 'v=' . $mtime;

            return $matches[1] . '=' . $matches[2] . $url . $query . $matches[2];
        },
        $html
    ) ?? $html;
}

/**
 * Alert 띄우기
 */
if ( ! function_exists('alert')) {
    function alert($msg = '', $url = '')
    {
        if (empty($msg)) {
            $msg = lang('Incorrect Access');
        }
        echo '<meta http-equiv="content-type" content="text/html; charset=' . config_item('charset') . '">';
        echo '<script type="text/javascript"'.csp_nonce_attr().'>alert(' . js_string($msg) . ');';
        if (empty($url)) {
            echo 'history.go(-1);';
        }
        if ($url) {
            echo 'document.location.href=' . js_string($url) . ';';
        }
        echo '</script>';
        exit;
    }
}


/**
 * Alert 후 창 닫음
 */
if ( ! function_exists('alert_close')) {
    function alert_close($msg = '')
    {
        if (empty($msg)) {
            $msg = lang('Incorrect Access');
        }
        echo '<meta http-equiv="content-type" content="text/html; charset=' . config_item('charset') . '">';
        echo '<script type="text/javascript"'.csp_nonce_attr().'> alert(' . js_string($msg) . '); window.close(); </script>';
        exit;
    }
}


/**
 * Alert 후 부모창 새로고침 후 창 닫음
 */
if ( ! function_exists('alert_refresh_close')) {
    function alert_refresh_close($msg = '')
    {
        if (empty($msg)) {
            $msg = lang('Incorrect Access');
        }
        echo '<meta http-equiv="content-type" content="text/html; charset=' . config_item('charset') . '">';
        echo '<script type="text/javascript"'.csp_nonce_attr().'> alert(' . js_string($msg) . '); window.opener.location.reload();window.close(); </script>';
        exit;
    }
}

function get_redirect_script($link): string
{
    return "location.href='$link'";
}

function get_sample_img_src($width = 200, $height = 0, $option = []): string
{
    $src = "https://picsum.photos/$width";
    if($height > 0) $src .= "/$height";
    if(count($option) > 0) $src .= '?'.implode('&', $option);
    return $src;
}

function get_sample_img($width = 200, $height = 0, $option = [], $classname = ''): string
{
    $src = get_sample_img_src($width, $height, $option);
    if(is_array($classname)) $classname = implode(' ', $classname);
    return img($src, [ 'class' => $classname ]);
}

function convert_selector_to_html($selector, $wrap = true, $child_html = '')
{
    // 클래스 및 ID 패턴을 처리하는 정규식
    $regex = '/([.#])?([a-zA-Z0-9_-]+)/';

    // 속성 패턴을 처리하는 정규식 (예: [attr] 또는 [attr="value"])
    $attrRegex = '/\[([a-zA-Z0-9_-]+)(?:=\"([^\"]*)\")?\]/';

    // 태그 이름 추출 (태그가 명시되지 않으면 div로 기본 설정)
    preg_match('/^[a-zA-Z0-9]+/', $selector, $matches);
    $tagName = $matches ? $matches[0] : 'div';

    // 나머지 클래스, ID, 속성 추출
    preg_match_all($regex, $selector, $matches, PREG_SET_ORDER);
    preg_match_all($attrRegex, $selector, $attrMatches, PREG_SET_ORDER);

    $id = '';
    $class = [];
    $attributes = [];

    // 클래스와 ID 처리
    foreach ($matches as $match) {
        if ($match[1] == '#') {
            $id = $match[2]; // ID
        } elseif ($match[1] == '.') {
            $class[] = $match[2]; // 클래스
        }
    }

    // 속성 처리
    foreach ($attrMatches as $attrMatch) {
        $attrName = $attrMatch[1];
        $attrValue = isset($attrMatch[2]) ? $attrMatch[2] : null;
        $attributes[] = $attrValue ? "$attrName=\"$attrValue\"" : $attrName;
    }

    // HTML 조립
    $html = "<$tagName";

    if ($id) {
        $html .= " id=\"$id\"";
    }
    if ($class) {
        $html .= " class=\"" . implode(' ', $class) . "\"";
    }
    if ($attributes) {
        $html .= " " . implode(' ', $attributes);
    }

    if($wrap) {
        $html .= ">{$child_html}</$tagName>";
    }else{
        $html .= ">";
    }

    return $html;
}

function insert_html_inside_tag($parent_html, $child_html)
{
    // 정규식을 사용하여 태그의 닫는 부분을 찾는다
    $pattern = '/(<[^\/>]+>)(<\/[^>]+>)/';

    // 부모 태그의 닫는 태그 바로 앞에 자식 HTML을 삽입
    if (preg_match($pattern, $parent_html, $matches)) {
        return $matches[1] . $child_html . $matches[2];
    }

    // 태그 구조가 비정상적인 경우 그대로 반환
    return $parent_html;
}

function modify_html_attributes($html, $changes, $type) {
    foreach ($changes as $attribute => $newValue) {
        $pattern = '/(' . preg_quote($attribute) . '=")(.*?)(")/';

        if ($type === 'replace') {
            // Replace the entire attribute value
            $html = preg_replace($pattern, '$1' . $newValue . '$3', $html);
        } elseif ($type === 'append') {
            // Append the new value to the existing one
            $html = preg_replace_callback($pattern, function($matches) use ($newValue) {
                return $matches[1] . $matches[2] . ' ' . $newValue . $matches[3];
            }, $html);
        }
    }
    return $html;
}

function get_help_block_html($data = []) {
    if(empty($data)) return '';

    $selector = $data['tag']??'span';

    // attr: 값의 따옴표·점·# 이 선택자 문법으로 읽히지 않게 선택자에 넣지 않고 여는 태그에 바로 붙인다
    $attr = '';
    if(!is_empty($data, 'attr')) {
        foreach ($data['attr'] as $key => $val) {
            if($key === 'id' || $key === 'class') continue;
            $attr .= ' '.$key.(strlen((string)$val) ? '="'.html_escape($val, FALSE).'"' : '');
        }

        // id
        $id = '';
        if(!is_empty($data['attr'], 'id')) $id = '#'.$data['attr']['id'];

        // class
        $class = implode('.', array_merge([
            'fs-xsmall', 'd-block', 'mt-3', 'help-block', 'text-secondary'
        ], explode(' ', $data['attr']['class']??'')));
        if($class) $class = '.'.$class;

        $selector = $selector.$id.$class;
    }

    // text 는 개발자가 적은 HTML 그대로 낸다
    $html = convert_selector_to_html($selector, true, $data['text']);
    return substr_replace($html, $attr, strpos($html, '>'), 0);
}

if ( ! function_exists('escstr'))
{
    function escstr($str): string
    {
        $str=str_replace("\r\n","",$str);
        return trim($str);
    }
}

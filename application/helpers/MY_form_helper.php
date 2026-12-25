<?php
if ( ! function_exists('form_mode_name'))
{
    /**
     * 칸 규칙 mode 를 데이터 동작 말로: add → create, edit → update (그 밖의 값은 그대로).
     * v4 리소스 로더가 설정의 required_mod·view_mod 를 새 말로 바꿔 넣으므로(Resource_loader::LEGACY_MODES),
     * 아직 add·edit 를 쓰는 쪽(요청 _mode·화면 메서드 이름)과 견줄 때 양쪽을 이 함수로 맞춘다 (componentization-review.md 5-5)
     */
    function form_mode_name($mode): string
    {
        $mode = trim((string)$mode);
        $legacy = ['add' => 'create', 'edit' => 'update'];
        return $legacy[$mode] ?? $mode;
    }
}

if ( ! function_exists('validation_errors_array'))
{
    /**
     * Validation Error Array
     *
     * @return	array
     */
    function validation_errors_array()
    {
        if (FALSE === ($OBJ =& _get_validation_object()))
        {
            return '';
        }

        return $OBJ->error_array();
    }
}

if ( ! function_exists('form_custom'))
{
    /**
     * Custom Input Field
     *
     * @param	mixed
     * @param	string
     * @return	string
     */
    function form_custom($data, $value): string
    {
        return '';
    }
}

if ( ! function_exists('form_options_by_field'))
{
    /**
     * form_options_by_field
     * @param string $field
     * @return array
     */
    function form_options_by_field(string $field = 'default'): array
    {
        $CI =& get_instance();
        $options = $CI->config->get(implode('.', ['options', $field]), [], false);
        if($field === 'blank') return [];
        return is_empty($options) ? form_options_by_field() : $options;
    }
}

if ( ! function_exists('get_lang_options'))
{
    /** 이름이 언어 파일에 있는 선택지 [값 => lang("{$prefix}_{값}")] (option_type 'custom') */
    function get_lang_options(string $prefix, array $values): array
    {
        $options = [];
        foreach ($values as $value) $options[$value] = lang("{$prefix}_{$value}");
        return $options;
    }
}

if ( ! function_exists('get_field_option_data'))
{
    /**
     * get_field_option_data
     * @param string $field
     * @param $key
     * @param $value
     * @return mixed
     */
    function get_field_option_data(string $field = 'default', $key = null, $value = null): mixed
    {
        $CI =& get_instance();
        $options = $CI->config->get(implode('.', ['options', $field]), [], false);

        if($key) {
            return array_key_exists($key, $options)?$options[$key]:null;
        }

        if($value) {
            return array_search($value, $options);
        }

        return null;
    }
}

if ( ! function_exists('get_group_field_name'))
{
    function get_group_field_name($group_attr, $group_name, $field_name, $index = 0): string
    {
        $list = [];
        if ($group_attr['envelope_name']) {
            $list[] = $group_name;
            if ($group_attr['group_repeater']) $list[] = $index;
            $list[] = $field_name;
        } else {
            $list[] = $field_name;
            if ($group_attr['group_repeater']) $list[] = $index;
        }
        return array_to_brackets($list);
    }
}

if ( ! function_exists('replace_field_name_index'))
{
    function replace_field_name_index($original, $group_attr, $group_name, $field_name, $index = 0): string
    {
        if ($group_attr['envelope_name']) {
            $regex = "/({$group_name}\\[)\\d+(\\]\\[{$field_name}\\])/";
            return preg_replace($regex, "$1$index$2", $original);
        } else {
            $regex = "/({$group_name}\\[)\\d+(\\])/";
            return preg_replace($regex, "$1$index$2", $original);
        }
    }
}

if ( ! function_exists('get_group_field_id'))
{
    /** @param string $prefix 칸 id 접두: '{widget id}-' */
    function get_group_field_id($group_attr, $group_name, $field_name, $index = 0, string $prefix = ''): string
    {
        $list = [];
        if ($group_attr['envelope_name']) {
            $list[] = $group_name;
            if ($group_attr['group_repeater']) $list[] = $index;
            $list[] = $field_name;
        } else {
            $list[] = $field_name;
            if ($group_attr['group_repeater']) $list[] = $index;
        }

        return get_form_item_id(array_to_hyphens($list), $prefix);
    }
}

if ( ! function_exists('replace_field_id_index'))
{
    function replace_field_id_index($original, $group_attr, $group_name, $field_name, $index = 0): string
    {
        if ($group_attr['envelope_name']) {
            $regex = "/(-{$group_name}-)\\d+(-{$field_name})/";
            return preg_replace($regex, "$1$index$2", $original);
        } else {
            $regex = "/(-{$field_name}-)\\d+/";
            return preg_replace($regex, "$1$index", $original);
        }
    }
}

if ( ! function_exists('get_starred_id'))
{
    function get_starred_id($id): string
    {
        $len = mb_strlen($id);
        if ($len <= 2) return str_repeat('*', $len);
        return mb_substr($id, 0, 2) . str_repeat('*', $len - 2);
    }
}

if ( ! function_exists('get_starred_password'))
{
    function get_starred_password($password): string
    {
        $len = mb_strlen($password);
        if ($len <= 2) return str_repeat('*', $len);
        return mb_substr($password, 0, 2) . str_repeat('*', $len - 2);
    }
}

if (!function_exists('generate_uuid_v4')) {
    function generate_uuid_v4(): string
    {
        if (\PHP_VERSION_ID >= 70000) {
            $data = random_bytes(16);
        } else {
            $data = openssl_random_pseudo_bytes(16, $strong);

            if ($data === false || $strong !== true) {
                throw new Exception('Unable to generate secure random bytes.');
            }
        }

        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf(
            '%s%s-%s-%s-%s-%s%s%s',
            str_split(bin2hex($data), 4)
        );
    }
}

if (!function_exists('generate_api_key')) {
    function generate_api_key($length = 32): string
    {
        return bin2hex(random_bytes($length / 2));
    }
}

/**
 * CI3 원본은 value 만 이스케이프해, 라벨·placeholder·data-* 값에 " 가 있으면 속성이 끊기고 뒤 글자가 속성으로 끼어든다 (빌더-282).
 * 모든 속성 값을 이스케이프한다. 이미 이스케이프된 값(&amp; &quot;)은 그대로 둔다 (두 번째 인자 FALSE). 나머지 동작은 CI3 3.1 원본과 같다.
 * 시스템 form_helper 보다 먼저 불러와지므로 form_input·form_label 등이 모두 이 정의를 쓴다.
 */
if ( ! function_exists('_parse_form_attributes'))
{
    function _parse_form_attributes($attributes, $default)
    {
        if (is_array($attributes)) {
            foreach ($default as $key => $val) {
                if (isset($attributes[$key])) {
                    $default[$key] = $attributes[$key];
                    unset($attributes[$key]);
                }
            }
            if (count($attributes) > 0) $default = array_merge($default, $attributes);
        }

        $att = '';
        foreach ($default as $key => $val) {
            if ($key === 'name' && ! strlen($default['name'])) continue;
            // value 는 원본처럼 늘 이스케이프한다 (입력 값 '&amp;' 도 글자 그대로 보이게)
            $att .= $key.'="'.html_escape($val, $key === 'value').'" ';
        }

        return $att;
    }
}

if ( ! function_exists('_attributes_to_string'))
{
    function _attributes_to_string($attributes)
    {
        if (empty($attributes)) return '';
        if (is_object($attributes)) $attributes = (array) $attributes;
        if (is_string($attributes)) return ' '.$attributes;
        if ( ! is_array($attributes)) return FALSE;

        $atts = '';
        foreach ($attributes as $key => $val) {
            $atts .= ' '.$key.'="'.html_escape($val, FALSE).'"';
        }

        return $atts;
    }
}

/**
 * CI3 form_dropdown 은 option value 만 이스케이프하고 보이는 글자(·optgroup 이름)는 그대로 낸다.
 * 선택지는 DB 값(회원 이름·회사명·코드명 등)에서 오므로 글자도 이스케이프한다 (v3.0 감사 영역 4, 저장형 XSS).
 * 시스템 form_helper 보다 먼저 불러와지므로 이 정의가 쓰인다. 나머지 동작은 CI3 3.1 원본과 같다.
 */
if ( ! function_exists('form_dropdown'))
{
    function form_dropdown($data = '', $options = array(), $selected = array(), $extra = '')
    {
        $defaults = array();

        if (is_array($data)) {
            if (isset($data['selected'])) {
                $selected = $data['selected'];
                unset($data['selected']);
            }
            if (isset($data['options'])) {
                $options = $data['options'];
                unset($data['options']);
            }
        } else {
            $defaults = array('name' => $data);
        }

        is_array($selected) OR $selected = array($selected);
        is_array($options) OR $options = array($options);

        if (empty($selected)) {
            if (is_array($data)) {
                if (isset($data['name'], $_POST[$data['name']])) $selected = array($_POST[$data['name']]);
            } elseif (isset($_POST[$data])) {
                $selected = array($_POST[$data]);
            }
        }

        $extra = _attributes_to_string($extra);
        $multiple = (count($selected) > 1 && stripos($extra, 'multiple') === FALSE) ? ' multiple="multiple"' : '';
        $form = '<select '.rtrim(_parse_form_attributes($data, $defaults)).$extra.$multiple.">\n";

        foreach ($options as $key => $val) {
            $key = (string) $key;
            if (is_array($val)) {
                if (empty($val)) continue;
                $form .= '<optgroup label="'.html_escape($key)."\">\n";
                foreach ($val as $optgroup_key => $optgroup_val) {
                    $sel = in_array($optgroup_key, $selected) ? ' selected="selected"' : '';
                    $form .= '<option value="'.html_escape($optgroup_key).'"'.$sel.'>'
                        .html_escape((string) $optgroup_val)."</option>\n";
                }
                $form .= "</optgroup>\n";
            } else {
                $form .= '<option value="'.html_escape($key).'"'
                    .(in_array($key, $selected) ? ' selected="selected"' : '').'>'
                    .html_escape((string) $val)."</option>\n";
            }
        }

        return $form."</select>\n";
    }
}

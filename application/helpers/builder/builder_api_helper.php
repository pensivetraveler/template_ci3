<?php
if ( ! function_exists('reformat_get_data'))
{
    function reformat_get_data($data, $exceptValidateKeys): array
    {
        $return = [];

        if(array_key_exists('render', $data)) {
            $return['render'] = $data['render'];
            unset($data['render']);
        }

        foreach ($data as $field=>$value) {
            if(in_array($field, $exceptValidateKeys)) continue;
            // '0'은 유효한 조건값이므로 빈 값만 건너뜀 (예: ?depth=0)
            if($value === null || $value === '' || $value === []) continue;
            $return['where'][$field] = $value;
        }

        if(array_key_exists('filters', $data)) {
            $filters = $data['filters'];

            if(!empty($filters)) {
                foreach ($filters as $type => $filter) {
                    switch ($type) {
                        case 'where' :
                            foreach ($filter as $field=>$value) {
                                if(is_null($value) || $value === '' || $value === '*') continue;
                                $return['filter']['where'][$field] = $value;
                            }
                            break;
                        case 'whereIn' :
                            foreach ($filter as $field=>$value) {
                                if(empty($value)) continue;
                                $return['filter']['whereIn'][$field] = $value;
                            }
                            break;
                        case 'like' :
                            foreach ($filter as $item) {
                                if(!is_empty($item, 'value')) {
                                    $return['filter']['like'][] = [
                                        'field' => $item['field']??'',
                                        'value' => $item['value'],
                                    ];
                                }
                            }
                            break;
                        case 'date' :
                            if(isset($filter['date_range'])) {
                                // 날짜를 직접 입력하지 않았을 때만 프리셋 적용
                                if(is_empty($filter, 'start_date') && is_empty($filter, 'end_date') && is_empty($filter, 'on_date')) {
                                    switch ($filter['date_range']) {
                                        case 'today' :
                                            $filter['on_date'] = date('Y-m-d');
                                            break;
                                        case 'yesterday' :
                                            $filter['on_date'] = date('Y-m-d', strtotime('-1 day'));
                                            break;
                                        case 'last7days' :
                                            $filter['start_date'] = date('Y-m-d', strtotime('-6 days'));
                                            $filter['end_date'] = date('Y-m-d');
                                            break;
                                        case 'last30days' :
                                            $filter['start_date'] = date('Y-m-d', strtotime('-29 days'));
                                            $filter['end_date'] = date('Y-m-d');
                                            break;
                                        case 'currentMonth' :
                                            $filter['start_date'] = date('Y-m-').'01';
                                            $filter['end_date'] = date('Y-m-').date('t');
                                            break;
                                        case 'lastMonth' :
                                            $filter['start_date'] = date('Y-m-', strtotime('-1 Month')).'01';
                                            $filter['end_date'] = date('Y-m-', strtotime('-1 Month')).date('t', strtotime('-1 Month'));
                                            break;
                                        case 'thisYear' :
                                            $filter['start_date'] = date('Y').'-01-01';
                                            $filter['end_date'] = date('Y').'-12-31';
                                            break;
                                        case 'lastYear' :
                                            $filter['start_date'] = date('Y', strtotime('-1 Year')).'-01-01';
                                            $filter['end_date'] = date('Y', strtotime('-1 Year')).'-12-31';
                                            break;
                                    }
                                }
                                unset($filter['date_range']);
                            }

                            foreach ($filter as $field=>$value) {
                                if(!$value) continue;
                                $return['filter']['date'][$field] = $value;
                            }
                            break;
                    }
                }
            }
        }else{
            $return['filter'] = [];
        }

        if(array_key_exists('format', $data)) {
            if($data['format'] === 'datatable') {
                if(!empty($data['searchWord']) && !empty($data['searchCategory'])) {
                    // setFilterLike() 는 {field, value} 목록을 기대함
                    $return['filter']['like'][] = [
                        'field' => $data['searchCategory'],
                        'value' => $data['searchWord'],
                    ];
                }
            }
        }

        $return['select'] = reformat_request_select($data['select'] ?? []);

        return $return;
    }
}

if ( ! function_exists('reformat_request_select'))
{
    /**
     * 요청 파라미터로 받은 select 를 단순 컬럼명만 남기도록 정리한다.
     * MY_Model::select() 는 "식 as 별칭" 형태를 이스케이프 없이 쿼리에 넣으므로,
     * 클라이언트 값에서 함수·서브쿼리·별칭·테이블 접두어를 허용하면 SQL 인젝션이 된다.
     * 식이 필요한 select 는 컨트롤러/모델 코드에서 직접 지정한다.
     */
    function reformat_request_select($select): array
    {
        if(is_string($select)) $select = explode(',', $select);
        if(!is_array($select)) return [];

        $columns = [];
        foreach ($select as $column) {
            if(!is_string($column)) continue;
            $column = trim($column);
            if(preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) $columns[] = $column;
        }

        return array_values(array_unique($columns));
    }
}

if ( ! function_exists('create_html_purifier_config'))
{
    function create_html_purifier_config(): HTMLPurifier_Config
    {
        if(!class_exists('HTMLPurifier')) {
            $auto = FCPATH.'vendor/ezyang/htmlpurifier/library/HTMLPurifier.auto.php';
            if(is_file($auto)) require_once $auto;
        }
        if(!class_exists('HTMLPurifier')) {
            throw new RuntimeException('HTMLPurifier is required to save rich text (composer require ezyang/htmlpurifier).');
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        return $config;
    }
}

if ( ! function_exists('sanitize_rich_html'))
{
    /**
     * 에디터(quill) HTML 을 허용 태그·속성만 남겨 정화한다 (화면에 HTML 로 그대로 출력되므로 저장형 XSS 방지).
     * HTMLPurifier(composer ezyang/htmlpurifier)가 필요하다. 없으면 예외 — 정화 없이 저장하지 않는다.
     */
    function sanitize_rich_html(string $html): string
    {
        static $purifier = null;

        if($purifier === null) {
            $config = create_html_purifier_config();
            // quill 이 만드는 마크업: 서식·목록·제목·인용·코드·링크·이미지, 정렬·들여쓰기·글꼴·크기는 class(ql-*), 색은 style
            $config->set('HTML.Allowed', implode(',', [
                'p[class]', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup',
                'span[class|style]', 'a[href|target|rel]', 'ul[class]', 'ol[class]', 'li[class]',
                'h1[class]', 'h2[class]', 'h3[class]', 'h4[class]', 'h5[class]', 'h6[class]',
                'blockquote[class]', 'pre[class]', 'code', 'img[src|alt|width|height]',
            ]));
            $config->set('Attr.AllowedFrameTargets', ['_blank']);
            $config->set('Attr.EnableID', false);
            $config->set('CSS.AllowedProperties', ['color', 'background-color', 'text-align']);
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'data' => true]);
            $purifier = new HTMLPurifier($config);
        }

        return $purifier->purify($html);
    }
}

if ( ! function_exists('sanitize_member_html'))
{
    /**
     * 회원이 쓴 글의 정화 (docs/builder/components.md 7-19). sanitize_rich_html() 보다 좁다:
     *  - class 는 quill 이 만드는 서식 이름만. 테마 클래스(position-fixed·vh-100·stretched-link)로 화면을 덮거나 버튼을 흉내 내지 못하게
     *  - style 과 이미지는 없다. 이미지는 보는 사람을 추적하는 데 쓰이고, 붙여 넣은 data: 이미지는 본문을 부풀린다 → 첨부로 올린다
     *  - 모든 링크에 rel="nofollow ugc noopener". 제목은 h2~h4 (h1 은 화면 제목)
     */
    function sanitize_member_html(string $html): string
    {
        static $purifier = null;

        if($purifier === null) {
            $config = create_html_purifier_config();
            $config->set('HTML.Allowed', implode(',', [
                'p[class]', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup', 'span[class]', 'a[href]',
                'ul', 'ol', 'li[class]', 'h2[class]', 'h3[class]', 'h4[class]', 'blockquote[class]', 'pre[class]', 'code',
            ]));
            $classes = ['ql-syntax', 'ql-direction-rtl', 'ql-align-center', 'ql-align-right', 'ql-align-justify', 'ql-size-small', 'ql-size-large', 'ql-size-huge', 'ql-font-serif', 'ql-font-monospace'];
            for($i = 1; $i <= 8; $i++) $classes[] = "ql-indent-{$i}";
            $config->set('Attr.AllowedClasses', $classes);
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
            $purifier = new HTMLPurifier($config);
        }

        // 붙여 넣은 h1 은 글자만 남기지 않고 한 단계 낮춘다
        $html = preg_replace('~<(/?)h1(?=[\s/>])~i', '<$1h2', $html);
        // 정화한 결과의 a 에는 href 만 있고, 글자와 속성 값의 < 는 모두 &lt; 다
        return str_replace('<a href=', '<a rel="nofollow ugc noopener" href=', $purifier->purify($html));
    }
}

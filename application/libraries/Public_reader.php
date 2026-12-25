<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 공개 데이터를 읽는 하나뿐인 길 (docs/builder/v5-web-pages.md 2-5). 화면(서버)이 부르고, 이것을 여는 JSON API 는 없다.
 *
 *   $this->load->library('public_reader', null, 'publicReader');
 *   $list = $this->publicReader->getList('articles', $this->input->get() ?: [], $settings['limit'] ?? null);
 *   $row  = $this->publicReader->getRecord('articles', $key);   // 없거나 닫힌 행이면 null → 부르는 쪽이 404
 *
 * - 리소스의 public 섹션(public_{이름}_config)에 적은 것만 나간다. 섹션이 없거나 틀리면 그 리소스는 닫혀 있다
 * - has 를 적은 섹션은 딸린 공개 행이 있는 행만 나온다(상품이 있는 분류)
 * - access 를 적은 섹션은 그 칸의 값(누가 읽나)으로도 거른다. 회원에게 여는 행은 화면이 setMember(true) 를 부른 때만 나온다
 * - 모델은 표 이름·칸 목록·식별자를 아는 데만 쓴다. 모델의 조회 함수를 부르지 않아 조인·훅이 칸을 더할 수 없고,
 *   모델이 조회 함수에서 더하던 조건도 붙지 않는다 → 필요한 조건은 where 에 적는다. 삭제·미사용 행은 늘 뺀다
 * - SQL 을 직접 만든다. 모두 같이 쓰는 쿼리 빌더에 남아 있던 select·where 가 섞이지 않게
 * - 값은 이스케이프·정화하지 않은 원래 값이다. 화면이 이스케이프한다
 */
class Public_reader
{
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_SEARCH_LENGTH = 100;

    /** access 칸의 값: 누구나 / 로그인한 회원. 그 밖의 값('none', 빈 값, 모르는 값)은 닫힌 것이다 */
    public const ACCESS_PUBLIC = 'public';
    public const ACCESS_MEMBER = 'member';

    /** @var CI_Controller */
    protected $CI;

    /** @var array [설정 키 => [section, model]|null] */
    private array $resources = [];

    private bool $isMember = false;

    /** @var array|null 설정 대신 읽을 public 섹션 [설정 키 => 섹션] (setSections) */
    private ?array $sections = null;

    public function __construct()
    {
        $this->CI =& get_instance();
    }

    /** 읽는 사람이 로그인한 회원인지. 부르지 않으면 비로그인으로 본다(사이트맵) */
    public function setMember(bool $isMember): void
    {
        $this->isMember = $isMember;
    }

    /**
     * 다른 플랫폼에서 읽을 때 그 플랫폼의 public 섹션을 준다(시각 빌더는 관리자 화면에서 사용자 페이지의 자료를 본다). 조건과 검사는 같다
     * @param array $sections [리소스 이름 => 섹션]
     */
    public function setSections(array $sections): void
    {
        $this->sections = [];
        foreach ($sections as $name => $section) $this->sections[$this->CI->resourceLoader->entityConfigName('public', (string)$name)] = $section;
        $this->resources = [];
    }

    /**
     * 공개 행의 한 쪽. 공개하지 않은 리소스면 null.
     * @param array $request 방문자가 고르는 것: page(쪽 번호), search(검색어), sort(설정에 적은 정렬 이름). 나머지 키와 틀린 값은 쓰지 않는다
     * @param int|null $limit 부르는 화면이 줄일 때만. 설정의 limit 을 넘지 못한다. 요청 값을 넣지 않는다
     * @param array $filter [fields 의 칸 => 값]. 값의 모양이 틀리면 맞는 행이 없다 (parseFilter)
     * @param string[]|null $only fields 가운데 읽을 칸. 쓰지 않는 본문까지 줄마다 읽지 않게
     * @return array|null {rows, total, page, pages, limit, search, sort} — page 가 pages 보다 크면 rows 는 빈다
     */
    public function getList(string $resource, array $request = [], ?int $limit = null, array $filter = [], ?array $only = null): ?array
    {
        $source = $this->getSource($resource);
        if($source === null) return null;
        [$section, $model] = $source;

        [$where, $binds] = $this->getConditions($section, $model);
        foreach ($filter as $field => $value) {
            $value = $this->parseFilter($resource, (string)$field, $value);
            $where .= $value === null ? ' AND 1 = 0' : ' AND '.$this->column($model, $field).' = ?';
            if($value !== null) $binds[] = $value;
        }
        if($only !== null) $section['fields'] = array_values(array_intersect($section['fields'], $only));
        $search = count($section['search'] ?? []) ? self::parseSearch($request['search'] ?? null) : '';
        if($search !== '') {
            $likes = [];
            foreach ($section['search'] as $field) {
                $likes[] = $this->column($model, $field)." LIKE ? ESCAPE '!'";
                $binds[] = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            }
            $where .= ' AND ('.implode(' OR ', $likes).')';
        }

        $max = $section['limit'] ?? self::DEFAULT_LIMIT;
        $limit = $limit === null ? $max : max(1, min($limit, $max));
        $page = self::parsePage($request['page'] ?? null);
        $table = $this->table($model);

        $total = (int)$this->query("SELECT COUNT(*) AS cnt FROM {$table} WHERE {$where}", $binds)[0]['cnt'];
        $pages = (int)ceil($total / $limit);
        [$sort, $orderBy] = $this->getOrder($section, $model, $request['sort'] ?? null);

        $rows = [];
        // 끝을 넘은 쪽은 조회하지 않는다 (매우 큰 OFFSET)
        if($page <= $pages) {
            $rows = $this->query("SELECT {$this->getSelect($section, $model)} FROM {$table} WHERE {$where}{$orderBy} LIMIT ".(($page - 1) * $limit).", {$limit}", $binds);
        }

        return [
            'rows' => $this->toRows($rows, $section, $model),
            'total' => $total, 'page' => $page, 'pages' => $pages, 'limit' => $limit,
            'search' => $search, 'sort' => $sort,
        ];
    }

    /** 목록을 거를 값. fields 밖의 칸이거나(닫힌 칸의 값을 알아낼 수 있다) 모양이 틀리면 null */
    public function parseFilter(string $resource, string $field, $value): ?string
    {
        $source = $this->getSource($resource);
        if($source === null || !in_array($field, $source[0]['fields'], true)) return null;
        return self::parseKey($value, in_array($field, $source[1]->intList, true));
    }

    /** 공개 행 하나 [칸 => 값]. 목록과 같은 조건으로 찾는다. 없는 행·닫힌 행·틀린 키·공개하지 않은 리소스는 모두 null */
    public function getRecord(string $resource, $key): ?array
    {
        return $this->getRecords($resource, [$key])[0] ?? null;
    }

    /**
     * 키를 아는 공개 행 여럿(장바구니). getRecord() 와 같은 조건이고 조회는 한 번이다. 보이지 않는 것은 빠지고 순서는 정해지지 않는다
     * @param string[]|null $only fields 가운데 읽을 칸 (getList 와 같음)
     */
    public function getRecords(string $resource, array $keys, ?array $only = null): array
    {
        $source = $this->getSource($resource);
        if($source === null) return [];
        [$section, $model] = $source;

        $isInt = in_array($model->identifier, $model->intList, true);
        $keys = array_values(array_filter(array_map(function ($key) use ($isInt): ?string { return self::parseKey($key, $isInt); }, $keys), 'is_string'));
        if(!count($keys)) return [];
        if($only !== null) $section['fields'] = array_values(array_intersect($section['fields'], $only));

        [$where, $binds] = $this->getConditions($section, $model);
        $rows = $this->query("SELECT {$this->getSelect($section, $model)} FROM {$this->table($model)} WHERE {$where} AND {$this->column($model, $model->identifier)} IN (".implode(', ', array_fill(0, count($keys), '?')).')', array_merge($binds, $keys));
        return $this->toRows($rows, $section, $model);
    }

    /**
     * 공개 행에 달린 파일 [['file_id', 'name'], …]. 행이 없거나 닫혔거나, 섹션에 files 가 없으면 null.
     * 이름은 cleanFileName() 을 거친 것이고 저장 경로는 내지 않는다
     */
    public function getFiles(string $resource, $key): ?array
    {
        if(empty($this->getSource($resource)[0]['files']) || $this->getRecord($resource, $key) === null) return null;
        return array_map(function (array $file): array {
            return ['file_id' => (string)$file['file_id'], 'name' => self::cleanFileName($file['client_name'])];
        }, $this->findFiles($resource, $key));
    }

    /**
     * 공개 행에 달린 파일 하나 {name, path}. 행이 지금 공개인지, 그 행에 달린 파일인지를 한 조회로 본다. 아니면 모두 null.
     * path 는 저장 위치다 — 서버가 파일을 읽는 데만 쓰고 화면·헤더에 내지 않는다
     */
    public function getFile(string $resource, $key, $fileId): ?array
    {
        $fileId = self::parseKey($fileId, true);
        $file = $fileId === null ? null : $this->findFiles($resource, $key, $fileId)[0] ?? null;
        return $file === null ? null : ['name' => self::cleanFileName($file['client_name']), 'path' => (string)$file['full_path']];
    }

    private function findFiles(string $resource, $key, ?string $fileId = null): array
    {
        $source = $this->getSource($resource);
        if($source === null || empty($source[0]['files'])) return [];
        [$section, $model] = $source;
        $key = self::parseKey($key, in_array($model->identifier, $model->intList, true));
        if($key === null) return [];

        $link = $this->loadModel($section['files']['model']);
        $linkKey = $this->column($link, $section['files']['key']);
        $linkFile = $this->column($link, 'file_id');
        $file = $this->CI->db->escape_identifiers($this->CI->db->dbprefix('file'));
        [$where, $binds] = $this->getConditions($section, $model);
        $binds[] = $key;
        if($fileId !== null) $binds[] = $fileId;
        // 관리자 화면과 같은 순서: 순서가 없는 예전 첨부는 뒤에
        $order = in_array('sort_order', $link->getRequestColumnList(), true) ? "COALESCE({$this->column($link, 'sort_order')}, 65535), " : '';
        return $this->query("SELECT {$file}.file_id, {$file}.client_name, {$file}.full_path FROM {$this->table($model)}"
            ." JOIN {$this->table($link)} ON {$linkKey} = {$this->column($model, $model->identifier)} JOIN {$file} ON {$file}.file_id = {$linkFile}"
            ." WHERE {$where} AND {$this->column($model, $model->identifier)} = ?".($fileId === null ? '' : " AND {$linkFile} = ?")
            ." ORDER BY {$order}{$linkFile}", $binds);
    }

    /** 올린 사람이 보낸 파일 이름에서 경로·제어 문자·글자 방향을 뒤집는 문자를 뺀다. 남는 것이 없으면 'download' */
    public static function cleanFileName($name): string
    {
        $name = is_string($name) && mb_check_encoding($name, 'UTF-8') ? $name : '';
        $name = preg_replace('~^.*[/\\\\]|[\p{Cc}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2066}-\x{2069}]~su', '', $name);
        $name = trim(str_replace('"', '', $name), " .");
        return $name === '' ? 'download' : $name;
    }

    /**
     * 공개 행의 키(식별자)만, 큰 키부터 $max 개까지 (사이트맵). 목록과 같은 조건이고 조회는 한 번이다.
     * 공개하지 않은 리소스거나 식별자가 fields 에 없으면 null
     * @return string[]|null
     */
    public function getKeys(string $resource, int $max): ?array
    {
        $source = $this->getSource($resource);
        if($source === null) return null;
        [$section, $model] = $source;
        if(!in_array($model->identifier, $section['fields'], true)) return null;

        [$where, $binds] = $this->getConditions($section, $model);
        $column = $this->column($model, $model->identifier);
        $rows = $this->query("SELECT {$column} AS record_key FROM {$this->table($model)} WHERE {$where} ORDER BY {$column} DESC LIMIT ".max(0, $max), $binds);
        // getRecord() 가 받지 않는 키는 열리지 않는다
        $isInt = in_array($model->identifier, $model->intList, true);
        return array_values(array_filter(array_column($rows, 'record_key'), function ($key) use ($isInt): bool { return self::parseKey($key, $isInt) !== null; }));
    }

    /* --------------------------------------------------------------- */
    /* 요청 값                                                           */
    /* --------------------------------------------------------------- */

    /** 1 부터. 숫자가 아니거나 0·음수·배열이면 1. 자릿수가 넘치면 끝을 넘은 쪽으로 본다 */
    public static function parsePage($value): int
    {
        if(is_int($value)) $value = (string)$value;
        if(!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value)) return 1;
        return strlen($value) > 9 ? 999999999 : (int)$value;
    }

    /** 앞뒤 공백·제어 문자를 뺀 검색어. 배열·깨진 글자는 '' (검색하지 않음) */
    public static function parseSearch($value): string
    {
        if(!is_string($value) || !mb_check_encoding($value, 'UTF-8')) return '';
        return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value)), 0, self::MAX_SEARCH_LENGTH, 'UTF-8');
    }

    /** 숫자 식별자는 한 가지 모양만 받는다 — DB 는 '12abc'·'012' 도 12 로 읽는다. 틀리면 null */
    public static function parseKey($value, bool $isInt): ?string
    {
        if(is_int($value)) $value = (string)$value;
        if(!is_string($value)) return null;
        if($isInt) return preg_match('/^[1-9][0-9]{0,18}$/D', $value) ? $value : null;
        return $value !== '' && strlen($value) <= 255 && mb_check_encoding($value, 'UTF-8') ? $value : null;
    }

    /* --------------------------------------------------------------- */
    /* SQL                                                              */
    /* --------------------------------------------------------------- */

    private function table(Model_Common $model): string
    {
        return $this->CI->db->escape_identifiers($this->CI->db->dbprefix($model->table));
    }

    private function column(Model_Common $model, string $field): string
    {
        return $this->table($model).'.'.$this->CI->db->escape_identifiers($field);
    }

    private function getSelect(array $section, Model_Common $model): string
    {
        return implode(', ', array_map(function ($field) use ($model) { return $this->column($model, $field); }, $section['fields']));
    }

    /** 요청이 바꿀 수 없는 조건: 삭제·미사용 행 빼기 + where + access + has. 목록·검색·쪽 수·상세·파일·사이트맵이 모두 이것을 쓴다. 값은 모두 문자열로 묶는다 — 글자 칸을 숫자 0 과 견주면 모든 행이 맞는다. $passed 는 has 를 따라 지나온 리소스 */
    private function getConditions(array $section, Model_Common $model, array $passed = []): array
    {
        $parts = ['1 = 1'];
        $binds = [];
        $add = function (string $field, array $values) use (&$parts, &$binds, $model) {
            $parts[] = $this->column($model, $field).' IN ('.implode(', ', array_fill(0, count($values), '?')).')';
            foreach ($values as $value) $binds[] = (string)$value;
        };
        // 칸이 있는데 isDelYn·isUseYn 을 켜지 않은 모델(Model_Sys_Code 등)도 있어 칸 목록도 본다
        $columns = $model->getRequestColumnList();
        if($model->isDelYn || in_array(DEL_YN_COLUMN_NAME, $columns, true)) $add(DEL_YN_COLUMN_NAME, ['N']);
        if($model->isUseYn || in_array(USE_YN_COLUMN_NAME, $columns, true)) $add(USE_YN_COLUMN_NAME, ['Y']);
        foreach ($section['where'] ?? [] as $field => $value) $add($field, (array)$value);

        $access = $section['access'] ?? null;
        if($access !== null) {
            $values = $this->isMember ? [self::ACCESS_PUBLIC, self::ACCESS_MEMBER] : [self::ACCESS_PUBLIC];
            if(!isset($access['model'])) {
                $add($access['column'], $values);
            }else{
                // 접근 칸이 다른 표(게시판)에 있다. 그 표의 행이 없거나 지워졌어도 닫힌다
                $parent = $this->loadModel($access['model']);
                [$parentWhere, $parentBinds] = $this->getConditions(['access' => ['column' => $access['column']]], $parent);
                $parts[] = $this->column($model, $access['key'])." IN (SELECT {$this->column($parent, $parent->identifier)} FROM {$this->table($parent)} WHERE {$parentWhere})";
                $binds = array_merge($binds, $parentBinds);
            }
        }

        $has = $section['has'] ?? null;
        if($has !== null) {
            // 딸린 행도 그 리소스의 public 조건으로 본다. 그 리소스가 닫혀 있거나 key 가 그 모델의 칸이 아니면 여기도 닫힌다
            // 서로를 가리키는 설정도 끝없이 돌지 않고 닫힌다
            [$childSection, $child] = in_array($has['resource'], $passed, true) ? [[], null] : ($this->getSource($has['resource']) ?? [[], null]);
            if($child === null || !in_array($has['key'], $child->getRequestColumnList(), true)) {
                log_message('error', "public section of ".get_class($model)." is closed - has: '{$has['resource']}.{$has['key']}' is not public, or the resources point at each other");
                $parts[] = '1 = 0';
            }else{
                [$childWhere, $childBinds] = $this->getConditions($childSection, $child, array_merge($passed, [$has['resource']]));
                $parts[] = $this->column($model, $model->identifier)." IN (SELECT {$this->column($child, $has['key'])} FROM {$this->table($child)} WHERE {$childWhere})";
                $binds = array_merge($binds, $childBinds);
            }
        }
        return [implode(' AND ', $parts), $binds];
    }

    /** [쓰는 정렬 이름, ORDER BY]. 요청이 적어 두지 않은 이름을 보내면 첫 정렬. 같은 값끼리 쪽마다 순서가 바뀌지 않게 키를 끝에 붙인다 */
    private function getOrder(array $section, Model_Common $model, $name): array
    {
        $sorts = $section['sort'] ?? [];
        if(!is_string($name) || !isset($sorts[$name])) $name = (string)(array_key_first($sorts) ?? '');
        $columns = $name === '' ? [] : (is_array($sorts[$name]) ? $sorts[$name] : [$name => $sorts[$name]]);
        $last = count($columns) ? end($columns) : 'desc';
        foreach ($model->primaryKeyList as $key) $columns += [$key => $last];

        $parts = [];
        foreach ($columns as $field => $direction) $parts[] = $this->column($model, (string)$field).($direction === 'asc' ? ' ASC' : ' DESC');
        return [$name, count($parts) ? ' ORDER BY '.implode(', ', $parts) : ''];
    }

    private function query(string $sql, array $binds): array
    {
        $result = $this->CI->db->query($sql, $binds);
        // 조회 실패를 "없음"(404)으로 답하면 검색 엔진이 화면을 지운다 → 500
        if(!$result) throw new RuntimeException('Public_reader: query failed');
        return $result->result_array();
    }

    /** fields 에 적은 칸만, 적은 순서로. 파일 칸은 파일 번호 대신 주소(비공개·없는 파일은 '') */
    private function toRows(array $rows, array $section, Model_Common $model): array
    {
        $files = array_values(array_intersect($section['fields'], $model->fileList));
        $links = count($files) ? $this->getFileLinks($rows, $files) : [];

        return array_map(function ($row) use ($section, $files, $links) {
            $item = [];
            foreach ($section['fields'] as $field) {
                $item[$field] = in_array($field, $files, true) ? ($links[(string)$row[$field]] ?? '') : $row[$field];
            }
            return $item;
        }, $rows);
    }

    private function getFileLinks(array $rows, array $files): array
    {
        $ids = [];
        foreach ($rows as $row) foreach ($files as $field) if((int)$row[$field] > 0) $ids[(string)$row[$field]] = true;
        if(!count($ids)) return [];

        $ids = array_map('strval', array_keys($ids));
        $table = $this->CI->db->escape_identifiers($this->CI->db->dbprefix('file'));
        $links = [];
        foreach ($this->query("SELECT file_id, file_link FROM {$table} WHERE file_id IN (".implode(', ', array_fill(0, count($ids), '?')).')', $ids) as $file) {
            // 예전에 저장한 전체 주소도 비공개 폴더의 것이면 내지 않는다
            $links[(string)$file['file_id']] = private_file_class($file['file_link']) === null ? get_file_url($file['file_link']) : '';
        }
        return $links;
    }

    /* --------------------------------------------------------------- */
    /* 설정                                                              */
    /* --------------------------------------------------------------- */

    /** [section, model]. 섹션이 없으면 null, 틀린 섹션은 고쳐 읽지 않고 통째로 닫는다(error 로그) */
    private function getSource(string $resource): ?array
    {
        $name = $this->CI->resourceLoader->entityConfigName('public', $resource);
        if(!array_key_exists($name, $this->resources)) {
            $section = $this->sections === null ? $this->CI->config->item($name) : ($this->sections[$name] ?? null);
            $this->resources[$name] = null;
            if($section !== null) {
                $errors = self::getSectionErrors($section);
                if(!count($errors)) $errors = $this->getModelErrors($section);
                if(count($errors)) log_message('error', "{$name} is closed - ".key($errors).': '.reset($errors));
                else $this->resources[$name] = [$section, $this->loadModel($section['model'])];
            }
        }
        return $this->resources[$name];
    }

    private function loadModel(string $name): Model_Common
    {
        $this->CI->load->model($name);
        return $this->CI->{$name};
    }

    /** 개인 정보·비밀 값으로 보이는 칸 이름. fields 에 적을 수 없다 */
    public static function isClosedField(string $field): bool
    {
        $name = strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $field));
        return is_sensitive_field($name)
            || (bool)preg_match('/email|passwd|token|secret|api_?key/', $name)
            || (bool)preg_match('/(^|_)(pw|pwd|pass|salt|otp|tel|hp|mail|(cell|tele|hand|mobile)?phone)\d*(_|$)/', $name)
            // mobile_image 같은 칸은 전화가 아니다
            || (bool)preg_match('/^mobile\d*$|(^|_)mobile_?(no|num|number)\d*$/', $name);
    }

    /** 조건 {칸: 값 하나나 목록} 의 모양 [위치 => 이유]. 공개 데이터와 차트·통계 카드(get_widget_data_errors)가 함께 쓴다 */
    public static function getWhereErrors($where): array
    {
        if(!is_array($where)) return ['where' => 'must be an array'];
        $errors = [];
        foreach ($where as $field => $value) {
            $values = is_array($value) ? $value : [$value];
            $isValid = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', (string)$field) && count($values) > 0;
            foreach ($values as $item) $isValid = $isValid && (is_string($item) || is_int($item));
            if(!$isValid) $errors["where.{$field}"] = 'must be {column: string, int or a list of them}';
        }
        return $errors;
    }

    /**
     * 섹션 자체의 잘못 [위치 => 이유]. 검사기(Resource_checker)와 조회가 같은 기준을 쓴다. CI 없이 돈다.
     * search·sort 는 fields 안의 칸만 받는다: 보이지 않는 칸을 검색하게 두면 결과가 있고 없음으로 값을 한 글자씩, 정렬하게 두면 순서로 크기를 알아낼 수 있다
     */
    public static function getSectionErrors($section): array
    {
        if(!is_array($section)) return ['' => 'must be an array'];
        $errors = [];
        $isName = function ($value): bool { return is_string($value) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $value); };

        $unknown = array_diff(array_map('strval', array_keys($section)), ['model', 'where', 'access', 'has', 'fields', 'files', 'sort', 'search', 'limit']);
        foreach ($unknown as $key) $errors[$key] = 'unknown key';

        $checkModel = function ($model, string $path) use (&$errors): void {
            if(!is_string($model) || !preg_match('/^Model_[A-Za-z0-9_]+$/D', $model)) $errors[$path] = 'must be a model class name (Model_Xxx)';
            elseif(!is_file(APPPATH."models/{$model}.php")) $errors[$path] = "models/{$model}.php not found";
        };
        $checkModel($section['model'] ?? null, 'model');

        // 적었는데 틀린 access 를 못 본 척하면 닫힌 행이 열린다 → 키가 있으면 반드시 맞아야 한다
        foreach (['access' => ['column' => true, 'model' => false, 'key' => false], 'files' => ['model' => true, 'key' => true], 'has' => ['resource' => true, 'key' => true]] as $name => $keys) {
            if(!array_key_exists($name, $section)) continue;
            $value = $section[$name];
            if(!is_array($value) || count(array_diff_key($value, $keys)) || count(array_diff_key(array_filter($keys), $value))) {
                $errors[$name] = 'must be {'.implode(', ', array_keys($keys)).'}';
                continue;
            }
            foreach ($value as $key => $item) {
                if($key === 'model') $checkModel($item, "{$name}.model");
                elseif(!$isName($item)) $errors["{$name}.{$key}"] = 'must be a column name';
            }
            if($name !== 'has' && isset($value['model']) !== isset($value['key'])) $errors[$name] = 'model and key go together';
        }

        $fields = $section['fields'] ?? null;
        if(!is_array($fields) || !count($fields)) {
            $errors['fields'] = 'must list the columns to show';
            $fields = [];
        }
        foreach ($fields as $index => $field) {
            if(!$isName($field)) $errors["fields[{$index}]"] = 'must be a column name of the model';
            elseif(self::isClosedField($field)) $errors["fields[{$index}]"] = "'{$field}' looks like personal or secret data and cannot be public";
        }

        $errors += self::getWhereErrors($section['where'] ?? []);

        foreach (is_array($section['search'] ?? []) ? $section['search'] ?? [] : [null] as $index => $field) {
            if(!in_array($field, $fields, true)) $errors["search[{$index}]"] = 'must be in fields - searching a hidden column reveals its value';
        }

        $sorts = $section['sort'] ?? [];
        if(!is_array($sorts)) $errors['sort'] = 'must be an array';
        else foreach ($sorts as $name => $sort) {
            $columns = is_array($sort) ? $sort : [$name => $sort];
            if(!$isName($name) || !count($columns)) $errors["sort.{$name}"] = 'must be {column: asc|desc} or {name: {column: asc|desc}}';
            foreach ($columns as $field => $direction) {
                if(!in_array($direction, ['asc', 'desc'], true)) $errors["sort.{$name}"] = "direction of '{$field}' must be asc or desc";
                elseif(!in_array($field, $fields, true)) $errors["sort.{$name}"] = "'{$field}' must be in fields - sorting by a hidden column reveals its order";
            }
        }

        $limit = $section['limit'] ?? self::DEFAULT_LIMIT;
        if(!is_int($limit) || $limit < 1 || $limit > self::MAX_LIMIT) $errors['limit'] = 'must be 1..'.self::MAX_LIMIT;
        return $errors;
    }

    /** 모델과 맞지 않는 것 [위치 => 이유]: 없는 칸, 표·식별자가 없는 모델. getSectionErrors() 를 통과한 섹션만 받는다 */
    public function getModelErrors(array $section): array
    {
        $model = $this->loadModel($section['model']);
        if($model->table === '') return ['model' => "{$section['model']} has no table"];
        if($model->identifier === '') return ['model' => "{$section['model']} has no single identifier"];
        // 마이그레이션을 하지 않은 프로젝트(상품을 팔지 않는 곳)에서 사이트맵·다른 화면·편집기까지 500 이 되지 않게 그 리소스만 닫는다
        if(!$this->CI->db->table_exists($model->table)) return ['table' => "table '{$model->table}' not found - run docs/migrations, or remove the resource if it is not used"];

        $errors = [];
        $columns = $model->getRequestColumnList();
        foreach ($section['fields'] as $index => $field) {
            if(!in_array($field, $columns, true)) $errors["fields[{$index}]"] = "'{$field}' is not a column of {$section['model']}";
        }
        foreach (array_keys($section['where'] ?? []) as $field) {
            if(!in_array($field, $columns, true)) $errors["where.{$field}"] = "'{$field}' is not a column of {$section['model']}";
        }

        $access = $section['access'] ?? null;
        if($access !== null) {
            $owner = isset($access['model']) ? $this->loadModel($access['model']) : $model;
            if(!in_array($access['column'], $owner->getRequestColumnList(), true)) $errors['access.column'] = "'{$access['column']}' is not a column of ".get_class($owner);
            if(isset($access['key']) && !in_array($access['key'], $columns, true)) $errors['access.key'] = "'{$access['key']}' is not a column of {$section['model']}";
            if($owner->table === '' || $owner->identifier === '') $errors['access.model'] = get_class($owner).' has no table or no single identifier';
        }
        if(isset($section['files'])) {
            $link = $this->loadModel($section['files']['model']);
            foreach ([$section['files']['key'], 'file_id'] as $field) {
                if(!in_array($field, $link->getRequestColumnList(), true)) $errors['files'] = "'{$field}' is not a column of {$section['files']['model']}";
            }
        }
        return $errors;
    }
}

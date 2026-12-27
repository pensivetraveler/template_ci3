<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class MY_Model extends CI_Model
{
    public string  $dbprefix = '';
    public string  $table = '';
    public string  $identifier = '';
    public string  $filteringDateColumn = '';
    public array   $primaryKeyList = [];
    public array   $uniqueKeyList = [];
    public array   $foreignKeyList = [];
    public array   $notNullList = [];
    public array   $nullList = [];
    public array $multilineList = []; // 줄바꿈을 유지하는 칸 (MY_Builder_API 가 공백을 합치지 않음)
    public array   $strList = [];
    public array   $intList = [];
    public array   $fileList = [];
    public array   $defaultOrderBy = [];

    public bool    $isAutoIncrement = false;
    public bool    $isDelYn = false;
    public bool    $isUseYn = false;
    public bool    $isCreatedDt = false;
    public bool    $isCreatedId = false;
    public bool    $isUpdatedDt = false;

    public bool    $useDelYnAsBase = true;
    public bool    $useUseYnAsBase = true;

    function __construct()
    {
        log_message('info', 'Model Class Initialized');
        $this->load->database();

        if($this->isAutoIncrement && !$this->identifier) {
            if(!count($this->primaryKeyList))
                show_error('Primary key list is empty.');

            $this->identifier = $this->primaryKeyList[0];
        }

        if($this->isCreatedDt && !$this->filteringDateColumn) {
            $this->filteringDateColumn = CREATED_DT_COLUMN_NAME;
        }

        $this->dbprefix = $this->db->dbprefix;
    }

    /*
    |--------------------------------------------------------------------------
    | Query 직접 작성
    |--------------------------------------------------------------------------
    */
    public function getDataQuery($sql,$array)
    {
        return $this->db->query($sql,$array)->row();
    }

    public function getListQuery($sql,$array)
    {
        return $this->db->query($sql,$array)->result();
    }

    public function getCntQuery($sql,$array)
    {
        return $this->db->query($sql,$array)->row()->cnt;
    }

    public function addSqlSet($dto)
    {
        // 값은 escape, 컬럼명은 identifier 보호 (문자열 보간 금지)
        $sql = " SET ";
        foreach ($dto as $key=>$value){
            $sql .= " ".$this->db->protect_identifiers($key)." = ".$this->db->escape($value).",";
        }
        return substr($sql, 0, -1);
    }

    public function addSqlWhere($dto)
    {
        $sql = " WHERE 1=1 ";
        foreach ($dto as $key=>$value){
            $sql .= " AND ".$this->db->protect_identifiers($key)." = ".$this->db->escape($value)." ";
        }
        return $sql;
    }

    public function querySql($sql, $params, $returnBool = false)
    {
        // strpos 는 못 찾으면 false 를 돌려주므로 !== -1 은 항상 참이었다 (UPDATE/DELETE 도 insert_id 반환)
        $insert = stripos(ltrim($sql), 'INSERT') === 0;

        $this->db->trans_begin();

        $this->db->query($sql, $params);

        $result = $this->db->trans_status();

        if ($result === false){
            // 실패한 쿼리는 DB 드라이버가 값을 뺀 채로 남긴다 (MY_Log::maskQueryValues)
            log_message('error', get_class($this).' : transaction rolled back');
            $this->db->trans_rollback();
        }else{
            if ($returnBool === false){
                $result = ($insert)?$this->db->insert_id():$this->db->affected_rows();
            }
            if ($this->isCommitFailed()) $result = false;
        }

        return $result;
    }

    /** 커밋한다. 실패하면 true. 요청 트랜잭션 안에서는 실제 커밋이 아니라 늘 false 다 (MY_Controller_API::finishRequestTransaction) */
    private function isCommitFailed(): bool
    {
        return $this->db->trans_commit() === false && $this->db->trans_enabled;
    }

    /*
    |--------------------------------------------------------------------------
    | Query 빌더 (PDO)
    |--------------------------------------------------------------------------
    */
    public function getDataPDO($table, $select = [], $where = [])
    {
        $this->db->where($where);
        if(count($select) > 0) $this->select($table, $select);

        $result = $this->db->get($table)->row();

        if(count($select) === 1) {
            if($result && property_exists($result, $select[0])){
                return $result->{$select[0]};
            }else{
                return null;
            }
        }else{
            return $result;
        }
    }

    /** getAggregateList() 가 getList() 의 마지막 조회를 집계로 바꾸는 동안만 값이 있다 */
    private ?array $aggregate = null;

    /**
     * getList() 와 같은 행(모델이 getList 에서 더하는 조인·기본 조건 포함)을 묶어 센다. 결과 [{agg_name, agg_result}, …]
     * $spec: aggregate(count·sum·avg), field(sum·avg 의 칸), group(묶을 칸, '' 이면 전체 하나), unit('' ·day·month), limit(0 이면 모두),
     *        where({칸: 값 하나나 목록}, 없어도 된다. 고른 행을 한 번 더 거른다).
     * 칸은 메인 표의 것이고 서버 설정에서 온 이름이어야 한다. 날짜 묶음은 날짜순, 아니면 값이 큰 순서
     */
    public function getAggregateList(array $spec, array $dto = []): array
    {
        foreach (array_merge([$spec['field'], $spec['group']], array_map('strval', array_keys($spec['where'] ?? []))) as $name) {
            if($name !== '' && !in_array($name, $this->getRequestColumnList(), true)) throw new InvalidArgumentException("getAggregateList : unknown column '{$name}'");
        }

        $this->aggregate = $spec;
        try {
            $list = $this->getList([], array_diff_key($dto, array_flip(['select', 'limit', 'orderBy'])));
            if($this->aggregate !== null) throw new LogicException(static::class.'::getList() does not use getListPDO()');
            return $list;
        } finally {
            $this->aggregate = null;
        }
    }

    private function getAggregatePDO(string $table): array
    {
        $spec = $this->aggregate;
        $this->aggregate = null;

        $function = ['count' => 'COUNT(*)', 'sum' => 'SUM(agg_value)', 'avg' => 'AVG(agg_value)'][$spec['aggregate']];
        $name = ['' => 'agg_group', 'day' => "DATE_FORMAT(agg_group, '%Y-%m-%d')", 'month' => "DATE_FORMAT(agg_group, '%Y-%m')"][$spec['unit']];

        // 조인이 더한 select 는 이름이 겹칠 수 있어 비우고 쓸 칸만 고른다
        qb_reset_select($this->db);
        $this->db->select($spec['group'] === '' ? "'' AS agg_group" : "$table.{$spec['group']} AS agg_group", $spec['group'] !== '');
        if($spec['field'] !== '') $this->db->select("$table.{$spec['field']} AS agg_value");
        // 조건은 목록이 고른 행의 바깥에서 건다. 안에 더하면 모델의 or 조건과 섞여 행이 늘 수 있다. 글자 칸 = 숫자 0 은 모든 글자와 맞으므로 값은 글자로 견준다
        $conditions = [];
        foreach ($spec['where'] ?? [] as $field => $value) {
            $alias = 'agg_where_'.count($conditions);
            $this->db->select("$table.{$field} AS {$alias}");
            $conditions[] = "{$alias} IN (".implode(', ', array_map(function ($item) { return $this->db->escape((string)$item); }, (array)$value)).')';
        }
        $rows = $this->db->get_compiled_select($table);

        $where = count($conditions) ? ' WHERE '.implode(' AND ', $conditions) : '';
        $sql = "SELECT {$name} AS agg_name, {$function} AS agg_result FROM ({$rows}) AS agg_rows{$where} GROUP BY agg_name";
        $sql .= $spec['unit'] === '' ? ' ORDER BY agg_result DESC, agg_name ASC' : ' ORDER BY agg_name ASC';
        if($spec['limit'] > 0) $sql .= ' LIMIT '.(int)$spec['limit'];
        return $this->db->query($sql)->result();
    }

    public function getListPDO($table, $select = [], $where = [])
    {
        if($this->aggregate !== null) return $this->getAggregatePDO($table);

        $this->db->where($where);
        if(count($select) > 0) $this->select($table, $select);

        $result = $this->db->get($table)->result();

        if(count($select) === 1) {
            return array_map(function ($curr) use ($select) {
                return $curr->{$select[0]};
            }, $result);
        }else{
            return $result;
        }
    }

    public function getCntPDO($table, $where = [])
    {
        $this->db->where($where);
        return $this->db->count_all_results($table);
    }

    public function addListPDO($table, $set)
    {
        $this->db->trans_begin();

        if($this->db->insert_batch($table, $set)){
            return $this->afterTrans(true, true);
        }else{
            return $this->failTrans();
        }
    }

    public function addDataPDO($table, $set, $returnBool = false)
    {
        $this->db->trans_begin();

        $this->db
            ->set($set);

        if($this->db->insert($table)){
            return $this->afterTrans(true, $returnBool);
        }else{
            return $this->failTrans();
        }
    }

    public function modDataPDO($table, $set, $where, $returnBool = false)
    {
        $this->db->trans_begin();

        $this->db
            ->set($set)
            ->where($where);

        if($this->db->update($table)){
            return $this->afterTrans(false, $returnBool);
        }else{
            return $this->failTrans();
        }
    }

    public function delDataPDO($table, $where, $returnBool = false)
    {
        $this->db->trans_begin();

        $this->db->delete($table, $where);

        return $this->afterTrans(false, $returnBool);
    }

    /**
     * 쿼리 실패(db_debug=FALSE) 시 트랜잭션을 되돌리고 false 를 돌려준다.
     * 예전에는 db->error() 배열(truthy)을 돌려줘 호출부가 성공으로 처리했다.
     */
    /** 마지막으로 실패한 쓰기의 DB 오류 번호 */
    public int $lastDbErrorCode = 0;

    protected function failTrans(): bool
    {
        $error = $this->db->error();
        $this->lastDbErrorCode = (int)($error['code'] ?? 0);
        // 쿼리와 오류 글은 DB 드라이버가 값을 뺀 채로 남긴다 (MY_Log::maskQueryValues)
        log_message('error', get_class($this).' : query failed ['.$this->lastDbErrorCode.']');
        $this->db->trans_rollback();

        return false;
    }

    public function afterTrans($insert = true, $returnBool = false)
    {
        $result = $this->db->trans_status();

        if ($this->db->trans_status() === false)
        {
            // 실패한 쿼리는 DB 드라이버가 값을 뺀 채로 남긴다 (MY_Log::maskQueryValues)
            log_message('error', get_class($this).' : transaction rolled back');
            $this->db->trans_rollback();
        }
        else
        {
            if ($returnBool === false)
            {
                $result = ($insert)?$this->db->insert_id():$this->db->affected_rows();
            }
            if ($this->isCommitFailed()) $result = false;
        }

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | 사용 공통 함수
    |--------------------------------------------------------------------------
    */
    protected function getColumnName($table, $column)
    {
        list($table, $column) = resolve_select_column_table($table, $column);
        return $table.'.'.$column;
    }

    public function select($table, $data)
    {
        if(empty($data) || $data === '*') {
            $this->db->select("$table.*");
        }else{
            if(is_array($data)){
                if(!is_list_type($data)) {
                    trigger_error(__METHOD__.' : Select Array Data must be list type', E_USER_ERROR);
                }
                $fields = $data;
            }else{
                $fields = explode(',', $data);
            }

            foreach ($fields as $field){
                $parsed = parse_select_column($field);
                if($parsed['type'] === 'invalid') {
                    trigger_error(__METHOD__.' : Please Check The Column Name - '.$parsed['raw'], E_USER_ERROR);
                }else if($parsed['type'] === 'plain'){
                    list($table, $column) = resolve_select_column_table($table, $parsed['column']);
                    $this->db->select($table.'.'.$column);
                }else if($parsed['type'] === 'alias' || $parsed['type'] === 'alias_backtick'){
                    list($table, $column) = resolve_select_column_table($table, $parsed['column']);
                    $this->db->select("$table.$column as {$parsed['alias']}", false);
                }else{
                    // $parsed['type'] === 'alias_expr'
                    $this->db->select("{$parsed['column']} as {$parsed['alias']}", false);
                }
            }
        }
    }

    public function where($table, $data)
    {
        if(!empty($data)) {
            if(is_list_type($data)) {
                foreach ($data as $item) {
                    $this->where($table, $item);
                }
            }else{
                foreach ($data as $key=>$val) {
                    $column = $this->getColumnName($table, $key);
                    if(is_array($val)) {
                        $this->db->where_in($column, $val);
                    }else{
                        $this->db->where($column, $val);
                    }
                }
            }
        }
        if($this->useDelYnAsBase && $this->isDelYn) $this->db->where($table.".".DEL_YN_COLUMN_NAME, 'N');
        if($this->useUseYnAsBase && $this->isUseYn && !array_key_exists(USE_YN_COLUMN_NAME, $data)) $this->db->where($table.".".USE_YN_COLUMN_NAME, 'Y');
    }

    public function like($table, $data = [])
    {
        if(!empty($data)) {
            if(is_list_type($data)) {
                foreach ($data as $item) {
                    $this->like($table, $item);
                }
            }else{
                foreach ($data as $key=>$val) {
                    $column = $this->getColumnName($table, $key);
                    if(is_array($val)) {
                        $this->db->group_start();
                        foreach ($val as $i=>$subVal) {
                            if($i === 0) {
                                $this->db->like($column, $subVal, 'both');
                            }else{
                                $this->db->or_like($column, $subVal, 'both');
                            }
                        }
                        $this->db->group_end();
                    }else{
                        $this->db->like($column, $val, 'both');
                    }
                }
            }
        }
    }

    public function orLike($table, $keys, $vals)
    {
        if(count($keys) > 0) {
            $this->db->group_start();
            if(is_array($keys) && is_array($vals)) {
                show_error('Only One among Keys and Vals can be array type.');
            }elseif (is_array($keys) && !is_array($vals)) {
                foreach ($keys as $i=>$key) {
                    $column = $this->getColumnName($table, $key);
                    if($i === 0) {
                        $this->db->like($column, $vals, 'both');
                    }else{
                        $this->db->or_like($column, $vals, 'both');
                    }
                }
            }elseif (!is_array($keys) && is_array($vals)) {
                $column = $this->getColumnName($table, $keys);
                foreach ($vals as $i=>$val) {
                    if($i === 0) {
                        $this->db->like($column, $val, 'both');
                    }else{
                        $this->db->or_like($column, $val, 'both');
                    }
                }
            }else{
                $this->like($table, [$keys => $vals]);
            }
            $this->db->group_end();
        }
    }

    public function whereIn($table, $data = [])
    {
        if(!empty($data)) {
            if(is_list_type($data)) {
                foreach ($data as $item) {
                    $this->whereIn($table, $item);
                }
            }else{
                foreach ($data as $key=>$val) {
                    $column = $this->getColumnName($table, $key);
                    if(is_array($val)) {
                        $this->db->where_in($column, $val);
                    }else{
                        $this->db->where_in($column, [$val]);
                    }
                }
            }
        }
    }

    public function whereNot($table, $data = [])
    {
        if(is_list_type($data)) {
            foreach ($data as $item) {
                $this->whereNot($table, $item);
            }
        }else{
            foreach ($data as $key=>$val) {
                $column = $this->getColumnName($table, $key);
                if(is_array($val)) {
                    $this->db->where_not_in($column, $val);
                }else{
                    $this->db->where_not_in($column, [$val]);
                }
            }
        }
    }

    public function limit($data)
    {
        if(!empty($data)) {
            if(array_key_exists('limit', $data)){
                $offset = (array_key_exists('offset', $data))?$data['offset']:0;
                $this->db->limit($data['limit'], $offset);
            }else{
                $this->db->limit($data[0], $data[1]);
            }
        }
    }

    public function join($table, $data = [], $alias = null)
    {
        if(!empty($data)) {
            if(is_list_type($data)){
                foreach ($data as $item) $this->join($table, $item);
            }else{
                if(!qb_join_exists($this->db, $data['table'])) {
                    if(is_empty($data, 'select')) {
                        foreach ($data['matches'] as $key=>$val) {
                            $this->select($data['table'], $key);
                        }
                    }else if(is_string($data['select'])){
                        $this->select($data['table'], $data['select']);
                    }else{
                        foreach ($data['select'] as $select) {
                            $this->select($data['table'], $select);
                        }
                    }

                    $matchQuery = '';
                    $i = 0;
                    foreach ($data['matches'] as $key=>$val) {
                        if($i > 0) $matchQuery .= " AND ";
                        $matchQuery .= " {$data['table']}.{$key} = {$table}.{$val} ";
                        $i++;
                    }

                    if(!qb_join_exists($this->db, $data['table'], $matchQuery, $data['direction']??'left')) {
                        $this->db->join(
                            $data['table'],
                            $matchQuery,
                            $data['direction']??'left'
                        );
                    }
                }
            }
        }
    }

    public function orderBy($table, $data = [])
    {
        if(!empty($data)) {
            if(is_list_type($data)) {
                foreach ($data as $item) {
                    foreach ($item as $key => $val) {
                        $column = $this->getColumnName($table, $key);
                        $this->db->order_by($column, $val);
                    }
                }
            }else{
                foreach ($data as $key => $val) {
                    $column = $this->getColumnName($table, $key);
                    $this->db->order_by($column, $val);
                }
            }
        }else{
            if(!empty($this->defaultOrderBy)) {
                $this->orderBy($table, $this->defaultOrderBy);
            }else if($this->identifier && $this->isAutoIncrement === true) {
                $this->db->order_by("$table.$this->identifier", 'DESC');
            }else if($this->isCreatedDt) {
                $this->db->order_by("$table.".CREATED_DT_COLUMN_NAME, 'DESC');
            }
        }
    }

    public function groupBy($table, $data = [])
    {
        if(!empty($data)) {
            if(is_array($data)) {
                foreach ($data as $item) {
                    $this->groupBy($table, $item);
                }
            }else{
                $column = $this->getColumnName($table, $data);
                $this->db->group_by($column);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 기타 테이블 및 컬럼 정보
    |--------------------------------------------------------------------------
    */
    public function getTableInfo($table = '')
    {
        if(!$table) $table = $this->table;
        return $this->getListQuery("
			SELECT * 
			FROM
			    INFORMATION_SCHEMA.columns
			WHERE
			    1=1
				AND table_schema = ?
				AND table_name = ?
		", [
            $this->db->database,
            $this->db->dbprefix.$table
        ]);
    }

    public function getTableColumns($table = ''): array
    {
        if(!$table) $table = $this->table;
        $result = array_map(function($item) {
            return (array)$item;
        }, $this->getTableInfo($table));
        return array_column($result, 'COLUMN_NAME');
    }

    public function getTableFields($table = '')
    {
        if(!$table) $table = $this->table;
        return $this->db->list_fields($table);
    }
}

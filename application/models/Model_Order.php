<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Model_Common.php';

/**
 * 관리자 주문 목록과 상세의 읽기 (api/Orders). 만들기는 libraries/Member_order.php, 상태는 libraries/Shop_order.php 만 바꾼다
 */
class Model_Order extends Model_Common
{
    public string  $table = 'order';
    public string  $identifier = 'order_id';
    public array   $primaryKeyList = ['order_id'];
    public array   $uniqueKeyList = [];
    public array   $notNullList = ['order_id','order_no','status','item_amount','shipping_fee','total_amount','receiver_name','receiver_tel','zipcode','address','expires_dt','status_dt'];
    public array   $nullList = ['user_id','address_detail','order_memo'];
    public array   $strList = ['order_no','status','receiver_name','receiver_tel','zipcode','address','address_detail','order_memo','expires_dt','status_dt'];
    public array   $intList = ['order_id','user_id','item_amount','shipping_fee','total_amount'];

    public bool    $isAutoIncrement = true;
    public bool    $isCreatedDt = true;

    /** receiver: 받는 사람 이름의 앞부분. 앞부분만 맞춰 색인(idx_order_receiver)을 쓴다 */
    public function setFilter($table, $filter)
    {
        if(($filter['receiver'] ?? '') !== '') $this->db->like($this->getColumnName($table, 'receiver_name'), $filter['receiver'], 'after');
        parent::setFilter($table, $filter);
    }

    /** 공통은 칸을 DATE_FORMAT 으로 감싸 색인을 쓰지 못한다 */
    public function setFilterDate($table, $data)
    {
        $column = $this->getColumnName($table, CREATED_DT_COLUMN_NAME);
        $start = $data['on_date'] ?? $data['start_date'] ?? '';
        $end = $data['on_date'] ?? $data['end_date'] ?? '';
        foreach ([[$start, '>=', '+0 day'], [$end, '<', '+1 day']] as [$date, $operator, $shift]) {
            if($date === '') continue;
            // 날짜가 아닌 값을 조건이 없는 것으로 보지 않는다
            $time = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) ? strtotime("$date $shift") : false;
            if($time === false) $this->db->where('1 = 0', null, false);
            else $this->db->where("$column $operator", date('Y-m-d', $time));
        }
    }

    /** 찾는 이름이 조건에 들어가므로 실패해도 문장을 오류 로그에 남기지 않는다 */
    public function getListPDO($table, $select = [], $where = [])
    {
        $this->db->where($where);
        if(count($select)) $this->select($table, $select);
        return $this->runQuietly($this->db->get_compiled_select($table))->result();
    }

    public function getCntPDO($table, $where = [])
    {
        $this->db->select('COUNT(*) AS cnt', false)->where($where);
        return (int)$this->runQuietly($this->db->get_compiled_select($table))->row()->cnt;
    }

    private function runQuietly(string $sql): CI_DB_result
    {
        $db = $this->db;
        $db->result_id = $db->simple_query($sql);
        if($db->result_id === false) {
            $message = 'Model_Order: query failed (DB error '.$db->error()['code'].')';
            log_message('error', $message);
            throw new RuntimeException($message);
        }
        $class = "CI_DB_{$db->dbdriver}_result";
        return new $class($db);
    }
}

<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Model_Common.php';

class Model_Menu_Auth extends Model_Common
{
    public string  $table = 'menu_auth';
    public string  $identifier = '';
    public array   $primaryKeyList = ['grade_cd', 'menu_id'];
    public array   $uniqueKeyList = [];
    public array   $notNullList = ['grade_cd','menu_id','is_show','menu_auth','scope_cd',];
    public array   $nullList = [];
    public array   $strList = ['grade_cd','is_show','menu_auth','scope_cd',];
    public array   $intList = ['menu_id',];
    public array   $fileList = [];

    public bool $isCreatedDt = true;

    /** 이 등급에 보이는 메뉴이고 수정(U) 자리가 켜져 있는지(메뉴의 기본 권한에도 있어야 한다). 관리자 메뉴가 없는 플랫폼(web)에서 볼 때 쓴다. 쓰지 않는 메뉴와 시스템 관리자 전용 메뉴는 아니다 */
    public function canUpdate(string $class, string $method, string $grade): bool
    {
        $row = $this->db->select('a.menu_id')->from("{$this->table} a")->join('menu m', 'm.menu_id = a.menu_id')
            ->where(['a.grade_cd' => $grade, 'a.is_show' => 1, 'SUBSTRING(a.menu_auth, 3, 1) =' => '1', 'SUBSTRING(m.base_auth, 3, 1) =' => '1', 'm.class' => $class, 'm.is_use' => 1, 'm.is_super' => 0])
            ->where_in('m.method', ['', $method])->limit(1)->get();
        return $row !== false && $row->num_rows() > 0;
    }
}

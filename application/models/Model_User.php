<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Model_Common.php';

class Model_User extends Model_Common
{
	public string  $table = 'user';
	public string  $identifier = 'user_id';
	public array   $primaryKeyList = ['user_id'];
	public array   $uniqueKeyList = ['id','email'];
	public array   $notNullList = ['user_id','user_cd','id','name','del_yn','withdraw_yn',];
	public array   $nullList = ['password','email','tel','withdraw_dt','user_api_key','approve_yn'];
	public array   $strList = ['user_cd','id','password','name','email','tel','del_yn','withdraw_yn','withdraw_dt','user_api_key','approve_yn'];
	public array   $intList = ['user_id',];
	public array   $fileList = [];

	public bool    $isAutoIncrement = true;
	public bool    $isDelYn = true;
	public bool    $isCreatedDt = true;
	public bool    $isCreatedId = true;
	public bool    $isUpdatedDt = true;

	/** 가입 승인을 기다리는 회원의 조건 (승인 화면·머리글 알림) */
	public array   $approvalPendingWhere = ['approve_yn' => 'N', 'withdraw_yn' => 'N'];
}

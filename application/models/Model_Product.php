<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Model_Common.php';

class Model_Product extends Model_Common
{
    public string  $table = 'product';
    public string  $identifier = 'product_id';
    public array   $primaryKeyList = ['product_id'];
    public array   $uniqueKeyList = [];
    public array   $notNullList = ['product_id','product_name','price'];
    public array   $nullList = ['category_id','content','cost_price','thumbnail','thumbnail_alt','sale_status','memo'];
    public array   $strList = ['product_name','content','thumbnail_alt','sale_status','memo'];
    public array   $intList = ['product_id','category_id','price','cost_price'];
    public array   $fileList = ['thumbnail'];
    public array   $multilineList = ['memo'];

    public bool    $isAutoIncrement = true;
    public bool    $isDelYn = true;
    public bool    $isCreatedDt = true;
    public bool    $isCreatedId = true;
    public bool    $isUpdatedDt = true;
}

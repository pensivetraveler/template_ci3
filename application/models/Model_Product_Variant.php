<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Model_Common.php';

/** 옵션 조합 = 팔리는 단위. 옵션이 없는 상품도 이름이 빈 한 줄을 가진다. 주문이 가리키므로 행을 지우지 않는다(del_yn) */
class Model_Product_Variant extends Model_Common
{
    public string  $table = 'product_variant';
    public string  $identifier = 'variant_id';
    public array   $primaryKeyList = ['variant_id'];
    public array   $uniqueKeyList = ['sku'];
    public array   $notNullList = ['variant_id','product_id','option_name'];
    public array   $nullList = ['sku','price_add','stock_yn','stock_qty','sort_order'];
    public array   $strList = ['option_name','sku','stock_yn'];
    public array   $intList = ['variant_id','product_id','price_add','stock_qty','sort_order'];
    public array   $fileList = [];

    public bool    $isAutoIncrement = true;
    public bool    $isDelYn = true;
    public bool    $isCreatedDt = true;
    public bool    $isCreatedId = true;
    public bool    $isUpdatedDt = true;
}

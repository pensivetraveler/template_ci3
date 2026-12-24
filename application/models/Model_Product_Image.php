<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Model_Common.php';

/** 대표 이미지(tbl_product.thumbnail) 말고 더 보여 줄 이미지 */
class Model_Product_Image extends Model_Common
{
    public string  $table = 'product_image';
    public string  $identifier = '';
    public array   $primaryKeyList = ['product_id','file_id'];
    public array   $uniqueKeyList = [];
    public array   $notNullList = ['product_id','file_id'];
    public array   $nullList = ['alt_text','sort_order'];
    public array   $strList = ['alt_text'];
    public array   $intList = ['product_id','file_id','sort_order'];
    public array   $fileList = [];
}

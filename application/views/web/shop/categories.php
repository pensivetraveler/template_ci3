<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 상품 목록 위의 분류 링크. $categories 는 공개 행 [{category_id, category_name}], $current 는 지금 분류의 번호(전체면 '') */
if(!count($categories)) return;
?>
<nav aria-label="<?=html_escape(lang('shop.categories'))?>">
	<ul class="web-shop-categories">
		<li><a href="<?=base_url('shop')?>"<?=$current === '' ? ' aria-current="page"' : ''?>><?=html_escape(lang('shop.all'))?></a></li>
<?php foreach ($categories as $category): ?>
		<li><a href="<?=base_url('shop/category/'.(int)$category['category_id'])?>"<?=$current === (string)$category['category_id'] ? ' aria-current="page"' : ''?>><?=html_escape($category['category_name'])?></a></li>
<?php endforeach; ?>
	</ul>
</nav>

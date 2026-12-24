<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 상품 상세의 이름 아래: 분류, 가격, 옵션 표.
 * 장바구니(W19)는 .web-shop-offer 안을 <form> 으로 바꾸고, 표의 첫 칸에 라디오(variant_id, 품절이면 disabled)를, 표 아래에 수량과 버튼을 넣는다.
 * 옵션이 없는 상품은 $variants[0]['variant_id'] 를 숨은 칸으로 보낸다. 번호와 수량만 받고 가격은 서버가 다시 읽는다
 */
?>
<div class="web-shop-offer">
<?php if($category !== null): ?>
	<p><?=html_escape(lang('shop.category'))?>: <a href="<?=base_url('shop/category/'.(int)$category['category_id'])?>"><?=html_escape($category['category_name'])?></a></p>
<?php endif; ?>
	<p class="web-shop-price">
<?php if($priceText !== ''): ?>
		<span><?=html_escape($priceText)?></span>
<?php endif; ?>
<?php if($offer === null || $offer['isSoldOut']): ?>
		<span class="badge"><?=html_escape(lang('shop.sold_out'))?></span>
<?php endif; ?>
	</p>
<?php if($hasOptions): ?>
	<div class="web-shop-options<?=count($variants) > 8 ? ' web-shop-options-long" tabindex="0' : ''?>" role="region" aria-label="<?=html_escape(lang('shop.options'))?>">
		<table>
			<thead><tr><th scope="col"><?=html_escape(lang('shop.option'))?></th><th scope="col"><?=html_escape(lang('shop.option_price'))?></th><th scope="col"><?=html_escape(lang('shop.option_status'))?></th></tr></thead>
			<tbody>
<?php foreach ($variants as $variant): ?>
				<tr><th scope="row"><?=html_escape($variant['name'])?></th><td><?=html_escape(Shop_product::formatPrice($variant['price']))?></td><td><?=html_escape(lang($variant['isSoldOut'] ? 'shop.sold_out' : 'shop.on_sale'))?></td></tr>
<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>
</div>
<?php if($structuredData !== ''): ?>
<script type="application/ld+json"<?=csp_nonce_attr()?>><?=$structuredData?></script>
<?php endif; ?>

<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 상품 상세의 이름 아래: 분류, 가격, 옵션 표, 장바구니에 담기.
 * $cart 는 Shop::getCartForm() 의 것이다. 회원이면 표가 옵션을 고르는 폼이 되고, 보내는 것은 옵션 번호와 수량뿐이다(가격은 서버가 다시 읽는다).
 * 담기는 web/js/cart.js 가 보낸다. 스크립트가 없으면 버튼이 눌리지 않는다
 */
$hasForm = $cart !== null && $cart['login'] === '';
$openIds = array_column(array_filter($variants, function (array $variant): bool { return !$variant['isSoldOut']; }), 'variant_id');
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
<?php if($hasForm): ?>
	<form method="post" action="<?=html_escape($cart['action'])?>" data-cart-form="add" data-done="<?=html_escape(lang('cart.added'))?>">
<?php endif; ?>
<?php if($hasOptions): ?>
<?php if($hasForm): ?>
	<fieldset>
		<legend><?=html_escape(lang('cart.choose_option'))?></legend>
<?php endif; ?>
	<div class="web-shop-options<?=count($variants) > 8 ? ' web-shop-options-long" tabindex="0' : ''?>" role="region" aria-label="<?=html_escape(lang('shop.options'))?>">
		<table>
			<thead><tr><th scope="col"><?=html_escape(lang('shop.option'))?></th><th scope="col"><?=html_escape(lang('shop.option_price'))?></th><th scope="col"><?=html_escape(lang('shop.option_status'))?></th></tr></thead>
			<tbody>
<?php foreach ($variants as $variant):
	$price = html_escape(Shop_product::formatPrice($variant['price']));
	$status = html_escape(lang($variant['isSoldOut'] ? 'shop.sold_out' : 'shop.on_sale'));
?>
<?php if($hasForm): $id = 'variant-'.$variant['variant_id']; ?>
				<tr><th scope="row"><label for="<?=$id?>"><input type="radio" class="form-check-input" id="<?=$id?>" name="variant_id" value="<?=$variant['variant_id']?>" aria-describedby="<?=$id?>-price <?=$id?>-status" required<?=$variant['isSoldOut'] ? ' disabled' : ''?><?=$openIds === [$variant['variant_id']] ? ' checked' : ''?>> <span><?=html_escape($variant['name'])?></span></label></th><td id="<?=$id?>-price"><?=$price?></td><td id="<?=$id?>-status"><?=$status?></td></tr>
<?php else: ?>
				<tr><th scope="row"><?=html_escape($variant['name'])?></th><td><?=$price?></td><td><?=$status?></td></tr>
<?php endif; ?>
<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php if($hasForm): ?>
	</fieldset>
<?php endif; ?>
<?php elseif($hasForm): ?>
		<input type="hidden" name="variant_id" value="<?=$variants[0]['variant_id']?>">
<?php endif; ?>
<?php if($hasForm): ?>
		<div class="web-cart-controls">
			<label for="cart-quantity"><?=html_escape(lang('cart.quantity'))?></label>
			<input type="number" class="form-control" id="cart-quantity" name="quantity" value="1" min="1" max="<?=Member_cart::MAX_QUANTITY?>" step="1" inputmode="numeric" required>
			<button type="submit" class="btn btn-primary" disabled><?=html_escape(lang('cart.add'))?></button>
		</div>
<?php $this->load->view('web/cart/message'); ?>
		<p><a href="<?=html_escape($cart['url'])?>"><?=html_escape(lang('cart.open'))?></a></p>
	</form>
<?php elseif($cart !== null): ?>
	<p class="web-cart-login"><a class="btn btn-primary" href="<?=html_escape($cart['login'])?>" rel="nofollow"><?=html_escape(lang('cart.login_to_add'))?></a></p>
<?php endif; ?>
</div>
<?php if($structuredData !== ''): ?>
<script type="application/ld+json"<?=csp_nonce_attr()?>><?=$structuredData?></script>
<?php endif; ?>

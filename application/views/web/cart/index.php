<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 회원의 장바구니. $cart 는 Member_cart::getCart() 의 것이고 이스케이프 전이다. $api 는 수량 바꾸기·지우기를 보낼 주소의 앞부분, $orderUrl 은 주문서 주소(주문을 받지 않으면 '') */
?>
<div class="web-cart">
	<h1 id="cart-title" tabindex="-1"><?=html_escape(lang('cart.title'))?></h1>
<?php $this->load->view('web/cart/message'); ?>
<?php if(!count($cart['items'])): ?>
	<p><?=html_escape(lang('cart.empty'))?></p>
<?php else: ?>
	<ul role="list">
<?php foreach ($cart['items'] as $item):
	$name = $item['name'] === '' ? lang('cart.closed_product') : $item['name'];
	// 버튼이 무엇의 것인지 화면을 읽는 사람에게 알리는 이름
	$fullName = html_escape($name.($item['option'] === '' ? '' : ' '.$item['option']));
	$image = $item['image'] === '' ? '' : get_block_url($item['image'], 'image');
	$canChange = in_array($item['problem'], ['', 'short'], true);
?>
		<li id="cart-item-<?=$item['id']?>" tabindex="-1">
			<div><div class="ratio ratio-1x1"><?php if($image !== ''): ?><img src="<?=html_escape($image)?>" alt=""><?php else: ?><div class="builder-no-image" aria-hidden="true"><?=html_escape(lang('shop.no_image'))?></div><?php endif; ?></div></div>
			<div>
				<h2><?php if($item['product_id'] !== ''): ?><a href="<?=html_escape(base_url('shop/product/'.$item['product_id']))?>"><?=html_escape($name)?></a><?php else: ?><?=html_escape($name)?><?php endif; ?></h2>
<?php if($item['option'] !== ''): ?>
				<p><?=html_escape(lang('shop.option'))?>: <?=html_escape($item['option'])?></p>
<?php endif; ?>
<?php if($item['problem'] !== ''): ?>
				<p class="web-cart-problem"><?=html_escape(lang('cart.problem_'.$item['problem']))?></p>
<?php endif; ?>
				<dl>
<?php if($item['price'] !== null): ?>
					<div><dt><?=html_escape(lang('cart.price'))?></dt><dd><?=html_escape(Shop_product::formatPrice($item['price']))?></dd></div>
<?php endif; ?>
					<div><dt><?=html_escape(lang('cart.quantity'))?></dt><dd><?=$item['quantity']?></dd></div>
<?php if($item['subtotal'] !== null): ?>
					<div><dt><?=html_escape(lang('cart.subtotal'))?></dt><dd><?=html_escape(Shop_product::formatPrice($item['subtotal']))?></dd></div>
<?php endif; ?>
				</dl>
				<div class="web-cart-controls">
<?php if($canChange): ?>
					<form class="web-cart-controls m-0" method="post" action="<?=html_escape($api.'edit/'.$item['id'])?>" data-cart-form="edit" data-done="<?=html_escape(lang('cart.changed'))?>" data-focus="cart-item-<?=$item['id']?>">
						<input type="number" class="form-control" name="quantity" value="<?=$item['quantity']?>" min="1" max="<?=Member_cart::MAX_QUANTITY?>" step="1" inputmode="numeric" autocomplete="off" aria-label="<?=sprintf(html_escape(lang('cart.quantity_of')), $fullName)?>" required>
						<button type="submit" class="btn btn-outline-primary" aria-label="<?=sprintf(html_escape(lang('cart.change_of')), $fullName)?>" disabled><?=html_escape(lang('cart.change'))?></button>
					</form>
<?php endif; ?>
					<form method="post" action="<?=html_escape($api.'remove/'.$item['id'])?>" data-cart-form="remove" data-done="<?=html_escape(lang('cart.removed'))?>" data-focus="cart-title">
						<button type="submit" class="btn btn-text-danger" aria-label="<?=sprintf(html_escape(lang('cart.remove_of')), $fullName)?>" disabled><?=html_escape(lang('cart.remove'))?></button>
					</form>
				</div>
			</div>
		</li>
<?php endforeach; ?>
	</ul>
	<p class="web-cart-total"><span><?=html_escape(sprintf(lang('cart.count'), $cart['count']))?></span> <span><?=html_escape(lang('cart.total'))?> <strong><?=html_escape(Shop_product::formatPrice($cart['total']))?></strong></span></p>
<?php if($orderUrl !== '' && $cart['count'] === count($cart['items'])): ?>
	<p><a class="btn btn-primary w-100" href="<?=html_escape($orderUrl)?>" rel="nofollow"><?=html_escape(lang('cart.order'))?></a></p>
<?php elseif($orderUrl !== ''): ?>
	<p class="web-cart-problem"><?=html_escape(lang('cart.fix_to_order'))?></p>
<?php endif; ?>
<?php endif; ?>
	<p><a href="<?=html_escape(base_url('shop'))?>"><?=html_escape(lang('shop.list'))?></a></p>
</div>

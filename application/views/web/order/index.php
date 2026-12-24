<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 주문서. $sheet 는 Member_order::getSheet() 의 것이고 이스케이프 전이다. 보내기와 다시 읽기는 web/js/order.js 가 한다.
 * [data-order-summary] 는 가격이 바뀌었을 때 이 부분만 새로 읽어 바꾼다 → 적던 배송지가 남는다
 */
?>
<div class="web-cart web-order">
	<h1><?=html_escape(lang('order.title'))?></h1>
<?php if(!count($sheet['items'])): ?>
	<p><?=html_escape(lang('cart.empty'))?></p>
	<p><a href="<?=html_escape(base_url('shop'))?>"><?=html_escape(lang('shop.list'))?></a></p>
<?php elseif(!$sheet['canOrder']): ?>
	<div class="web-order-problem web-cart-problem" role="alert">
		<p><?=html_escape(lang('cart.fix_to_order'))?></p>
		<ul>
<?php foreach ($sheet['items'] as $item): if($item['problem'] === '') continue; ?>
			<li><?=html_escape(Member_order::getItemName($item).': '.lang('order.problem_'.$item['problem']))?></li>
<?php endforeach; ?>
		</ul>
	</div>
	<p><a class="btn btn-primary" href="<?=html_escape(base_url('cart'))?>"><?=html_escape(lang('order.back_to_cart'))?></a></p>
<?php else: ?>
	<form method="post" action="<?=html_escape($action)?>" data-order-form data-complete="<?=html_escape(base_url('order/complete/'))?>" novalidate>
		<section data-order-summary aria-labelledby="order-items">
			<h2 id="order-items"><?=html_escape(lang('order.items'))?></h2>
			<input type="hidden" name="request_key" value="<?=$requestKey?>">
			<input type="hidden" name="quote" value="<?=$sheet['quote']?>">
<?php $this->load->view('web/order/items', ['items' => array_map(function (array $item): array {
	return ['name' => $item['name'], 'option' => $item['option'], 'price' => $item['price'], 'quantity' => $item['quantity'], 'amount' => $item['subtotal']];
}, $sheet['items']), 'itemAmount' => $sheet['total'], 'shippingFee' => $sheet['shippingFee'], 'amount' => $sheet['amount']]); ?>
			<p><a href="<?=html_escape(base_url('cart'))?>"><?=html_escape(lang('order.back_to_cart'))?></a></p>
		</section>
		<fieldset>
			<legend><?=html_escape(lang('order.receiver'))?></legend>
			<p class="form-text"><?=html_escape(lang('order.required_note'))?></p>
<?php foreach (Member_order::FIELDS as $field => $rule):
	$id = 'order-'.$field;
	$hint = in_array($field, ['receiver_tel', 'zipcode'], true) ? lang('order.hint_'.$field) : '';
?>
			<div class="mb-4">
				<label class="form-label" for="<?=$id?>"><?=html_escape(lang('order.'.$field))?><?php if($rule['required']): ?> <span aria-hidden="true">*</span><?php endif; ?></label>
				<input class="form-control" type="<?=$rule['type']?>" id="<?=$id?>" name="<?=$field?>" value="<?=html_escape($values[$field] ?? '')?>" maxlength="<?=$rule['max']?>" autocomplete="<?=$rule['autocomplete']?>"<?=isset($rule['inputmode']) ? ' inputmode="'.$rule['inputmode'].'"' : ''?> aria-describedby="<?=$hint === '' ? '' : $id.'-hint '?><?=$id?>-error"<?=$rule['required'] ? ' required' : ''?>>
<?php if($hint !== ''): ?>
				<div class="form-text" id="<?=$id?>-hint"><?=html_escape($hint)?></div>
<?php endif; ?>
				<div class="invalid-feedback" id="<?=$id?>-error"></div>
			</div>
<?php endforeach; ?>
		</fieldset>
		<div class="alert alert-danger web-order-alert" role="alert" tabindex="-1" data-order-error data-failed="<?=html_escape(lang('order.failed'))?>" data-limit="<?=html_escape(lang('cart.too_many'))?>" data-login="<?=html_escape(lang('cart.login_again'))?>" hidden></div>
		<noscript><p class="web-cart-problem"><?=html_escape(lang('order.needs_script'))?></p></noscript>
		<button type="submit" class="btn btn-primary w-100" disabled><?=html_escape(lang('order.submit'))?></button>
	</form>
<?php endif; ?>
</div>

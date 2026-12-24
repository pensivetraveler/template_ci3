<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 주문한 뒤의 화면(web/Order::complete)과 주문 상세(web/Orders::detail). $order 는 Member_order::getOwn() 의 것이고 이스케이프 전이다.
 * 이름과 가격은 주문할 때의 값이다. $isNew 는 막 주문한 화면인지, $cancelUrl 은 취소할 수 있을 때만 있는 API 주소다
 */
$isPending = $order['status'] === Shop_order::PENDING;
?>
<div class="web-cart web-order" data-order>
	<h1 tabindex="-1"><?=html_escape(lang('order.complete_title'))?></h1>
<?php if($isPending): ?>
	<p><?=$isNew ? html_escape(lang('order.received')).' ' : ''?><?=html_escape(sprintf(lang('order.pay_until'), substr($order['expires_dt'], 0, 16)))?></p>
<?php endif; ?>
	<dl class="web-order-info">
		<div><dt><?=html_escape(lang('order.order_no'))?></dt><dd><?=html_escape($order['order_no'])?></dd></div>
		<div><dt><?=html_escape(lang('order.status'))?></dt><dd><?=html_escape(lang('order.status_'.$order['status']))?></dd></div>
		<div><dt><?=html_escape(lang('order.created'))?></dt><dd><?=html_escape(substr($order['created_dt'], 0, 16))?></dd></div>
	</dl>
	<section aria-labelledby="order-items">
		<h2 id="order-items"><?=html_escape(lang('order.items'))?></h2>
<?php $this->load->view('web/order/items', ['items' => array_map(function (array $item): array {
	return ['name' => $item['product_name'], 'option' => $item['option_name'], 'price' => $item['unit_price'], 'quantity' => $item['quantity'], 'amount' => $item['amount']];
}, $order['items']), 'itemAmount' => $order['item_amount'], 'shippingFee' => $order['shipping_fee'], 'amount' => $order['total_amount']]); ?>
	</section>
	<section aria-labelledby="order-receiver">
		<h2 id="order-receiver"><?=html_escape(lang('order.receiver'))?></h2>
		<dl class="web-order-info">
<?php foreach (array_keys(Member_order::FIELDS) as $field): if($order[$field] === '') continue; ?>
			<div><dt><?=html_escape(lang('order.'.$field))?></dt><dd><?=html_escape($order[$field])?></dd></div>
<?php endforeach; ?>
		</dl>
	</section>
<?php if($cancelUrl !== ''): ?>
	<form method="post" action="<?=html_escape($cancelUrl)?>" data-order-cancel data-confirm="<?=html_escape(lang('order.cancel_confirm'))?>"
		data-failed="<?=html_escape(lang('order.cancel_failed'))?>" data-limit="<?=html_escape(lang('cart.too_many'))?>" data-login="<?=html_escape(lang('cart.login_again'))?>">
		<input type="hidden" name="order_no" value="<?=html_escape($order['order_no'])?>">
		<button type="submit" class="btn btn-outline-danger" disabled><?=html_escape(lang('order.cancel'))?></button>
		<noscript><p><?=html_escape(lang('order.cancel_needs_script'))?></p></noscript>
	</form>
<?php endif; ?>
	<p class="mt-4" role="status" tabindex="-1" data-order-message></p>
	<p class="mt-6"><a href="<?=html_escape(base_url('orders'))?>"><?=html_escape(lang('order.list_title'))?></a><?php if($isNew): ?> <span aria-hidden="true">·</span> <a href="<?=html_escape(base_url('shop'))?>"><?=html_escape(lang('shop.list'))?></a><?php endif; ?></p>
</div>

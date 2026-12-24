<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 주문서와 주문한 뒤의 화면이 함께 쓰는 상품 줄 [{name, option, price, quantity, amount}] 과 금액. 이스케이프 전이다 */
?>
			<ul role="list">
<?php foreach ($items as $item): ?>
				<li>
					<div>
						<strong><?=html_escape($item['name'])?></strong>
<?php if($item['option'] !== ''): ?>
						<div><?=html_escape(lang('shop.option'))?>: <?=html_escape($item['option'])?></div>
<?php endif; ?>
						<div><?=html_escape(sprintf(lang('order.price_quantity'), Shop_product::formatPrice((int)$item['price']), number_format((int)$item['quantity'])))?></div>
					</div>
					<div><?=html_escape(Shop_product::formatPrice((int)$item['amount']))?></div>
				</li>
<?php endforeach; ?>
			</ul>
			<dl class="web-order-amounts">
				<div><dt><?=html_escape(lang('order.item_amount'))?></dt><dd><?=html_escape(Shop_product::formatPrice((int)$itemAmount))?></dd></div>
				<div><dt><?=html_escape(lang('order.shipping_fee'))?></dt><dd><?=html_escape(Shop_product::formatPrice((int)$shippingFee))?></dd></div>
				<div class="web-order-total"><dt><?=html_escape(lang('order.total_amount'))?></dt><dd><?=html_escape(Shop_product::formatPrice((int)$amount))?></dd></div>
			</dl>

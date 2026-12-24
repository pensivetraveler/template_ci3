<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 내 주문. $list 는 Member_order::getPage() 의 것이고 이스케이프 전이다 */
$pageUrl = function (int $page): string {
	return html_escape(base_url('orders').($page > 1 ? "?page={$page}" : ''));
};
?>
<div class="web-cart web-order">
	<h1><?=html_escape(lang('order.list_title'))?></h1>
<?php if(!$list['count']): ?>
	<p><?=html_escape(lang('order.list_empty'))?></p>
	<p><a href="<?=html_escape(base_url('shop'))?>"><?=html_escape(lang('shop.list'))?></a></p>
<?php else: ?>
	<ul role="list">
<?php foreach ($list['orders'] as $order): ?>
		<li>
			<div>
				<h2 class="web-order-name"><a href="<?=html_escape(base_url('orders/detail/'.$order['order_no']))?>"><?=html_escape($order['others'] > 0 ? sprintf(lang('order.name_others'), $order['name'], number_format($order['others'])) : $order['name'])?></a></h2>
				<div><?=html_escape(lang('order.status_'.$order['status']))?></div>
				<div><?=html_escape(lang('order.order_no'))?> <?=html_escape($order['order_no'])?></div>
				<div><?=html_escape(lang('order.created'))?> <time datetime="<?=html_escape(str_replace(' ', 'T', $order['created_dt']))?>"><?=html_escape(substr($order['created_dt'], 0, 16))?></time></div>
			</div>
			<div><?=html_escape(Shop_product::formatPrice((int)$order['total_amount']))?></div>
		</li>
<?php endforeach; ?>
	</ul>
<?php if($list['pages'] > 1) $this->load->view('builder/layout/page_links', ['pageLinks' => ['page' => $list['page'], 'pages' => $list['pages'], 'url' => $pageUrl, 'label' => lang('Page navigation')]]); ?>
<?php endif; ?>
</div>

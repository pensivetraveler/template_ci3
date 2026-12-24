<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="web-auth">
	<h1 class="mb-6"><?=lang('member.myinfo')?></h1>
	<form method="post" action="<?=html_escape($action)?>" data-auth-form="profile" data-auth-member>
<?php $this->load->view('web/auth/message'); ?>
		<dl class="mb-4">
			<dt><?=lang('user.id')?></dt>
			<dd class="mb-4 text-break"><?=html_escape($loginId)?></dd>
<?php if($email !== ''): ?>
			<dt><?=lang('user.email')?></dt>
			<dd class="mb-4 text-break"><?=html_escape($email)?></dd>
<?php endif; ?>
		</dl>
<?php $this->load->view('web/auth/fields', ['fields' => $fields, 'values' => $values]); ?>
		<button type="submit" class="btn btn-primary w-100"><?=lang('member.save')?></button>
	</form>
	<div data-auth-done tabindex="-1" hidden>
		<p data-auth-notice><?=lang('member.saved')?></p>
		<a class="btn btn-primary w-100" href="<?=html_escape(base_url('myinfo'))?>"><?=lang('member.myinfo')?></a>
	</div>
	<p class="mt-6 mb-0 text-center">
<?php if($hasOrders): ?>
		<a href="<?=html_escape(base_url('orders'))?>"><?=lang('order.list_title')?></a> <span aria-hidden="true">·</span>
<?php endif; ?>
		<a href="<?=html_escape(base_url('myinfo/password'))?>"><?=lang('member.change_password')?></a>
<?php if($canWithdraw): ?>
		<span aria-hidden="true">·</span> <a href="<?=html_escape(base_url('myinfo/withdraw'))?>"><?=lang('member.withdraw')?></a>
<?php endif; ?>
	</p>
</div>

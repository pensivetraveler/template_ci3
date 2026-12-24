<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="web-auth">
	<h1 class="mb-6"><?=lang('member.change_password')?></h1>
	<form method="post" action="<?=html_escape($action)?>" data-auth-form="password" data-auth-member>
<?php $this->load->view('web/auth/message'); ?>
		<p><?=lang('member.change_password_note')?></p>
<?php $this->load->view('web/auth/fields', ['fields' => $fields]); ?>
		<button type="submit" class="btn btn-primary w-100"><?=lang('member.change_password')?></button>
		<p class="mt-6 mb-0 text-center"><a href="<?=html_escape(base_url('myinfo'))?>"><?=lang('member.myinfo')?></a></p>
	</form>
	<div data-auth-done tabindex="-1" hidden>
		<p data-auth-notice><?=lang('member.password_changed')?></p>
		<a class="btn btn-primary w-100" href="<?=html_escape(base_url('myinfo'))?>"><?=lang('member.myinfo')?></a>
	</div>
</div>

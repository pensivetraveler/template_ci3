<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="web-auth">
	<h1 class="mb-6"><?=lang('member.logout')?></h1>
	<form method="post" action="<?=html_escape($action)?>" data-auth-form="logout" data-redirect="<?=html_escape($redirectUrl)?>">
<?php $this->load->view('web/auth/message'); ?>
		<p><?=lang('member.logout_confirm')?></p>
		<button type="submit" class="btn btn-primary w-100"><?=lang('member.logout')?></button>
	</form>
</div>

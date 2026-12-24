<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="web-auth">
	<h1 class="mb-6"><?=lang('member.signup')?></h1>
	<form method="post" action="<?=html_escape($action)?>" data-auth-form="signup">
<?php $this->load->view('web/auth/message'); ?>
<?php $this->load->view('web/auth/fields', ['fields' => $fields]); ?>
		<button type="submit" class="btn btn-primary w-100"><?=lang('member.signup_submit')?></button>
		<p class="mt-6 mb-0 text-center"><?=lang('member.has_account')?> <a href="<?=html_escape($loginUrl)?>"><?=lang('member.login')?></a></p>
	</form>
	<div data-auth-done tabindex="-1" hidden>
		<p data-auth-notice><?=lang('member.signup_done')?></p>
		<a class="btn btn-primary w-100" href="<?=html_escape($loginUrl)?>"><?=lang('member.login')?></a>
	</div>
</div>

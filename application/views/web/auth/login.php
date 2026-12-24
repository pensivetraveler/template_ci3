<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="web-auth">
	<h1 class="mb-6"><?=lang('member.login')?></h1>
	<form method="post" action="<?=html_escape($action)?>" data-auth-form="login" data-redirect="<?=html_escape($redirectUrl)?>">
<?php $this->load->view('web/auth/message'); ?>
<?php $this->load->view('web/auth/fields', ['fields' => $fields]); ?>
		<button type="submit" class="btn btn-primary w-100"><?=lang('member.login')?></button>
	</form>
<?php $this->load->view('web/auth/links', ['links' => $findUrls]); ?>
<?php if($signupUrl !== ''): ?>
	<p class="mt-6 mb-0 text-center"><?=lang('member.no_account')?> <a href="<?=html_escape($signupUrl)?>"><?=lang('member.signup')?></a></p>
<?php endif; ?>
</div>

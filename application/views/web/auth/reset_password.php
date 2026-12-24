<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 메일의 링크로 여는 화면. $token 이 '' 이면 쓸 수 없는 링크다(만료·사용·없는 값을 구별해 알리지 않는다) */
?>
<div class="web-auth">
	<h1 class="mb-6"><?=lang('member.reset_password')?></h1>
<?php if($token === ''): ?>
	<p><?=lang('member.reset_invalid')?></p>
<?php else: ?>
	<form method="post" action="<?=html_escape($action)?>" data-auth-form="reset">
<?php $this->load->view('web/auth/message'); ?>
		<input type="hidden" name="token" value="<?=html_escape($token)?>">
<?php $this->load->view('web/auth/fields', ['fields' => $fields]); ?>
		<button type="submit" class="btn btn-primary w-100"><?=lang('member.change_password')?></button>
	</form>
	<div data-auth-done tabindex="-1" hidden>
		<p data-auth-notice><?=lang('member.reset_done')?></p>
	</div>
<?php endif; ?>
<?php $this->load->view('web/auth/links', ['links' => ['login' => $loginUrl, 'find_password' => $findUrl]]); ?>
</div>

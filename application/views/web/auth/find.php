<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 아이디 찾기와 비밀번호 찾기($name 이 find_id·find_password). 계정이 있는지는 알리지 않고 결과는 메일로만 간다 */
?>
<div class="web-auth">
	<h1 class="mb-6"><?=lang("member.{$name}")?></h1>
	<form method="post" action="<?=html_escape($action)?>" data-auth-form="find">
<?php $this->load->view('web/auth/message'); ?>
		<p><?=lang("member.{$name}_note")?></p>
<?php $this->load->view('web/auth/fields', ['fields' => $fields]); ?>
		<button type="submit" class="btn btn-primary w-100"><?=lang('member.send_mail')?></button>
	</form>
	<div data-auth-done tabindex="-1" hidden>
		<p data-auth-notice><?=lang('member.find_sent')?></p>
	</div>
<?php $this->load->view('web/auth/links', ['links' => $links]); ?>
</div>

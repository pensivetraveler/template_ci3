<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 폼 전체의 오류 안내와 스크립트(web/js/auth.js)가 쓰는 문구 */
?>
		<div class="alert alert-danger" role="alert" data-auth-error data-limit="<?=html_escape(lang('member.too_many'))?>" data-failed="<?=html_escape(lang('member.failed'))?>" hidden></div>
		<noscript><p class="alert alert-warning"><?=lang('member.needs_script')?></p></noscript>

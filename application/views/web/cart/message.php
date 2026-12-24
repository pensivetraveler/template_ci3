<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 결과와 오류를 알리는 자리, 스크립트(web/js/cart.js)가 쓰는 문구. 화면에 하나 */
?>
		<p role="status" data-cart-status></p>
		<p class="alert alert-danger" role="alert" data-cart-error data-failed="<?=html_escape(lang('cart.failed'))?>" data-limit="<?=html_escape(lang('cart.too_many'))?>" data-login="<?=html_escape(lang('cart.login_again'))?>" hidden></p>
		<noscript><p class="alert alert-warning"><?=html_escape(lang('cart.needs_script'))?></p></noscript>

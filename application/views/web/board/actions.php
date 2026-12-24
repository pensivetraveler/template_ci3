<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 게시판 화면의 버튼. $actions 는 write(목록) 또는 remove·list(본인 글)와 고칠 수 있을 때만 edit. 삭제는 POST 로만 되므로 스크립트가 있을 때만 보인다 */
?>
	<div class="builder-actions">
<?php if(isset($actions['write'])): ?>
		<a class="btn btn-primary" href="<?=html_escape($actions['write'])?>"><?=html_escape(lang('post.write'))?></a>
<?php endif; ?>
<?php if(isset($actions['edit'])): ?>
		<a class="btn btn-outline-primary" href="<?=html_escape($actions['edit'])?>"><?=html_escape(lang('post.modify'))?></a>
<?php endif; ?>
<?php if(isset($actions['remove'])): ?>
		<button type="button" class="btn btn-outline-danger" data-post-remove="<?=html_escape($actions['remove'])?>" data-redirect="<?=html_escape($actions['list'])?>" data-confirm="<?=html_escape(lang('post.remove_confirm'))?>" hidden><?=html_escape(lang('post.remove'))?></button>
		<p class="alert alert-danger" role="alert" data-post-error data-failed="<?=html_escape(lang('post.failed'))?>" data-limit="<?=html_escape(lang('post.too_many'))?>" data-login="<?=html_escape(lang('post.login_again'))?>" hidden></p>
<?php endif; ?>
	</div>

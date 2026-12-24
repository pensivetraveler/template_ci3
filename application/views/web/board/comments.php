<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 글 화면의 댓글. $boardComments 는 Board::getComments() 의 것이고 글자는 이스케이프 전이다.
 * 읽기는 스크립트 없이 된다. 쓰기·답글·수정 폼은 board.js 가 아래 template 으로 만들고, 버튼도 스크립트가 있을 때만 보인다
 */
$list = $boardComments;
$pageUrl = function (int $page) use ($list): string {
	return html_escape($list['view'].($page > 1 ? "?comments={$page}" : '').'#comments');
};
$showComment = function (array $comment, bool $isReply) use ($list): void {
	if($comment['isDeleted']): ?>
		<p class="web-comment web-comment-deleted mb-0" id="comment-<?=$comment['id']?>"><?=html_escape(lang('post.comment_deleted'))?></p>
<?php return; endif; ?>
		<article class="web-comment" id="comment-<?=$comment['id']?>" tabindex="-1" aria-label="<?=html_escape(sprintf(lang('post.comment_of'), $comment['author']))?>">
			<p class="web-comment-meta"><strong><?=html_escape($comment['author'])?></strong> <time datetime="<?=html_escape(str_replace(' ', 'T', $comment['created_dt']))?>"><?=html_escape(substr($comment['created_dt'], 0, 16))?></time></p>
			<?php /* 운영 환경은 pre 밖의 줄바꿈을 지운다 (MY_Hooks::compress) */ ?><pre class="web-comment-text" data-comment-text><?=html_escape($comment['content'])?></pre>
<?php if($comment['isMine'] || ($list['isWritable'] && !$isReply)): ?>
			<div class="web-comment-buttons" data-comment-buttons="<?=$comment['id']?>" hidden>
<?php if($list['isWritable'] && !$isReply): ?>
				<button type="button" class="btn btn-sm btn-text-primary" data-comment-reply="<?=html_escape(sprintf(lang('post.comment_reply_to'), $comment['author']))?>"><?=html_escape(lang('post.comment_reply'))?></button>
<?php endif; ?>
<?php if($list['isWritable'] && $comment['isMine']): ?>
				<button type="button" class="btn btn-sm btn-text-primary" data-comment-edit><?=html_escape(lang('post.modify'))?></button>
<?php endif; ?>
<?php if($comment['isMine']): ?>
				<button type="button" class="btn btn-sm btn-text-danger" data-comment-remove><?=html_escape(lang('post.remove'))?></button>
<?php endif; ?>
			</div>
			<p class="alert alert-danger mb-0" role="alert" data-comment-error hidden></p>
<?php endif; ?>
		</article>
<?php };
?>
	<section class="web-comments" id="comments" aria-labelledby="comments-title"<?php if($list['isMember']): ?> data-comments
		data-add="<?=html_escape($list['api'].'add/'.$list['articleId'])?>" data-edit="<?=html_escape($list['api'].'edit/')?>" data-remove="<?=html_escape($list['api'].'remove/')?>"
		data-view="<?=html_escape($list['view'])?>" data-page="<?=$list['page']?>" data-confirm="<?=html_escape(lang('post.comment_remove_confirm'))?>"
		data-write-label="<?=html_escape(lang('post.comment_write'))?>" data-edit-label="<?=html_escape(lang('post.comment_edit'))?>" data-required="<?=html_escape(lang('post.comment_required'))?>"
		data-saved="<?=html_escape(lang('post.comment_saved'))?>" data-removed="<?=html_escape(lang('post.comment_removed'))?>"
		data-failed="<?=html_escape(lang('post.failed'))?>" data-limit="<?=html_escape(lang('post.too_many'))?>" data-login="<?=html_escape(lang('post.login_again'))?>"<?php endif; ?>>
		<h2 class="h5" id="comments-title" tabindex="-1"><?=html_escape(lang('post.comments'))?> <?=number_format($list['count'])?></h2>
<?php if($list['isMember']): ?>
		<p role="status" data-comment-status></p>
<?php endif; ?>
<?php if(!count($list['threads'])): ?>
		<p><?=html_escape(lang('post.comment_empty'))?></p>
<?php else: ?>
		<ol role="list">
<?php foreach ($list['threads'] as $thread): ?>
			<li>
<?php $showComment($thread, false); ?>
<?php if(count($thread['replies'])): ?>
				<ol role="list">
<?php foreach ($thread['replies'] as $reply): ?>
					<li>
<?php $showComment($reply, true); ?>
					</li>
<?php endforeach; ?>
				</ol>
<?php endif; ?>
			</li>
<?php endforeach; ?>
		</ol>
<?php endif; ?>
<?php if($list['pages'] > 1) $this->load->view('builder/layout/page_links', ['pageLinks' => ['page' => $list['page'], 'pages' => $list['pages'], 'url' => $pageUrl, 'label' => lang('post.comment_pages')]]); ?>
<?php if($list['isWritable']): ?>
		<noscript><p class="alert alert-warning"><?=html_escape(lang('post.comment_needs_script'))?></p></noscript>
		<template data-comment-template>
			<form class="web-comment-form" novalidate>
				<label class="form-label d-block"><span data-comment-label></span>
					<textarea class="form-control mt-1" name="content" rows="3" maxlength="<?=Member_comment::MAX_CONTENT?>" required></textarea>
				</label>
				<p class="invalid-feedback mt-0" data-comment-invalid></p>
				<p class="alert alert-danger" role="alert" data-comment-error hidden></p>
				<div class="d-flex gap-2">
					<button type="submit" class="btn btn-primary"><?=html_escape(lang('post.comment_submit'))?></button>
					<button type="button" class="btn btn-outline-primary" data-comment-cancel><?=html_escape(lang('post.cancel'))?></button>
				</div>
			</form>
		</template>
<?php elseif($list['login'] !== ''): ?>
		<p><a href="<?=html_escape($list['login'])?>" rel="nofollow"><?=html_escape(lang('post.comment_login'))?></a></p>
<?php endif; ?>
	</section>

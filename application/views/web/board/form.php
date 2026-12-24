<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 회원의 글쓰기·수정 (web/Board). 보내는 것과 편집기는 public/assets/web/js/board.js 가 맡고, 오류는 {id}-error 에 넣는다.
 * 편집기는 quill 의 기능만 쓴다. 관리자 화면의 모양(snow 테마)은 읽지 않고 theme.css 가 그린다
 */
$formats = [
	['bold', '', '<b>B</b>', 'bold'], ['italic', '', '<i>I</i>', 'italic'], ['underline', '', '<u>U</u>', 'underline'], ['strike', '', '<s>S</s>', 'strike'],
	['header', '2', 'H1', 'heading'], ['header', '3', 'H2', 'subheading'],
	['list', 'ordered', '1.', 'ordered'], ['list', 'bullet', '&bull;', 'bullet'], ['blockquote', '', '&ldquo;&rdquo;', 'quote'], ['link', '', html_escape(lang('post.link')), 'link'],
];
$accept = convert_allowed_types_to_accept($types);
?>
<div class="web-post">
	<h1 class="mb-1"><?=html_escape($heading)?></h1>
	<p class="mb-6"><?=html_escape($board['board_name'])?></p>
	<form method="post" enctype="multipart/form-data" action="<?=html_escape($action)?>" data-post-form data-redirect="<?=html_escape($redirect)?>" novalidate>
		<div class="alert alert-danger" role="alert" data-post-error data-failed="<?=html_escape(lang('post.failed'))?>" data-limit="<?=html_escape(lang('post.too_many'))?>" data-login="<?=html_escape(lang('post.login_again'))?>" hidden></div>
		<noscript><p class="alert alert-warning"><?=html_escape(lang('post.needs_script'))?></p></noscript>

		<div class="mb-4">
			<label class="form-label" for="post-subject"><?=html_escape(lang('article.subject'))?></label>
			<input class="form-control" type="text" id="post-subject" name="subject" value="<?=html_escape($article['subject'])?>" maxlength="<?=Member_article::MAX_SUBJECT?>" required autocomplete="off" aria-describedby="post-subject-error" data-required="<?=html_escape(lang('post.subject_required'))?>">
			<div class="invalid-feedback" id="post-subject-error"></div>
		</div>

		<div class="mb-4">
			<span class="form-label d-block" id="post-content-label"><?=html_escape(lang('article.content'))?></span>
			<div class="web-post-editor" data-post-editor data-link-prompt="<?=html_escape(lang('post.link_prompt'))?>">
				<div class="web-post-toolbar" role="group" aria-label="<?=html_escape(lang('post.toolbar'))?>">
<?php foreach ($formats as [$format, $value, $text, $label]): ?>
					<button type="button" class="ql-<?=$format?>"<?=$value === '' ? '' : ' value="'.$value.'"'?> aria-label="<?=html_escape(lang('post.'.$label))?>" title="<?=html_escape(lang('post.'.$label))?>" aria-pressed="false"><?=$text?></button>
<?php endforeach; ?>
				</div>
				<div id="post-content" class="builder-text"><?=$article['content']?></div>
			</div>
			<div class="form-text" id="post-content-hint"><?=html_escape(lang('post.content_hint'))?></div>
			<div class="invalid-feedback" id="post-content-error"></div>
		</div>

<?php if(count($article['files'])): ?>
		<fieldset class="mb-4">
			<legend class="form-label"><?=html_escape(lang('post.remove_files'))?></legend>
<?php foreach ($article['files'] as $file): $id = 'post-file-'.$file['file_id']; ?>
			<div class="form-check">
				<input class="form-check-input" type="checkbox" id="<?=$id?>" name="delete_files[]" value="<?=$file['file_id']?>">
				<label class="form-check-label text-break" for="<?=$id?>"><?=html_escape($file['name'])?></label>
			</div>
<?php endforeach; ?>
		</fieldset>
<?php endif; ?>

		<div class="mb-6">
			<label class="form-label" for="post-uploads"><?=html_escape(lang('article.uploads'))?></label>
			<input class="form-control" type="file" id="post-uploads" name="uploads[]" multiple accept="<?=html_escape($accept)?>" aria-describedby="post-uploads-hint post-uploads-error"
				data-max-files="<?=$board['attach_max']?>" data-max-uploads="<?=$maxUploads?>" data-max-size="<?=$maxSize?>" data-max-post="<?=$maxPost?>"
				data-too-many="<?=html_escape(sprintf(lang('post.files_max'), min($board['attach_max'], $maxUploads)))?>" data-too-big="<?=html_escape(lang('post.file_size'))?>" data-too-large="<?=html_escape(lang('post.too_large'))?>">
			<div class="form-text" id="post-uploads-hint"><?=html_escape(sprintf(lang('post.files_hint'), str_replace('|', ', ', $types), get_file_size($maxSize, true), $board['attach_max']))?></div>
			<div class="invalid-feedback" id="post-uploads-error"></div>
		</div>

		<div class="d-flex gap-2">
			<button type="submit" class="btn btn-primary"><?=html_escape(lang('post.save'))?></button>
			<a class="btn btn-outline-primary" href="<?=html_escape($cancel)?>"><?=html_escape(lang('post.cancel'))?></a>
		</div>
	</form>
</div>

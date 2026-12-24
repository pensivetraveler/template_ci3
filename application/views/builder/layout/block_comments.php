<?php
/**
 * 댓글 블록(block.comments). 상세 틀(view_*.php)이 품거나 widgets 화면에 혼자 놓인다.
 * 요소는 data-comment 로만 찾는다 (class/BuilderComments.js). 댓글 내용은 화면이 API 로 받아 글자로 넣는다
 */
?>
<div class="card<?=empty($isComments)?'':' mt-4'?> comment-block" data-widget="<?=$commentWidgetId?>">
	<div class="card-header">
		<?php
		echo form_open('', [
			'id' => $commentWidgetId.'-form',
			'class' => "needs-validation",
			'data-no-submit' => 'true',
		], [
			'_mode' => 'add',
			'_event' => '',
			'comment_id' => '',
			// 댓글이 달린 레코드의 키. 값은 화면이 그 블록의 KEY 로 채운다
			$commentField => '',
			'depth' => 0,
			'parent_id' => 0,
		]);
		?>
		<div class="mb-4">
			<h6 class="mb-0"><?=html_escape($commentTitle)?></h6>
		</div>
		<div class="row form-validation-unit">
			<div class="target-comment-wrap" data-comment="target" data-loaded="false">
				<div class="d-flex justify-content-between rounded-2">
					<p class="m-0">'<span data-comment="target-content"></span>'에 대한 <span data-comment="target-action"></span></p>
					<button type="button" class="btn btn-dark rounded-circle p-0 w-px-20 h-px-20 btn-write-cancel">x</button>
				</div>
			</div>
			<div class="d-flex justify-content-between">
				<input type="text" class="form-control me-4" placeholder="댓글 입력" name="content" required="required">
				<button class="btn btn-primary w-px-100"><?=lang('Submit')?></button>
			</div>
		</div>
		<?php
		echo form_close();
		?>
	</div>
	<div class="card-body">
		<ul class="border rounded-4 py-2 px-6 list-unstyled mb-0 comment-list" data-comment="list"></ul>
	</div>
</div>

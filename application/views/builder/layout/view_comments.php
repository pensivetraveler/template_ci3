<div class="card mt-4" id="comment-container">
	<div class="card-header">
		<?php
		echo form_open('', [
			'id' => 'formComment',
			'class' => "needs-validation",
			'data-no-submit' => 'true',
		], [
			'_mode' => 'add',
			'_event' => '',
			'comment_id' => '',
			// $identifier 는 식별자 항목 목록(prepareViewData) — 게시글은 article_id 하나
			'article_id' => set_admin_form_value('article_id', '', null, false),
			'depth' => 0,
			'parent_id' => 0,
		]);
		?>
		<div class="mb-4">
			<h6 class="mb-0"><?=lang('Comments')?></h6>
		</div>
		<div class="row form-validation-unit">
			<div class="target-comment-wrap" data-loaded="false">
				<div class="d-flex justify-content-between rounded-2">
					<p class="m-0">'<span id="target-comment-content"></span>'에 대한 <span id="target-comment-action"></span></p>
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
		<ul class="border rounded-4 py-2 px-6 list-unstyled mb-0" id="comment-list"></ul>
	</div>
</div>

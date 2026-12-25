<?php /** 고칠 수 있는 사용자 페이지와 사이트 공통 모양 (controllers/admin/PageEditor.php) */ ?>
<h4 class="mb-2"><?=html_escape($text['screens'])?></h4>
<p class="mb-6"><?=html_escape($text['screens_help'])?></p>
<?php if($site !== null): ?>
<div class="card mb-6">
	<div class="card-body d-flex flex-wrap align-items-center gap-2 py-4">
		<div class="flex-grow-1">
			<a class="fw-medium" href="<?=html_escape($site['href'])?>"><?=html_escape($text['site']['title'])?></a>
			<span class="text-body-secondary ms-2"><?=html_escape($text['site']['help'])?></span>
		</div>
		<?php if($site['saved'] !== null): ?>
		<span class="badge bg-label-warning"><?=html_escape(str_replace('{time}', substr($site['saved'], 0, 16), $text['has_draft']))?></span>
		<?php endif; ?>
	</div>
</div>
<?php endif; ?>
<div class="card">
	<ul class="list-group list-group-flush">
		<?php foreach ($screens as $screen): ?>
		<li class="list-group-item d-flex flex-wrap align-items-center gap-2 py-4">
			<div class="flex-grow-1">
				<a class="fw-medium" href="<?=html_escape($screen['href'])?>"><?=html_escape($screen['title'])?></a>
				<span class="text-body-secondary ms-2"><?=html_escape($screen['path'])?></span>
			</div>
			<?php if($screen['drift'] > 0): ?>
			<span class="badge bg-label-danger"><?=html_escape(str_replace('{n}', $screen['drift'], $text['has_drift']))?></span>
			<?php endif; ?>
			<?php if($screen['published'] !== null): ?>
			<span class="badge bg-label-success"><?=html_escape(str_replace('{time}', substr($screen['published'], 0, 16), $text['has_published']))?></span>
			<?php endif; ?>
			<?php if($screen['saved'] !== null): ?>
			<span class="badge bg-label-warning"><?=html_escape(str_replace('{time}', substr($screen['saved'], 0, 16), $text['has_draft']))?></span>
			<?php endif; ?>
		</li>
		<?php endforeach; ?>
	</ul>
</div>

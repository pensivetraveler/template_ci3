<?php
/**
 * 편집 화면의 틀 (controllers/admin/PageEditor.php). 초안의 값은 여기서 그리지 않고 브라우저가 textContent·value 로 넣는다.
 * $previewPages 는 사이트 공통 모양(traits/PageEditorSiteTrait.php)일 때만 있다: 구조 대신 고칠 곳의 목록, 미리볼 페이지 고르기
 * $isPublish 는 고객사 단계다: 블록을 옮기거나 넣는 버튼이 없고 "적용" 대신 게시·이력이 있다
 * 동작: public/assets/builder/js/editor/
 */
$isSite = isset($previewPages);
$isPublish = $isPublish ?? false;
$t = function (string $key) use ($text): string { return html_escape($text[$key]); };
?>
<div class="page-editor" id="page-editor" data-pane="tree">
	<header class="editor-bar">
		<a class="btn btn-sm btn-text-secondary" href="<?=html_escape(base_url('admin/pageEditor'))?>"><i class="ri-arrow-left-line me-1" aria-hidden="true"></i><?=$t('back')?></a>
		<h1 class="editor-title"><?=html_escape($screenTitle)?> <small><?=html_escape($screenPath)?></small></h1>
		<div class="btn-group btn-group-sm" role="group" aria-label="<?=$t('history')?>">
			<button type="button" class="btn btn-outline-secondary" data-editor="undo" aria-label="<?=$t('undo')?>" title="<?=$t('undo')?> (Ctrl/⌘+Z)" aria-disabled="true"><i class="ri-arrow-go-back-line" aria-hidden="true"></i></button>
			<button type="button" class="btn btn-outline-secondary" data-editor="redo" aria-label="<?=$t('redo')?>" title="<?=$t('redo')?> (Ctrl/⌘+Shift+Z)" aria-disabled="true"><i class="ri-arrow-go-forward-line" aria-hidden="true"></i></button>
		</div>
		<div class="btn-group btn-group-sm" role="group" aria-label="<?=$t('device')?>">
			<?php foreach (['phone' => 375, 'tablet' => 768, 'desktop' => 1280] as $name => $width): ?>
			<button type="button" class="btn btn-outline-secondary<?=$name === 'desktop' ? ' active' : ''?>" data-device="<?=$width?>" aria-pressed="<?=$name === 'desktop' ? 'true' : 'false'?>"><?=$t("device_{$name}")?></button>
			<?php endforeach; ?>
		</div>
		<span class="editor-status" id="editor-status" role="status"></span>
		<div class="editor-actions">
			<button type="button" class="btn btn-sm btn-text-danger" data-editor="discard"><?=$t('discard')?></button>
<?php if($isPublish): ?>
			<button type="button" class="btn btn-sm btn-outline-primary" data-editor="versions"><?=$t('versions')?></button>
			<button type="button" class="btn btn-sm btn-primary" data-editor="publish"><?=$t('publish_action')?></button>
<?php else: ?>
			<button type="button" class="btn btn-sm btn-outline-primary" data-editor="download"><?=$t('download')?></button>
			<button type="button" class="btn btn-sm btn-primary" data-editor="apply"><?=$t('apply')?></button>
<?php endif; ?>
		</div>
	</header>

	<div class="editor-notice" id="editor-notice" role="alert"></div>

	<div class="editor-panes btn-group btn-group-sm" role="group" aria-label="<?=$t('panes')?>">
		<?php foreach (['tree', 'preview', 'panel'] as $name): ?>
		<button type="button" class="btn btn-outline-secondary<?=$name === 'tree' ? ' active' : ''?>" data-pane-button="<?=$name?>" aria-pressed="<?=$name === 'tree' ? 'true' : 'false'?>"><?=$isSite && $name === 'tree' ? html_escape($text['site']['pane_tree']) : $t("pane_{$name}")?></button>
		<?php endforeach; ?>
	</div>

	<div class="editor-body">
		<section class="editor-side" aria-labelledby="editor-tree-title">
			<h2 id="editor-tree-title"><?=$isSite ? html_escape($text['site']['pane_tree']) : $t('pane_tree')?></h2>
<?php if($isSite): ?>
			<ul class="editor-tree" id="editor-tree" aria-labelledby="editor-tree-title"></ul>
			<p class="editor-help"><?=html_escape($text['site']['scope'])?></p>
<?php else: ?>
			<ul class="editor-tree" id="editor-tree" role="tree" aria-labelledby="editor-tree-title" aria-describedby="editor-tree-help"></ul>
<?php if($isPublish): ?>
			<p class="editor-help" id="editor-tree-help"><?=$t('tree_help')?></p>
<?php else: ?>
			<div class="editor-tools" role="group" aria-label="<?=$t('tools')?>">
				<button type="button" class="btn btn-sm btn-outline-secondary" data-editor="up"><?=$t('up')?></button>
				<button type="button" class="btn btn-sm btn-outline-secondary" data-editor="down"><?=$t('down')?></button>
				<button type="button" class="btn btn-sm btn-outline-secondary" data-editor="duplicate"><?=$t('duplicate')?></button>
				<button type="button" class="btn btn-sm btn-outline-danger" data-editor="remove"><?=$t('remove')?></button>
			</div>
			<p class="editor-help" id="editor-tree-help"><?=$t('tree_help')?></p>
			<h2 id="editor-add-title"><?=$t('add')?></h2>
			<div class="editor-add" id="editor-add" role="group" aria-labelledby="editor-add-title"></div>
			<p class="editor-help mt-4"><?=$t('site_hint')?> <a href="<?=html_escape(base_url('admin/pageEditor?class=_site'))?>"><?=html_escape($text['site']['title'])?></a></p>
<?php endif; ?>
<?php endif; ?>
		</section>
		<section class="editor-preview" aria-label="<?=$t('pane_preview')?>">
<?php if($isSite): ?>
			<div class="editor-page">
				<label for="editor-page"><?=html_escape($text['site']['page'])?></label>
				<select class="form-select form-select-sm" id="editor-page">
					<?php foreach ($previewPages as $index => $page): ?>
					<option value="<?=$index?>"><?=html_escape($page['title'])?></option>
					<?php endforeach; ?>
				</select>
			</div>
<?php endif; ?>
			<p class="editor-preview-note" id="editor-preview-note"></p>
			<div class="editor-stage" id="editor-stage"><iframe id="editor-frame" title="<?=$t('frame')?>" tabindex="-1"></iframe></div>
		</section>
		<section class="editor-panel" aria-labelledby="editor-panel-title">
			<h2 id="editor-panel-title" tabindex="-1"></h2>
			<div id="editor-panel"></div>
		</section>
	</div>

	<p class="visually-hidden" id="editor-live" aria-live="polite"></p>

	<dialog class="editor-dialog" id="editor-dialog" aria-labelledby="editor-dialog-title">
		<h2 id="editor-dialog-title"></h2>
		<div id="editor-dialog-body"></div>
		<div class="editor-dialog-buttons" id="editor-dialog-buttons"></div>
	</dialog>
</div>

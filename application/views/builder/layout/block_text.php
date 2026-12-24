<?php
/** 제목과 글(block.text). html 은 여기서 정화한다 — 설정은 그릴 때 검사되지 않는다 */
$level = get_block_option('block.text', 'level', $settings);
$heading = get_block_text($settings['title'] ?? '');
$html = is_string($settings['html'] ?? null) ? sanitize_rich_html($settings['html']) : '';
?>
<div class="builder-text text-<?=get_block_option('block.text', 'align', $settings)?>" data-widget="<?=$blockId?>">
<?php if($heading !== ''): ?>
	<<?=$level?>><?=html_escape($heading)?></<?=$level?>>
<?php endif; ?>
<?=$html?>

</div>

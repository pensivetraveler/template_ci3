<?php
/**
 * 공개 레코드 하나(block.record). $record {title, text, image, alt, html}: 글자는 이스케이프 전, 주소는 검사 전이고 html 만 정화한 것이다
 */
$level = get_block_option('block.record', 'level', $settings);
$image = get_block_url($record['image'], 'image');
?>
<div class="builder-text" data-widget="<?=$blockId?>">
<?php if($record['title'] !== ''): ?>
	<<?=$level?>><?=html_escape($record['title'])?></<?=$level?>>
<?php endif; ?>
<?php if($image !== ''): ?>
	<p><img src="<?=html_escape($image)?>" alt="<?=html_escape($record['alt'])?>"></p>
<?php endif; ?>
<?php if($record['text'] !== ''): ?>
	<p><?=nl2br(html_escape($record['text']), false)?></p>
<?php endif; ?>
<?=$record['html']?>

</div>

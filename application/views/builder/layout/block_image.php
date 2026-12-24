<?php
/** 이미지(block.image). 쓸 수 없는 주소면 그리지 않고, 대체 글이 없으면 링크를 걸지 않는다(이름 없는 링크가 된다) */
$src = get_block_url($settings['src'] ?? '', 'image');
if($src === '') return;
$alt = get_block_text($settings['alt'] ?? '');
$link = $alt === '' ? '' : get_block_url($settings['link'] ?? '');
$ratio = get_block_option('block.image', 'ratio', $settings);
$size = '';
foreach (['width', 'height'] as $name) {
	if(is_int($settings[$name] ?? null) && $settings[$name] > 0) $size .= " {$name}=\"{$settings[$name]}\"";
}
?>
<div class="builder-image" data-widget="<?=$blockId?>">
<?php if($link !== ''): ?><a class="d-block"<?=get_block_link_attributes($link, $settings['new_tab'] ?? false)?>><?php endif; ?>
<?php if($ratio !== ''): ?>
	<span class="ratio ratio-<?=$ratio?> d-block"><img src="<?=html_escape($src)?>" alt="<?=html_escape($alt)?>"></span>
<?php else: ?>
	<img class="img-fluid" src="<?=html_escape($src)?>" alt="<?=html_escape($alt)?>"<?=$size?>>
<?php endif; ?>
<?php if($link !== ''): ?></a><?php endif; ?>
</div>

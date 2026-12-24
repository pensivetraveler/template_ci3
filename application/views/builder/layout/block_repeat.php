<?php
/** 카드 반복(block.repeat). 카드 전체가 링크일 때도 링크의 이름은 제목이다 */
$items = is_array($settings['items'] ?? null) ? array_filter($settings['items'], 'is_array') : [];
$isCard = get_block_option('block.repeat', 'card', $settings) === 'card';
$level = get_block_option('block.repeat', 'level', $settings);
$ratio = get_block_option('block.repeat', 'ratio', $settings);
$column = [1 => 'col-12', 2 => 'col-12 col-md-6', 3 => 'col-12 col-md-6 col-lg-4', 4 => 'col-12 col-md-6 col-lg-3'][get_block_option('block.repeat', 'columns', $settings)];
?>
<ul class="builder-repeat row g-6 list-unstyled mb-0" role="list" data-widget="<?=$blockId?>">
<?php foreach ($items as $item):
	$title = get_block_text($item['title'] ?? '');
	if($title === '') continue;
	$text = get_block_text($item['text'] ?? '');
	$image = get_block_url($item['image'] ?? '', 'image');
	$url = get_block_url($item['url'] ?? '');
?>
	<li class="<?=$column?>">
		<div class="<?=$isCard ? 'card' : 'position-relative'?> h-100">
<?php if($image !== ''): ?>
			<div class="ratio ratio-<?=$ratio?> overflow-hidden <?=$isCard ? 'card-img-top' : 'rounded mb-4'?>"><img src="<?=html_escape($image)?>" alt="<?=html_escape(get_block_text($item['alt'] ?? ''))?>"></div>
<?php endif; ?>
			<div<?=$isCard ? ' class="card-body"' : ''?>>
				<<?=$level?> class="h5 mb-2"><?php if($url !== ''): ?><a class="stretched-link"<?=get_block_link_attributes($url, $item['new_tab'] ?? false)?>><?=html_escape($title)?></a><?php else: ?><?=html_escape($title)?><?php endif; ?></<?=$level?>>
<?php if($text !== ''): ?>
				<p class="mb-0"><?=nl2br(html_escape($text), false)?></p>
<?php endif; ?>
			</div>
		</div>
	</li>
<?php endforeach; ?>
</ul>

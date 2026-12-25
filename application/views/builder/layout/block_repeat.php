<?php
/**
 * 카드 반복(block.repeat). 카드 전체가 링크일 때도 링크의 이름은 제목이다
 * $items: 설정에 적은 항목 또는 공개 리소스의 행을 같은 모양으로 만든 것(prepareBlockRepeat). 글자는 이스케이프 전, 주소는 검사 전이다
 * $list: 공개 리소스일 때만. 쪽·검색이 없는 목록은 {pages: 1, search: ''} 뿐이다
 * 화면 컨트롤러가 더할 수 있는 것(web/Shop): $list['before'](목록 위의 HTML), 항목의 no_image(이미지가 없을 때 그 자리에 보일 글)
 */
$list = $list ?? null;
$isCard = get_block_option('block.repeat', 'card', $settings) === 'card';
$level = get_block_option('block.repeat', 'level', $settings);
$ratio = get_block_option('block.repeat', 'ratio', $settings);
$column = [1 => 'col-12', 2 => 'col-12 col-md-6', 3 => 'col-12 col-md-6 col-lg-4', 4 => 'col-12 col-md-6 col-lg-3'][get_block_option('block.repeat', 'columns', $settings)];
$pageUrl = function (int $page) use ($list): string {
	$query = http_build_query($list['query'] + ($page > 1 ? ['page' => $page] : []), '', '&', PHP_QUERY_RFC3986);
	return html_escape($list['url'].($query === '' ? '' : "?{$query}"));
};
?>
<?php if($list !== null): ?>
<div data-widget="<?=$blockId?>">
<?=$list['before'] ?? ''?>

<?php if(!empty($list['hasSearch'])): ?>
<form class="builder-list-search mb-6" method="get" action="<?=html_escape($list['url'])?>" role="search">
	<label class="visually-hidden" for="<?=$blockId?>-search"><?=html_escape(lang('Search'))?></label>
	<input class="form-control" type="search" id="<?=$blockId?>-search" name="search" value="<?=html_escape($list['search'])?>" maxlength="<?=Public_reader::MAX_SEARCH_LENGTH?>">
<?php foreach (array_intersect_key($list['query'], ['sort' => 1, 'draft' => 1, 'site_draft' => 1]) as $name => $value): ?>
	<input type="hidden" name="<?=$name?>" value="<?=html_escape($value)?>">
<?php endforeach; ?>
	<button class="btn btn-primary flex-shrink-0" type="submit"><?=html_escape(lang('Search'))?></button>
</form>
<?php endif; ?>
<?php if(!count($items)): ?>
<p class="builder-list-empty mb-0" role="status"><?=html_escape(lang($list['search'] === '' ? 'No data to display' : 'No matching results'))?></p>
<?php endif; ?>
<?php endif; ?>
<?php if($list === null || count($items)): ?>
<ul class="builder-repeat row g-6 list-unstyled mb-0" role="list"<?=$list === null ? " data-widget=\"{$blockId}\"" : ''?>>
<?php foreach (array_values($items) as $index => $item):
	['title' => $title, 'text' => $text] = $item;
	if($title === '') continue;
	$image = get_block_url($item['image'] ?? '', 'image');
	$url = get_block_url($item['url'] ?? '');
?>
	<li class="<?=$column?>">
		<div class="<?=$isCard ? 'card' : 'position-relative'?> h-100">
<?php if($image !== ''): ?>
			<div class="ratio ratio-<?=$ratio?> overflow-hidden <?=$isCard ? 'card-img-top' : 'rounded mb-4'?>"><img src="<?=html_escape($image)?>" alt="<?=html_escape($item['alt'])?>"<?=$list !== null && $index >= 4 ? ' loading="lazy"' : ''?>></div>
<?php elseif(($item['no_image'] ?? '') !== ''): ?>
			<div class="ratio ratio-<?=$ratio?> overflow-hidden <?=$isCard ? 'card-img-top' : 'rounded mb-4'?>" aria-hidden="true"><div class="builder-no-image"><?=html_escape($item['no_image'])?></div></div>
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
<?php endif; ?>
<?php if($list !== null): ?>
<?php if($list['pages'] > 1): ?>
<?php $this->load->view('builder/layout/page_links', ['pageLinks' => ['page' => $list['page'], 'pages' => $list['pages'], 'url' => $pageUrl, 'label' => lang('Page navigation')]]); ?>
<?php endif; ?>
</div>
<?php endif; ?>

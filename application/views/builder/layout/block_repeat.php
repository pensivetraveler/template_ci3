<?php
/**
 * 카드 반복(block.repeat). 카드 전체가 링크일 때도 링크의 이름은 제목이다
 * $items: 설정에 적은 항목 또는 공개 리소스의 행을 같은 모양으로 만든 것(prepareBlockRepeat). 글자는 이스케이프 전, 주소는 검사 전이다
 * $list: 공개 리소스일 때만. 쪽·검색이 없는 목록은 {pages: 1, search: ''} 뿐이다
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
<?php if(!empty($list['hasSearch'])): ?>
<form class="builder-list-search mb-6" method="get" action="<?=html_escape($list['url'])?>" role="search">
	<label class="visually-hidden" for="<?=$blockId?>-search"><?=html_escape(lang('Search'))?></label>
	<input class="form-control" type="search" id="<?=$blockId?>-search" name="search" value="<?=html_escape($list['search'])?>" maxlength="<?=Public_reader::MAX_SEARCH_LENGTH?>">
<?php foreach (array_intersect_key($list['query'], ['sort' => 1, 'draft' => 1]) as $name => $value): ?>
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
<?php foreach ($items as $item):
	['title' => $title, 'text' => $text] = $item;
	if($title === '') continue;
	$image = get_block_url($item['image'] ?? '', 'image');
	$url = get_block_url($item['url'] ?? '');
?>
	<li class="<?=$column?>">
		<div class="<?=$isCard ? 'card' : 'position-relative'?> h-100">
<?php if($image !== ''): ?>
			<div class="ratio ratio-<?=$ratio?> overflow-hidden <?=$isCard ? 'card-img-top' : 'rounded mb-4'?>"><img src="<?=html_escape($image)?>" alt="<?=html_escape($item['alt'])?>"></div>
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
<nav class="mt-6" aria-label="<?=html_escape(lang('Page navigation'))?>">
	<ul class="pagination builder-list-pages">
<?php if($list['page'] > 1): ?>
		<li class="page-item"><a class="page-link" rel="prev" href="<?=$pageUrl($list['page'] - 1)?>"><?=html_escape(lang('Previous page'))?></a></li>
<?php endif; ?>
<?php foreach (get_page_numbers($list['page'], $list['pages']) as $number): ?>
<?php if($number === 0): ?>
		<li class="page-item" aria-hidden="true">…</li>
<?php elseif($number === $list['page']): ?>
		<li class="page-item active"><a class="page-link" aria-current="page" href="<?=$pageUrl($number)?>"><?=$number?></a></li>
<?php else: ?>
		<li class="page-item"><a class="page-link" href="<?=$pageUrl($number)?>"><?=$number?></a></li>
<?php endif; ?>
<?php endforeach; ?>
<?php if($list['page'] < $list['pages']): ?>
		<li class="page-item"><a class="page-link" rel="next" href="<?=$pageUrl($list['page'] + 1)?>"><?=html_escape(lang('Next page'))?></a></li>
<?php endif; ?>
	</ul>
</nav>
<?php endif; ?>
</div>
<?php endif; ?>

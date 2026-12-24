<?php
/** 쪽 번호 줄 (block.repeat, web/board/comments). $pageLinks {page, pages, label, url}. url(쪽) 은 이스케이프한 주소를 돌려준다 */
['page' => $page, 'pages' => $pages, 'label' => $label, 'url' => $pageUrl] = $pageLinks;
?>
<nav class="mt-6" aria-label="<?=html_escape($label)?>">
	<ul class="pagination builder-list-pages">
<?php if($page > 1): ?>
		<li class="page-item"><a class="page-link" rel="prev" href="<?=$pageUrl($page - 1)?>"><?=html_escape(lang('Previous page'))?></a></li>
<?php endif; ?>
<?php foreach (get_page_numbers($page, $pages) as $number): ?>
<?php if($number === 0): ?>
		<li class="page-item" aria-hidden="true">…</li>
<?php elseif($number === $page): ?>
		<li class="page-item active"><a class="page-link" aria-current="page" href="<?=$pageUrl($number)?>"><?=$number?></a></li>
<?php else: ?>
		<li class="page-item"><a class="page-link" href="<?=$pageUrl($number)?>"><?=$number?></a></li>
<?php endif; ?>
<?php endforeach; ?>
<?php if($page < $pages): ?>
		<li class="page-item"><a class="page-link" rel="next" href="<?=$pageUrl($page + 1)?>"><?=html_escape(lang('Next page'))?></a></li>
<?php endif; ?>
	</ul>
</nav>

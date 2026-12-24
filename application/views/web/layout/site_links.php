<?php /** 메뉴·바닥글의 링크 목록. $links 는 get_site_links() 가 고른 것, $linksClass 는 목록의 클래스 */ ?>
<ul class="builder-site-links <?=$linksClass?>" role="list">
<?php foreach ($links as $link): ?>
	<li><a<?=get_block_link_attributes($link['url'], $link['new_tab'])?><?=$link['isCurrent'] ? ' aria-current="page"' : ''?>><?=html_escape($link['text'])?></a></li>
<?php endforeach; ?>
</ul>

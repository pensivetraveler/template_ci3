<?php
/** 링크 버튼(block.button). 글자나 쓸 수 있는 주소가 없으면 그리지 않는다 */
$text = get_block_text($settings['text'] ?? '');
$url = get_block_url($settings['url'] ?? '');
if($text === '' || $url === '') return;
?>
<div class="text-<?=get_block_option('block.button', 'align', $settings)?>" data-widget="<?=$blockId?>">
	<a class="btn btn-<?=get_block_option('block.button', 'style', $settings)?>"<?=get_block_link_attributes($url, $settings['new_tab'] ?? false)?>><?=html_escape($text)?></a>
</div>

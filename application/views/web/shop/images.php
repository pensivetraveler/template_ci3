<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 상품 상세의 이미지. $images [{url, alt}] 의 첫째를 크게, 나머지는 원본으로 가는 작은 이미지. 대체 글이 없으면 상품 이름으로 만든다 */
$images = array_values(array_filter($images, function (array $image): bool { return get_block_url($image['url'], 'image') !== ''; }));
?>
<div class="web-shop-images">
<?php if(!count($images)): ?>
	<div class="ratio ratio-1x1" aria-hidden="true"><div class="builder-no-image"><?=html_escape(lang('shop.no_image'))?></div></div>
<?php endif; ?>
<?php foreach ($images as $index => $image):
	$url = html_escape(get_block_url($image['url'], 'image'));
	$alt = trim($image['alt']) !== '' ? $image['alt'] : ($index === 0 ? $productName : sprintf(lang('shop.image_name'), $productName, $index + 1));
?>
<?php if($index === 0): ?>
	<div class="ratio ratio-1x1"><img src="<?=$url?>" alt="<?=html_escape($alt)?>"></div>
<?php if(count($images) > 1): ?>
	<ul aria-label="<?=html_escape(lang('shop.more_images'))?>">
<?php endif; ?>
<?php else: ?>
		<li><a href="<?=$url?>"><span class="ratio ratio-1x1 d-block"><img src="<?=$url?>" alt="<?=html_escape($alt)?>" loading="lazy"></span></a></li>
<?php endif; ?>
<?php endforeach; ?>
<?php if(count($images) > 1): ?>
	</ul>
<?php endif; ?>
</div>

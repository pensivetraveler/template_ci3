<?php
/**
 * 공개 레코드 하나(block.record). $record {title, text, image, alt, html, files, back}: 글자는 이스케이프 전, 주소는 검사 전이고 html 만 정화한 것이다.
 * 화면 컨트롤러가 더할 수 있는 것(web/Board·web/Shop): author(글쓴이로 보일 이름), actions(제목 아래의 HTML), images(이미지 자리의 HTML), comments(맨 아래 댓글의 HTML)
 */
$level = get_block_option('block.record', 'level', $settings);
$image = get_block_url($record['image'], 'image');
$filesLevel = 'h'.((int)substr($level, 1) + 1);
?>
<div class="builder-text" data-widget="<?=$blockId?>">
<?php if($record['title'] !== ''): ?>
	<<?=$level?>><?=html_escape($record['title'])?></<?=$level?>>
<?php endif; ?>
<?php if(($record['author'] ?? '') !== ''): ?>
	<p class="builder-author"><?=html_escape(lang('post.author'))?>: <?=html_escape($record['author'])?></p>
<?php endif; ?>
<?=$record['actions'] ?? ''?>
<?php if($image !== ''): ?>
	<p><img src="<?=html_escape($image)?>" alt="<?=html_escape($record['alt'])?>"></p>
<?php endif; ?>
<?=$record['images'] ?? ''?>

<?php if($record['text'] !== ''): ?>
	<p><?=nl2br(html_escape($record['text']), false)?></p>
<?php endif; ?>
<?=$record['html']?>

<?php if(count($record['files'])): ?>
	<section class="builder-files" aria-labelledby="<?=$blockId?>-files">
		<<?=$filesLevel?> class="h6" id="<?=$blockId?>-files"><?=html_escape(lang('Attachments'))?></<?=$filesLevel?>>
		<ul>
<?php foreach ($record['files'] as $file): ?>
			<li><a href="<?=html_escape(base_url($file['url']))?>" rel="nofollow"><?=html_escape($file['name'])?></a></li>
<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>
<?php if($record['back'] !== ''): ?>
	<p class="builder-back"><a href="<?=html_escape(base_url($record['back']))?>"><?=html_escape(lang('Back to list'))?></a></p>
<?php endif; ?>
<?=$record['comments'] ?? ''?>
</div>

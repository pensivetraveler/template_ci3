<?php /* 로그 화면 (category list · type log). 내용은 블록 block.log-list */ ?>
<div class="row g-6 mb-6">
	<nav aria-label="breadcrumb">
		<ol class="breadcrumb breadcrumb-custom-icon"><?=get_breadcrumbs($titleList)?></ol>
	</nav>
</div>
<div class="row g-6 position-relative">
	<div class="col-12">
<?php builder_view("{$platformName}/layout/block_log") ?>
	</div>
</div>

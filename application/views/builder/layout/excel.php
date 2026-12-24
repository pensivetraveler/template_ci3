<?php /* 엑셀 가져오기 화면. 내용은 블록 block.excel-import */ ?>
<div class="row g-6 mb-6">
	<nav aria-label="breadcrumb">
		<ol class="breadcrumb breadcrumb-custom-icon"><?=get_breadcrumbs($titleList)?></ol>
	</nav>
</div>
<div class="row g-6 mb-6">
<?php builder_view("{$platformName}/layout/block_excel") ?>
</div>

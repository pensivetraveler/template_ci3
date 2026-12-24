<?php
/**
 * 오프캔버스(옆에서 나오는 창) 틀 (목록의 옆 폼 block_list.php, fragment 의 layout=offcanvas). 변수는 frame_modal.php 와 같고 바닥글은 없다
 */
?>
<div
		class="offcanvas offcanvas-end<?=empty($frameClass) ? '' : ' '.$frameClass?>"
		tabindex="-1"
		id="<?=$frameId?>"
		<?=_attributes_to_string($frameAttributes ?? [])?>
		aria-labelledby="<?=$frameLabelId?>">
	<div class="offcanvas-header border-bottom">
		<h5 class="offcanvas-title" id="<?=$frameLabelId?>"><?=html_escape($frameTitle)?></h5>
		<button
				inert
				type="button"
				class="btn-close text-reset"
				data-bs-dismiss="offcanvas"
				aria-label="Close"></button>
	</div>
	<div class="offcanvas-body flex-grow-1">
		<?=$frameBody?>
	</div>
</div>

<?php
/**
 * 모달 틀. 블록·상세를 담는다 (목록의 모달 상세 view_modal.php, fragment 의 layout=modal). docs/builder/components.md 7-2
 *   $frameId 요소 id, $frameLabelId 제목 id, $frameTitle 제목(글자), $frameBody·$frameFooter HTML (바닥글은 없으면 그리지 않음)
 *   $frameClass 더할 클래스, $frameAttributes 더할 속성, $frameDialogClass 크기·위치 클래스
 */
?>
<div class="modal fade<?=empty($frameClass) ? '' : ' '.$frameClass?>" id="<?=$frameId?>"<?=_attributes_to_string($frameAttributes ?? [])?> tabindex="-1" aria-labelledby="<?=$frameLabelId?>" aria-hidden="true">
	<div class="modal-dialog <?=$frameDialogClass?>">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="<?=$frameLabelId?>"><?=html_escape($frameTitle)?></h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?=lang('Close')?>"></button>
			</div>
			<div class="modal-body">
				<?=$frameBody?>
			</div>
<?php if(!empty($frameFooter)): ?>
			<div class="modal-footer">
				<?=$frameFooter?>
			</div>
<?php endif; ?>
		</div>
	</div>
</div>

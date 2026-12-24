<?php
/**
 * 시스템 설정 블록(block.system-config): 카테고리 탭의 환경값과 옆 폼 둘. 시스템 설정 화면(system/system_config.php)과 widgets·fragment 가 함께 쓴다.
 * 동작은 app-page-system-config.js 의 BuilderSystemConfig 가 [data-config-action] 으로 찾는다.
 * 목록의 버튼 클래스(edit-record 등)는 쓰지 않는다 — 같은 화면에 놓인 목록(BuilderList)이 자기 행 버튼으로 받는다
 */
?>
	<div class="card mb-6 builder-system-config" data-widget="<?=$configWidgetId?>">
<?php if(!empty($blockTitle)): ?>
		<h5 class="card-header"><?=html_escape(lang($blockTitle))?></h5>
<?php endif; ?>
        <div class="card-header">
			<div class="nav-align-top system-code-nav">
				<ul class="nav nav-tabs nav-fill" role="tablist">
					<li class="nav-item" data-id="">
						<button
							type="button"
							class="nav-link active py-6"
							role="tab"
							data-bs-toggle="tab"
							data-bs-target="#<?=$configWidgetId?>-tab-caution"
							aria-controls="<?=$configWidgetId?>-tab-caution"
							aria-selected="true">
							<span class="d-none d-sm-block"><i class="icon-base ri ri-alert-fill text-danger icon-sm me-2"></i><?=lang('Caution')?></span>
						</button>
					</li>
					<?php foreach ($category as $i=>$big): ?>
					<li class="nav-item" data-id="<?=html_escape($big->big_cfg)?>">
						<button
							type="button"
							class="nav-link py-6"
							role="tab"
							data-bs-toggle="tab"
							data-bs-target="#<?=$configWidgetId?>-tab-<?=$i?>"
							aria-controls="<?=$configWidgetId?>-tab-<?=$i?>"
							aria-selected="false">
							<span class="d-none d-sm-block">
								<?=html_escape($big->cfg_name)?> (<?=html_escape($big->big_cfg)?>)
							</span>
						</button>
					</li>
					<?php endforeach; ?>
				</ul>
			</div>
        </div>
        <div class="card-body">
			<div class="tab-content">
				<div class="tab-pane show active" id="<?=$configWidgetId?>-tab-caution" role="tabpanel">
					<div class="h-px-400">
						<h4>⚠️ 중요 안내</h4>
						<h6>이 화면에서 수정되는 모든 설정값은 시스템 전반에 즉시 반영되어, 메일 송·수신, 결제 연동, 외부 API 호출 등 주요 기능에 직접적인 영향을 미칩니다.</h6>
						<h6>비인가 사용자가 임의로 변경할 경우 서비스 장애나 보안 사고가 발생할 수 있으니, 반드시 권한이 부여된 담당자만 접근해 주세요.</h6>
						<h6>변경 전에는 항상 데이터베이스 백업을 수행하고, 테스트 환경에서 충분히 검증한 후 운영 서버에 적용하시기 바랍니다.</h6>
						<h6>설정값 입력 시 오타나 불완전한 정보가 입력되지 않도록, 값을 복사/붙여넣기 하신 후에도 재확인해 주십시오.</h6>
						<h6 class="mb-0">의문사항이 있거나 수정이 어려우신 경우, 시스템 관리자 또는 개발 담당자에게 문의해 주시기 바랍니다.</h6>
						<?php if($isSystemAdmin): ?>
						<button type="button" class="btn btn-primary data-submit me-sm-4 me-1 mt-8" data-config-action="addBig"><?=lang('Add Big Cd')?></button>
						<?php endif; ?>
					</div>
				</div>
				<?php foreach ($category as $i=>$big): ?>
				<div class="tab-pane" id="<?=$configWidgetId?>-tab-<?=$i?>" role="tabpanel" data-big-cfg="<?=html_escape($big->big_cfg)?>">
					<div class="p-4 mb-4">
						<?php foreach ($data[$big->big_cfg] ?? [] as $item): ?>
						<div class="row mb-3">
							<label class="col-sm-2 col-form-label"><?=html_escape($item['cfg_name'])?></label>
							<div class="col-sm-10">
								<div class="input-group input-group-merge">
									<input type="<?=$item['cfg_type']==='password'?'password':'text'?>" name="<?=html_escape($item['cmb_cfg'])?>" value="<?=html_escape($item['cfg_val_label'])?>" id="<?=$configWidgetId?>-<?=html_escape($item['cmb_cfg'])?>" class="form-control dt-family_name form-input_base form-input_text-base" readonly>
									<?php if($isSystemAdmin): ?>
									<span class="input-group-text text-primary cursor-pointer" data-config-action="edit" data-id="<?=html_escape($item['cmb_cfg'])?>"><i class="ri-edit-box-line"></i></span>
									<span class="input-group-text text-danger cursor-pointer" data-config-action="delete" data-id="<?=html_escape($item['cmb_cfg'])?>"><i class="ri-close-circle-fill"></i></span>
									<?php endif; ?>
								</div>
								<div class="form-text ms-1 <?=!$item['cfg_desc']?'d-none':''?>"><?=html_escape($item['cfg_desc'])?></div>
							</div>
						</div>
						<?php endforeach; ?>
					</div>

					<?php if($isSystemAdmin): ?>
					<div class="row">
						<div class="col-sm-12 text-end">
							<?php if($big->registered): ?>
							<button type="button" class="btn btn-outline-primary waves-effect me-2" data-config-action="editBig" data-id="<?=html_escape($big->big_cfg)?>"><?=lang('Edit Big Cd')?></button>
							<button type="button" class="btn btn-outline-danger waves-effect me-2" data-config-action="deleteBig" data-id="<?=html_escape($big->big_cfg)?>"><?=lang('Delete Big Cd')?></button>
							<?php endif; ?>
							<button type="button" class="btn btn-outline-primary waves-effect" data-config-action="add"><?=lang('Add')?></button>
						</div>
					</div>
					<?php endif; ?>
				</div>
				<?php endforeach; ?>
			</div>
        </div>

		<!-- Modal to add category -->
		<div
				class="offcanvas offcanvas-end"
				tabindex="-1"
				id="<?=$bigFormWidgetId?>-offcanvas"
				data-bs-scroll="true"
				data-bs-backdrop="true"
				data-bs-keyboard="false"
				aria-labelledby="<?=$bigFormWidgetId?>-offcanvas-label">
			<div class="offcanvas-header border-bottom">
				<h5 class="offcanvas-title" id="<?=$bigFormWidgetId?>-offcanvas-label"><?=lang('Add Record')?></h5>
				<button
					inert
					type="button"
					class="btn-close text-reset"
					data-bs-dismiss="offcanvas"
					aria-label="Close"></button>
			</div>
			<div class="offcanvas-body flex-grow-1">
				<?php builder_view("builder/layout/form_side", ['formType' => 'side', 'formData' => $bigFormData, 'formWidgetId' => $bigFormWidgetId]); ?>
			</div>
		</div>
		<!--/ Modal to add category -->

		<!-- Modal to add new record -->
		<div
				class="offcanvas offcanvas-end"
				tabindex="-1"
				id="<?=$formWidgetId?>-offcanvas"
				data-bs-scroll="true"
				data-bs-backdrop="true"
				data-bs-keyboard="false"
				aria-labelledby="<?=$formWidgetId?>-offcanvas-label">
			<div class="offcanvas-header border-bottom">
				<h5 class="offcanvas-title" id="<?=$formWidgetId?>-offcanvas-label"><?=lang('Add Record')?></h5>
				<button
					inert
					type="button"
					class="btn-close text-reset"
					data-bs-dismiss="offcanvas"
					aria-label="Close"></button>
			</div>
			<div class="offcanvas-body flex-grow-1">
				<?php builder_view("builder/layout/form_side", ['formType' => 'side', 'formData' => $formData, 'formWidgetId' => $formWidgetId]); ?>
			</div>
		</div>
		<!--/ Modal to add new record -->

	</div>

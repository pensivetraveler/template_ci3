<?php
/**
 * 메뉴 관리 블록(block.menu-list): 메뉴 트리 탭 둘과 옆 폼. 메뉴 관리 화면(system/menu_list.php)과 widgets·fragment 가 함께 쓴다.
 * 동작은 app-page-menu-list.js 의 BuilderMenuList 가 [data-menu-action]·[data-menu-tree] 로 찾는다
 */
?>
	<div class="card mb-6 builder-menu-list" data-widget="<?=$menuWidgetId?>">
<?php if(!empty($blockTitle)): ?>
		<h5 class="card-header"><?=html_escape(lang($blockTitle))?></h5>
<?php endif; ?>
		<div class="card-header">
			<div class="nav-align-top system-code-nav">
				<ul class="nav nav-tabs nav-fill" role="tablist">
					<li class="nav-item" data-id="">
						<button
								type="button"
								class="nav-link active p-sm-6"
								role="tab"
								data-bs-toggle="tab"
								data-bs-target="#<?=$menuWidgetId?>-tab-list"
								aria-controls="<?=$menuWidgetId?>-tab-list"
								aria-selected="true">
							<span class="d-none d-sm-block"><?=lang('MenuList')?></span>
						</button>
					</li>
					<li class="nav-item" data-id="">
						<button
								type="button"
								class="nav-link p-sm-6"
								role="tab"
								data-bs-toggle="tab"
								data-bs-target="#<?=$menuWidgetId?>-tab-config"
								aria-controls="<?=$menuWidgetId?>-tab-config"
								aria-selected="false">
							<span class="d-none d-sm-block"><i data-menu-diff class="d-none icon-base ri ri-alert-fill text-danger icon-sm me-2"></i><?=lang('MenuConf')?></span>
						</button>
					</li>
				</ul>
			</div>
		</div>

		<div class="card-body">
			<div class="tab-content">
				<div class="tab-pane show active" id="<?=$menuWidgetId?>-tab-list" role="tabpanel">
					<div class="row">
						<div class="col-12 mb-6 text-end">
							<button class="btn btn-outline-danger" data-menu-action="addCode" <?=$btnDisabled?>><?=lang('Add Menu Code')?></button>
							<button class="btn btn-outline-primary" data-menu-action="add" <?=$btnDisabled?>><?=lang('Add New Menu')?></button>
							<button class="btn btn-warning" data-menu-action="reset" <?=$btnDisabled?>><?=lang('Reset Menu')?></button>
							<button class="btn btn-primary" data-menu-action="save" <?=$btnDisabled?>><?=lang('Submit')?></button>
						</div>
						<div class="col-12">
							<div class="card">
								<div class="card-body">
									<div class="menu-container" data-menu-tree="edit">
										<!-- Add Menu Items Dynamically -->
										<?php
											if(!$isMenuCached)
												echo '<p class="text-center my-8 py-8 text-danger fw-bold text-uppercase">'.lang('Menu Data is not cached yet.').'</p>';
										?>
									</div>
								</div>
							</div>
						</div>
					</div>

					<!-- 메뉴 아이템 템플릿 -->
					<template id="<?=$menuWidgetId?>-item-template">
						<div class="menu-item">
							<div class="menu-header">
								<span class="menu-title">New Menu Item</span>
								<div class="menu-actions">
									<button class="btn btn-sm btn-outline-primary add-submenu"><?=lang('Add New SubMenu')?></button>
									<button class="btn btn-sm btn-outline-secondary edit-menu"><?=lang('Edit')?></button>
									<button class="btn btn-sm btn-outline-danger delete-menu"><?=lang('Delete')?></button>
								</div>
							</div>
							<div class="submenu-container"></div>
						</div>
					</template>
				</div>
				<div class="tab-pane" id="<?=$menuWidgetId?>-tab-config" role="tabpanel">
					<div class="row">
						<div class="col-12 mb-6 text-end">
							<button class="btn btn-outline-danger" data-menu-action="toggleConfig"><?=lang('Show Config')?></button>
							<button class="btn btn-outline-primary" data-menu-action="refresh"><?=lang('Refresh Menu')?></button>
							<button class="btn btn-outline-primary" data-menu-action="recalcBaseAuth"><?=lang('Recalculate Base Auth')?></button>
							<button class="btn btn-outline-primary" data-menu-action="syncFromConfig"><?=lang('Import Menus From Config')?></button>
							<button class="btn btn-primary" data-menu-action="cache"><?=lang('Caching')?></button>
						</div>
					</div>
					<div class="row menu-check-wrapper">
						<div class="col-md-6 <?=!$isMenuCached ? '' : 'd-none' ?>">
							<div class="card">
								<div class="card-header border-bottom">
									<h5 class="mb-0 text-center text-primary fw-bold"><?=lang('Config')?></h5>
								</div>
								<div class="card-body">
									<div class="menu-container p-4" data-menu-tree="config" data-sortable="0">
										<?=get_menu_list_tree($menuConfList); ?>
									</div>
								</div>
							</div>
						</div>
						<div class="col-md-6">
							<div class="card">
								<div class="card-header border-bottom">
									<h5 class="mb-0 text-center text-primary fw-bold"><?=lang('Cached')?></h5>
								</div>
								<div class="card-body">
									<div class="menu-container p-4" data-menu-tree="cached" data-sortable="1">
										<?=get_menu_list_tree($menuCachedList); ?>
									</div>
								</div>
							</div>
						</div>
						<div class="col-md-6 <?=!$isMenuCached ? 'd-none' : '' ?>">
							<div class="card">
								<div class="card-header border-bottom">
									<h5 class="mb-0 text-center text-primary fw-bold"><?=lang('DB')?></h5>
								</div>
								<div class="card-body">
									<div class="menu-container p-4" data-menu-tree="db" data-sortable="1">
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>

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
				<?php builder_view("builder/layout/form_side", ['formType' => 'side', 'formData' => $formData]); ?>
			</div>
		</div>
		<!--/ Modal to add new record -->

	</div>

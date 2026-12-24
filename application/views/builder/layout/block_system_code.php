<?php
/**
 * 시스템 코드 블록(block.system-code): 대분류 탭, 코드 목록, 옆 폼 둘. 시스템 코드 화면(system/system_codes.php)과 widgets·fragment 가 함께 쓴다.
 * 동작은 app-page-system-code.js 의 BuilderSystemCode 가 맡는다. 대분류 수정·삭제 버튼은 목록 버튼 설정(route_config)의 classes 로 찾는다
 */
?>
    <div class="card mb-6 builder-system-code" data-widget="<?=$codeWidgetId?>">
<?php if(!empty($blockTitle)): ?>
        <h5 class="card-header"><?=html_escape(lang($blockTitle))?></h5>
<?php endif; ?>
        <div class="card-header pb-0">
            <div class="nav-align-top system-code-nav">
                <ul class="nav nav-tabs nav-fill" role="tablist">
                    <li class="nav-item" data-id="">
                        <button
                            type="button"
                            class="nav-link active py-6"
                            role="tab"
                            data-bs-toggle="tab"
                            data-bs-target="#<?=$codeWidgetId?>-tab-caution"
                            aria-controls="<?=$codeWidgetId?>-tab-caution"
                            aria-selected="true">
                            <span class="d-none d-sm-block"><i class="icon-base ri ri-alert-fill text-danger icon-sm me-2"></i><?=lang('Caution')?></span>
                        </button>
                    </li>
                    <?php foreach ($category as $i=>$item): ?>
                    <li class="nav-item" data-id="<?=html_escape($item->big_cd)?>">
                        <button
                                type="button"
                                class="nav-link py-6"
                                role="tab"
                                data-bs-toggle="tab"
                                data-bs-target="#<?=$codeWidgetId?>-tab-list"
                                aria-controls="<?=$codeWidgetId?>-tab-list"
                                aria-selected="false">
                        <span class="d-none d-sm-block">
                            <?=html_escape($item->cd_name)?> (<?=html_escape($item->big_cd)?>)
                        </span>
                        </button>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <div class="card-body">
            <div class="tab-content py-0">
                <div class="tab-pane show active" id="<?=$codeWidgetId?>-tab-caution" role="tabpanel">
                    <div class="h-px-400 pt-10">
                        <h4>⚠️ 중요 안내</h4>
                        <h6>이 화면에서 수정되는 모든 설정값은 시스템 전반에 즉시 반영되어, 메일 송·수신, 결제 연동, 외부 API 호출 등 주요 기능에 직접적인 영향을 미칩니다.</h6>
                        <h6>비인가 사용자가 임의로 변경할 경우 서비스 장애나 보안 사고가 발생할 수 있으니, 반드시 권한이 부여된 담당자만 접근해 주세요.</h6>
                        <h6>변경 전에는 항상 데이터베이스 백업을 수행하고, 테스트 환경에서 충분히 검증한 후 운영 서버에 적용하시기 바랍니다.</h6>
                        <h6>설정값 입력 시 오타나 불완전한 정보가 입력되지 않도록, 값을 복사/붙여넣기 하신 후에도 재확인해 주십시오.</h6>
                        <h6 class="mb-0">의문사항이 있거나 수정이 어려우신 경우, 시스템 관리자 또는 개발 담당자에게 문의해 주시기 바랍니다.</h6>
                        <?php if($isSystemAdmin): ?>
                        <button type="button" class="add-big-cd btn btn-primary data-submit me-sm-4 me-1 mt-8"><?=lang('Add Big Cd')?></button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="tab-pane" id="<?=$codeWidgetId?>-tab-list" role="tabpanel">
                    <div class="card-datatable table-responsive" data-widget="<?=$listWidgetId?>">
                        <table class="datatables-records table">
                            <thead>
                            <tr>
                                <th></th>
                                <?php foreach ($columns as $column): ?>
                                <th><?=lang($column['label'])?></th>
                                <?php endforeach; ?>
                            </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal to add new record -->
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
        <!--/ Modal to add new record -->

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

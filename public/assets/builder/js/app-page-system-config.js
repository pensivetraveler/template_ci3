/**
 * 드롭다운 선택지(한 줄에 하나, 값|표시명)를 [값, 표시명] 목록으로. 규칙은 Model_Sys_Cfg::parseOptions 와 같다
 */
function parseCfgOptions(text) {
    return String(text ?? '').split(/\r\n|\r|\n/).map(line => line.trim()).filter(line => line.length).map(line => {
        const index = line.indexOf('|');
        if(index < 0) return [line, line];
        const value = line.slice(0, index).trim();
        return [value, line.slice(index + 1).trim() || value];
    });
}

/**
 * 유형이 드롭다운이면 값 입력칸을 숨기고 선택 상자를 보여 준다. 고른 값은 입력칸에 넣어 저장 흐름은 그대로 쓴다
 */
function syncCfgValControl(form) {
    const input = form['cfg_val'];
    form.querySelector('#cfgValSelect')?.remove();
    input.style.display = '';
    if($(form['cfg_type']).val() !== 'dropdown') return;

    const select = document.createElement('select');
    select.id = 'cfgValSelect';
    select.className = 'form-select';
    const options = parseCfgOptions(form['cfg_options'].value);
    const disabled = (common.CFG_DISABLED_OPTIONS ?? {})[form['cmb_cfg']?.value] ?? [];
    if(!options.some(([value]) => value === '')) select.add(new Option(getLocale('Select', common.LOCALE), ''));
    options.forEach(([value, label]) => {
        const option = new Option(label, value);
        option.disabled = disabled.includes(value);
        select.add(option);
    });
    select.value = options.some(([value]) => value === input.value) ? input.value : '';
    select.addEventListener('change', function () {
        input.value = select.value;
        input.dispatchEvent(new Event('input', {bubbles: true}));
        input.dispatchEvent(new Event('change', {bubbles: true}));
    });
    // d-none 을 쓰면 테마 CSS 가 뒤따르는 라벨까지 숨긴다
    input.style.display = 'none';
    input.after(select);
}

$(function () {
    const form = BuilderWidgets.get('sys-cfg-form');
    if(form === null) throw new Error(`sys-cfg-form is not exist`);
    const formNode = form.form;

    onLoadedLayout(formNode);
    preparePlugins(formNode);
    const offcanvas = document.querySelector('#offcanvasRecord');
    form.bindOffcanvas(offcanvas);
    offcanvas.addEventListener('hidden.bs.offcanvas', () => syncCfgValControl(formNode));

    $('.card-body').on('click', '.add-record', function () {
        if(!common.IDENTIFIER.length) throw new Error(`Identifier is not defined`);
        form.ready('create');
        // 보고 있는 탭의 카테고리를 미리 고른다
        $(formNode['big_cfg']).selectpicker('val', $(this).closest('.tab-pane').data('big-cfg'));
    });

    $('.card-body').on('click', '.edit-record', function() {
        if(!common.IDENTIFIER.length) throw new Error(`Identifier is not defined`);
        form.ready('update');
        form.fetch(getRedirectActionData(this, common.IDENTIFIER));
    });

    $('.card-body').on('click', '.delete-record', function () {
        if(!common.IDENTIFIER.length) throw new Error(`Identifier is not defined`);
        deleteData(getRedirectActionData(this, common.IDENTIFIER), {
            callback: reload,
        });
    });

    $(formNode['cfg_type']).on('change', () => syncCfgValControl(formNode));
    $(formNode['cfg_options']).on('input', () => syncCfgValControl(formNode));

    // bindOffcanvas 가 값을 넣고 연 뒤
    formNode.addEventListener('fetchFrmValues', () => syncCfgValControl(formNode));

    form.validate({
        plugins: {
            message: new FormValidation.plugins.Message({
                container: (field, element) => element.closest('.form-validation-unit'),
            }),
        },
        onMessagePlaced: (e) => {
            // 중복된 fv-plugins-message-container 제거
            const containers = e.element.closest('.form-validation-unit').querySelectorAll('.fv-plugins-message-container');
            if (containers.length > 1) containers[1].remove();
            moveMessageOutOfInputGroup(e);
        },
        onValid: () => form.save({
            query: true,
            success: () => showAlert({
                type: 'success',
                title: 'Complete',
                text: form.savedMessage,
                callback: reload,
            }),
            error: (jqXHR) => {
                // 환경값 검사(SysCfg::checkCfgValue)는 errors 에 이유를 담아 보낸다
                const errors = jqXHR.responseJSON?.errors;
                if(jqXHR.status === 422 || !Array.isArray(errors) || !errors.length) form.markServerErrors(jqXHR);
                else showAlert({ type: 'warning', text: errors.map(error => error.msg).join('\n') });
            },
        }),
    });

    // 다시 불러와도 보던 탭을 유지한다
    const tabStorageKey = 'system-config-tab';
    $('.system-code-nav [data-bs-toggle="tab"]').on('shown.bs.tab', function () {
        try { sessionStorage.setItem(tabStorageKey, this.dataset.bsTarget); } catch (e) {}
    });
    try {
        const savedTab = document.querySelector(`.system-code-nav [data-bs-target="${sessionStorage.getItem(tabStorageKey)}"]`);
        if(savedTab) bootstrap.Tab.getOrCreateInstance(savedTab).show();
    } catch (e) {}

    // 카테고리(소구분 000)
    const bigForm = BuilderWidgets.get('big-cfg-form');
    if(bigForm === null) throw new Error(`big-cfg-form is not exist`);

    onLoadedLayout(bigForm.form);
    preparePlugins(bigForm.form);
    bigForm.bindOffcanvas(document.querySelector('#offcanvasBigCfg'));

    $('.card-body').on('click', '.add-big-cfg', function () {
        bigForm.ready('create');
    });

    $('.card-body').on('click', '.edit-big-cfg', function () {
        bigForm.ready('update');
        bigForm.fetch({'cmb_cfg' : `${$(this).data('id')}_000`});
    });

    $('.card-body').on('click', '.delete-big-cfg', function () {
        deleteData({'cmb_cfg' : `${$(this).data('id')}_000`}, {
            callback: reload,
        });
    });

    bigForm.validate({
        side: true,
        onValid: () => bigForm.save({
            query: true,
            success: () => showAlert({
                type: 'success',
                title: 'Complete',
                text: bigForm.savedMessage,
                callback: reload,
            }),
            // 키 형식(regex_match)·USER 차단은 화면 검사기가 없어 서버 문구를 그대로 보여 준다
            error: (jqXHR) => showAlert({
                type: 'warning',
                text: [400, 422].includes(jqXHR.status) ? (jqXHR.responseJSON?.errors ?? []).map(error => error.msg).join('\n') : getAjaxErrorMessage(jqXHR),
            }),
        }),
    });
});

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
 * 비밀번호 유형은 값을 가려 입력한다. 저장된 값은 서버가 주지 않으므로 있다는 것만 안내 글로 알린다
 */
function syncCfgSecretInput(input, isSecret, isSet, placeholder) {
    input.type = isSecret ? 'password' : 'text';
    input.autocomplete = isSecret ? 'new-password' : 'off';
    input.placeholder = isSecret && isSet ? placeholder : '';
}

/**
 * 시스템 설정 블록(block.system-config): 카테고리 탭의 환경값 목록, 환경값 폼, 카테고리 폼.
 * 뷰는 layout/block_system_config.php. 버튼은 [data-config-action] 으로 이 요소 안에서만 찾는다.
 *
 * 설정(common.WIDGETS[id]): form = 환경값 폼 widget id, big = 카테고리(소구분 000) 폼 widget id,
 *   DISABLED_OPTIONS = {환경값 키: 고를 수 없는 선택지}, SECRET_PLACEHOLDER = 저장된 비밀번호 값이 있을 때의 안내 글
 */
class BuilderSystemConfig {
    constructor(element, id, config) {
        this.element = element;
        this.id = id;
        this.config = config;
        /** API_URI·IDENTIFIER 등 (BuilderWidgets.context) */
        this.context = BuilderWidgets.context(id);
        /** 환경값 폼·카테고리 폼(BuilderForm) */
        this.form = null;
        this.bigForm = null;
        /** 이 블록이 건 이벤트. destroy() 가 한 번에 끊는다 */
        this.listeners = new AbortController();
        /** 다시 불러와도 보던 탭을 유지한다 (sessionStorage) */
        this.tabStorageKey = `${id}-tab`;
        this.actions = {
            add: (button) => this.add(button),
            edit: (button) => this.edit(button),
            delete: (button) => deleteData(this.getKey(button), { callback: reload }, this.context),
            addBig: () => this.bigForm.ready('create'),
            editBig: (button) => {
                this.bigForm.ready('update');
                this.bigForm.fetch(this.getBigKey(button));
            },
            deleteBig: (button) => deleteData(this.getBigKey(button), { callback: reload }, this.context),
        };
    }

    init() {
        this.prepareForm();
        this.element.addEventListener('click', (event) => {
            const button = event.target.closest('[data-config-action]');
            if(button) this.actions[button.dataset.configAction]?.(button);
        }, { signal: this.listeners.signal });
        this.keepTab();
        this.prepareBigForm();
    }

    /** 폼은 자기 인스턴스가 따로 정리한다 (BuilderWidgets.unmount) */
    destroy() {
        this.listeners.abort();
        if(this.form) $([this.form.form['cfg_type'], this.form.form['cfg_options']]).off(`.${this.eventNamespace}`);
    }

    get eventNamespace() {
        return `builderSystemConfig-${this.id}`;
    }

    mountForm(id) {
        const element = this.element.querySelector(`[data-widget="${id}"]`);
        if(element === null) throw new Error(`${id} is not exist`);

        const form = BuilderWidgets.mountElement(element);
        onLoadedLayout(form.form);
        preparePlugins(form.form);
        form.bindOffcanvas();
        return form;
    }

    /* 버튼 */

    getKey(button) {
        if(!this.context.IDENTIFIER.length) throw new Error(`Identifier is not defined`);
        return getRedirectActionData(button, this.context.IDENTIFIER);
    }

    /** 카테고리 행의 키 */
    getBigKey(button) {
        return { cmb_cfg: `${button.dataset.id}_000` };
    }

    add(button) {
        this.form.ready('create');
        // 보고 있는 탭의 카테고리를 미리 고른다
        $(this.form.form['big_cfg']).selectpicker('val', button.closest('.tab-pane').dataset.bigCfg);
    }

    edit(button) {
        const key = this.getKey(button);
        this.form.ready('update');
        this.form.fetch(key);
    }

    /* 탭 */

    keepTab() {
        const tabs = [...this.element.querySelectorAll('.system-code-nav [data-bs-toggle="tab"]')];
        this.element.addEventListener('shown.bs.tab', (event) => {
            if(!tabs.includes(event.target)) return;
            try { sessionStorage.setItem(this.tabStorageKey, event.target.dataset.bsTarget); } catch (e) {}
        }, { signal: this.listeners.signal });
        try {
            const target = sessionStorage.getItem(this.tabStorageKey);
            const savedTab = tabs.find((tab) => tab.dataset.bsTarget === target);
            if(savedTab) bootstrap.Tab.getOrCreateInstance(savedTab).show();
        } catch (e) {}
    }

    /* 환경값 폼 */

    prepareForm() {
        const form = this.form = this.mountForm(this.config.form);
        const formNode = form.form;
        const sync = () => this.syncValueControl();
        const options = { signal: this.listeners.signal };

        // bindOffcanvas 가 폼을 비운 뒤, 값을 넣고 연 뒤
        formNode.closest('.offcanvas').addEventListener('hidden.bs.offcanvas', sync, options);
        formNode.addEventListener('fetchFrmValues', sync, options);
        // 값을 넣는 코드가 jQuery 로 change 를 내므로 jQuery 로 받는다
        $(formNode['cfg_type']).on(`change.${this.eventNamespace}`, sync);
        $(formNode['cfg_options']).on(`input.${this.eventNamespace}`, sync);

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
                success: () => this.showSaved(form),
                error: (jqXHR) => {
                    // 환경값 검사(SysCfg::checkCfgValue)는 errors 에 이유를 담아 보낸다
                    const errors = jqXHR.responseJSON?.errors;
                    if(jqXHR.status === 422 || !Array.isArray(errors) || !errors.length) form.markServerErrors(jqXHR);
                    else showAlert({ type: 'warning', text: errors.map(error => error.msg).join('\n') });
                },
            }),
        });
    }

    /**
     * 유형이 드롭다운이면 값 입력칸을 숨기고 선택 상자를 보여 준다. 고른 값은 입력칸에 넣어 저장 흐름은 그대로 쓴다
     */
    syncValueControl() {
        const form = this.form.form;
        const input = form['cfg_val'];
        const id = `${this.form.id}-cfg_val-select`;
        form.querySelector(`#${id}`)?.remove();
        input.style.display = '';
        syncCfgSecretInput(input, $(form['cfg_type']).val() === 'password', this.form.record?.cfg_val_set === 'Y', this.config.SECRET_PLACEHOLDER ?? '');
        if($(form['cfg_type']).val() !== 'dropdown') return;

        const select = document.createElement('select');
        select.id = id;
        select.className = 'form-select';
        const options = parseCfgOptions(form['cfg_options'].value);
        const disabled = (this.config.DISABLED_OPTIONS ?? {})[form['cmb_cfg']?.value] ?? [];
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

    /* 카테고리 폼 */

    prepareBigForm() {
        const form = this.bigForm = this.mountForm(this.config.big);
        form.validate({
            side: true,
            onValid: () => form.save({
                query: true,
                success: () => this.showSaved(form),
                // 키 형식(regex_match)·USER 차단은 화면 검사기가 없어 서버 문구를 그대로 보여 준다
                error: (jqXHR) => showAlert({
                    type: 'warning',
                    text: [400, 422].includes(jqXHR.status) ? (jqXHR.responseJSON?.errors ?? []).map(error => error.msg).join('\n') : getAjaxErrorMessage(jqXHR),
                }),
            }),
        });
    }

    /** 목록은 서버가 그리므로 화면을 다시 연다 */
    showSaved(form) {
        showAlert({
            type: 'success',
            title: 'Complete',
            text: form.savedMessage,
            callback: reload,
        });
    }
}

BuilderWidgets.register('block.system-config', (element, id, config) => new BuilderSystemConfig(element, id, config));

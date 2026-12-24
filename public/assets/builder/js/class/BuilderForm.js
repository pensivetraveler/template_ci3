/**
 * 폼 하나의 상태(fv·record·editors·mode·offcanvas)와 저장 흐름. 등록·수정 화면, 목록 옆 폼, 전용 화면의 폼이 함께 쓴다.
 * 칸을 다루는 함수(preparePlugins·resetFrmInputs·readyFrmInputs·applyFrmValues·refreshPlugins, app-page-form.js)는 폼 요소를 받는
 * 함수로 두고, 상태는 BuilderForm.of(form) 에서 읽는다.
 *
 * - 생애주기는 폼 요소(widget 요소)의 이벤트로 알린다: form.addEventListener('applyFrmValues', …) (updateFormLifeCycle)
 * - mode 는 create·update·filter. readyFrmInputs 가 예전 add·edit 를 바꿔 넣고, 저장 요청의 _mode 로 나가 서버가 대조한다
 * - 마운트만으로는 아무것도 하지 않는다. 여는 쪽(app-page-add.js·app-page-edit.js, 목록, 전용 화면)이 시작한다
 */
class BuilderForm {
    static instances = new WeakMap();

    /** 폼 요소의 인스턴스. widget 이 아닌 폼(댓글·상세 폼)도 처음 부를 때 만든다 */
    static of(form) {
        let instance = BuilderForm.instances.get(form);
        if(!instance) {
            const id = form.dataset.widget ?? form.id;
            instance = new BuilderForm(form, id, BuilderWidgets.config(id));
            BuilderForm.instances.set(form, instance);
        }
        return instance;
    }

    constructor(form, id, config) {
        this.form = form;
        this.id = id;
        this.config = config;
        /** 이 폼의 API_URI·IDENTIFIER·KEY 등 (BuilderWidgets.context) */
        this.context = BuilderWidgets.context(id);
        this.fields = config.FORM_DATA ?? config.FILTER_COLUMNS ?? [];
        this.mode = null;
        this.fv = null;
        this.record = null;
        this.offcanvas = null;
        this.editors = {};
        this.repeaters = {};
        this.dynamicFields = new Set();
        /** 저장 뒤 화면을 옮기는 대신 부를 함수 (BuilderModal) */
        this.onSaved = null;
        /** 마지막 저장 요청. 저장 중에 닫은 모달이 결과를 기다린다 (BuilderModal.finish) */
        this.saving = null;
        this.isDestroyed = false;
        this.lifecycle = {
            onLoadedLayout : false,
            preparePlugins : false,
            resetFrmInputs : false,
            readyFrmInputs : false,
            fetchFrmValues : false,
            applyFrmValues : false,
            refreshPlugins : false,
            checkFrmValues : false,
            transFrmValues : false,
        };
    }

    init() {}

    /** 요소 밖에 남는 것(body 에 붙은 달력·창 이벤트)을 지운다 (BuilderWidgets.unmount) */
    destroy() {
        this.isDestroyed = true;
        BuilderForm.instances.delete(this.form);
        this.onSaved = null;
        this.offcanvas?.dispose();
        this.fv?.destroy();
        this.fv = null;
        // select2 를 싣지 않은 화면에는 함수가 없다
        const $select2 = $(this.form).find('.select2-hidden-accessible');
        if($select2.length) $select2.select2('destroy');
        $(this.form).find('select.selectpicker').selectpicker('destroy');
        this.form.querySelectorAll('input, textarea').forEach((node) => {
            node._flatpickr?.destroy();
            node.__tagify?.destroy();
        });
        if(typeof autosize === 'function') autosize.destroy(this.form.querySelectorAll('textarea'));
        if(window['Dropzone']) Dropzone.instances.filter((item) => this.form.contains(item.element)).forEach((item) => item.destroy());
    }

    get isUpdate() {
        return formModeName(this.form['_mode'].value) === 'update';
    }

    /** 저장 완료 문구 */
    get savedMessage() {
        return this.isUpdate ? 'Your Data Is Updated' : 'Registered Successfully';
    }

    prepare() {
        onLoadedLayout(this.form);
        preparePlugins(this.form);
        this.reset();
    }

    reset() {
        resetFrmInputs(this.form, this.fields);
    }

    ready(mode, fields = this.fields) {
        readyFrmInputs(this.form, mode, fields);
    }

    fetch(key = {}, params = {}, options = {}) {
        return fetchFrmValues(this.form, key, params, options);
    }

    apply(data, fields = this.fields) {
        applyFrmValues(this.form, data, fields);
    }

    refresh(data = null) {
        refreshPlugins(this.form, data);
    }

    /** 폼 화면(등록·수정)을 연다 */
    openPage(mode) {
        this.prepare();
        this.ready(mode);
        if(mode === 'update') {
            // 프로젝트 onload 스크립트가 첫 로드 때 record 를 바로 읽는다
            this.fetch(this.context.KEY, {}, {async: false});
            this.apply(this.record);
        }
        this.refresh(this.record);

        this.validate({
            onValid: () => this.save({
                success: (response) => {
                    updateFormLifeCycle('transFrmValues', this.form);
                    showAlert({
                        type: 'success',
                        title: 'Complete',
                        text: this.savedMessage,
                        ...this.getPageMove(mode === 'update' ? response.data : response.data[0]),
                    });
                },
                error: (jqXHR) => {
                    this.showServerErrors(jqXHR);
                    if(jqXHR.status === 422) showInvalidFieldTab(this.form);
                },
            }),
            onInvalid: () => showInvalidFieldTab(this.form),
        });

        if(this.context.PAGE_LIST_URI === undefined) $(BuilderWidgets.scope(this.id)).find('.btn-list').addClass('d-none');
    }

    /** 저장 뒤 갈 곳: 모달이면 닫기, 아니면 응답의 redirect_to > 목록 > 새로 고침 */
    getPageMove(data) {
        if(this.onSaved) return { callback: () => this.onSaved?.(data) };
        if(data && Object.hasOwn(data, 'redirect_to')) return { callback: redirect, params: data.redirect_to };
        if(this.context.PAGE_LIST_URI) return { callback: redirect, params: this.context.PAGE_LIST_URI };
        return { callback: reload };
    }

    /**
     * 옆 폼(offcanvas): 등록은 준비되면, 수정은 값을 받아 넣은 뒤 열고, 닫히면 비운다. 저장이 끝나면(transFrmValues) 닫는다
     */
    bindOffcanvas() {
        const element = this.form.closest('.offcanvas');
        if(element === null) throw new Error(`${this.id} : offcanvas is not exist`);
        this.offcanvas = new bootstrap.Offcanvas(element);

        element.addEventListener('show.bs.offcanvas', () => {
            this.refresh(this.record);
            element.querySelector('.offcanvas-title').textContent = getLocale(this.isUpdate ? 'Edit Record' : 'Add Record', common.LOCALE);
        });
        element.addEventListener('hidden.bs.offcanvas', () => this.reset());

        this.form.addEventListener('readyFrmInputs', () => {
            if(!this.isUpdate) this.offcanvas.show();
        });
        this.form.addEventListener('fetchFrmValues', () => {
            this.apply(this.record);
            this.offcanvas.show();
        });
        this.form.addEventListener('transFrmValues', () => this.offcanvas.hide());
    }

    /**
     * 화면 검사(FormValidation)를 건다
     * @param {function} onValid
     * @param {function} [onInvalid]
     * @param {array|null} [fields] 검사할 칸 설정. null 이면 화면의 입력칸을 모두 필수로 본다 (reformatFormData)
     * @param {boolean} [side] reformatFormData 의 side
     * @param {object} [plugins] 더할 FormValidation 플러그인
     * @param {function} [onMessagePlaced] 오류 문구를 놓은 뒤 (plugins.message.placed)
     */
    validate({ onValid, onInvalid, fields = this.fields, side = false, plugins = {}, onMessagePlaced }) {
        for(const rule of Object.keys(customValidatorsPreset.validators))
            FormValidation.validators[rule] = customValidatorsPreset.validators[rule];

        this.fv = FormValidation.formValidation(this.form, {
            fields: reformatFormData(this.form, fields ?? undefined, this.config.FORM_REGEXP, side),
            plugins: {
                ...plugins,
                trigger: new FormValidation.plugins.Trigger(),
                bootstrap5: new FormValidation.plugins.Bootstrap5({
                    eleValidClass: '',
                    rowSelector: '.form-validation-unit',
                }),
                submitButton: new FormValidation.plugins.SubmitButton(),
                autoFocus: new FormValidation.plugins.AutoFocus(),
            },
            ...(onMessagePlaced && { init: (fv) => { fv.on('plugins.message.placed', onMessagePlaced); } }),
        }).on('core.field.init', (event) => {
            const element = event.elements[0];
            element.addEventListener('change', () => {
                // flatpickr 는 change 만 낸다
                if(element.classList.contains('form-input_date-flatpickr')) this.fv.revalidateField(event.field);
            });
        }).on('core.form.validating', () => {
            if(this.form['_event'] !== undefined) this.form['_event'].value = 'submit';
        }).on('core.validator.validating', (event) => {
            // 에디터 내용은 검사 전에 숨은 입력으로 옮긴다
            const editorId = event.element.getAttribute('data-textarea-id');
            if(editorId) event.element.value = this.editors[editorId].root.innerHTML;
            console.log(`validating ${event.field} :`, event.element.type === 'password' ? '********' : event.element.value);
        }).on('core.validator.validated', (event) => {
            if(!event.result.valid) console.log(`%c invalid ${event.field} (${event.validator})`, 'color: red', event.result);
        }).on('core.form.valid', () => {
            updateFormLifeCycle('checkFrmValues', this.form);
            onValid();
        }).on('core.form.invalid', () => {
            console.log('core.form.invalid');
            onInvalid?.();
        });
    }

    /** 저장 요청. query 가 참이면 식별자를 주소 뒤 쿼리로 보낸다 (submitAjax). 폼을 지운 뒤 온 응답은 실패만 알린다 (화면을 옮기지 않는다) */
    save({ success, error = (jqXHR) => this.showServerErrors(jqXHR), query = false }) {
        // 보내는 중에 다시 부르면 요청이 없다
        this.saving = submitAjax(this.form, {
            success: (...args) => {
                if(!this.isDestroyed) success(...args);
            },
            error: (jqXHR) => {
                console.warn(jqXHR.responseJSON);
                // 칸이 이미 없으므로 422 도 알림으로. 말없이 두면 저장된 줄 안다
                if(this.isDestroyed) showAlert({ type: 'warning', text: this.getErrorText(jqXHR) });
                else error(jqXHR);
            },
        }, query) ?? this.saving;
    }

    /** 칸에 표시할 수 없을 때의 문구. 422 는 칸마다의 서버 문구를 줄로 잇는다 */
    getErrorText(jqXHR) {
        const messages = jqXHR.status === 422 ? (jqXHR.responseJSON?.errors ?? []).map((error) => error.msg).filter(Boolean) : [];
        return messages.length ? messages.map((message) => getLocale(message, common.LOCALE)).join('\n') : getAjaxErrorMessage(jqXHR);
    }

    /** 저장 실패: 422 는 칸마다 서버 문구를 표시하고, 나머지는 알림으로 보여 준다 */
    showServerErrors(jqXHR) {
        if(jqXHR.status !== 422) {
            showAlert({ type: 'warning', text: getAjaxErrorMessage(jqXHR) });
            return;
        }

        const fv = this.fv;
        // 화면 검사기에 없는 칸(숨은 칸 등)의 오류는 표시할 곳이 없어 알림으로 보여 준다
        const unshown = [];
        (jqXHR.responseJSON?.errors ?? []).forEach((error) => {
            const field = getFvFieldKey(fv, error.param);
            if(!field) {
                unshown.push(error.msg);
                return;
            }
            // FormValidation 은 메시지를 innerHTML 로 그린다 — 서버 문구는 이스케이프 (v3.0 감사 영역 5)
            const msg = escapeHtml(getLocale(error.msg, common.LOCALE));
            // 서버 type → FV validator 매핑 (있으면 사용)
            const validator = { password_matches: 'identical', required: 'notEmpty' }[error.type];
            if(validator && fv.fields[field].validators?.[validator]) {
                fv.updateValidatorOption(field, validator, 'message', msg);
                fv.updateFieldStatus(field, 'Invalid', validator);
            }else{
                // 항상 있는 server validator 로
                fv.updateValidatorOption(field, 'server', 'message', msg);
                fv.enableValidator(field, 'server');
                fv.updateFieldStatus(field, 'Invalid', 'server');
            }
        });
        if(unshown.length) showAlert({ type: 'warning', text: unshown.join('\n') });
    }

    /** 저장 실패(로그인·전용 화면): 422 는 칸에 화면 검사기의 문구로 표시한다 */
    markServerErrors(jqXHR) {
        if(jqXHR.status !== 422) {
            showAlert({ type: 'warning', text: getAjaxErrorMessage(jqXHR) });
            return;
        }
        (jqXHR.responseJSON?.errors ?? []).forEach((error) => {
            if(Object.hasOwn(this.fv.fields, error.param)) {
                this.fv.updateFieldStatus(error.param, 'Invalid', customValidatorsPreset.inflector(error.type));
            }else if(error.param === '_mode') {
                // 폼 mode 가 서버 판단과 다름 (MY_Builder_API::decideValidationMode) — 표시할 칸이 없다
                showAlert({ type: 'warning', text: error.msg });
            }
        });
    }
}

BuilderWidgets.register('block.form', (element) => BuilderForm.of(element));
// 탭 폼도 같은 인스턴스다 (탭은 서버가 그리고, 오류 난 칸의 탭 열기는 showInvalidFieldTab)
BuilderWidgets.register('block.tabs', (element) => BuilderForm.of(element));
BuilderWidgets.register('block.filter', (element) => BuilderForm.of(element));

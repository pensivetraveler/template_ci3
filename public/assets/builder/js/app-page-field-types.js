/**
 * 칸 JS 등록표: 자기 마크업·자기 값 넣기가 있는 칸(토글·에디터·드롭존·태그)의 화면 동작을 칸마다 한 곳에 둔다.
 * 이름은 칸 컴포넌트 정의(config/extra/{builder,플랫폼}/components/field.*.php)의 js 와 같다 (docs/builder/components.md 5장).
 * 서버가 common.FIELD_JS = {'{type}.{subtype}': 이름} 을 내려 준다. 그 안에 있는 이름만 쓰므로, 플랫폼 정의가 js 를 바꾸면 템플릿 항목은 돌지 않는다.
 *
 * 값 넣기에서 이기는 순서: 필드 이름 훅(applyFrmValuesCustom{Field}) > 이 등록표(나중에 register 한 것) > app-page-form.js 의 switch
 *
 * 항목 (모두 선택):
 *   selector                         init·refresh·reset 이 폼 안에서 찾을 요소
 *   init(node, form)                 preparePlugins — 플러그인을 건다
 *   apply(form, value, field, data)  applyFrmValuesByCategory — 값을 넣는다. field 의 id·name 은 리피터 행 번호까지 맞춘 값.
 *                                    false 를 돌려주면 그 칸의 뒤 처리(목록·show_if 등)를 하지 않는다
 *   refresh(node, form)              refreshPlugins — 값이 들어간 뒤
 *   reset(node, form)                resetFrmInputs — 일반 입력 초기화 뒤
 *   read(form, formData)             getFormData — 일반 입력에 없는 값을 저장 요청에 더한다 (폼마다 한 번, selector 와 관계없음)
 *
 * 보안: 값은 textContent·value 로 넣거나 escapeHtml() 을 거친다. HTML 을 그대로 넣는 예외는 그 항목에 이유를 적는다.
 * 화면별 *_preset.js(head) 에서도 register 할 수 있게 head 에서 불러온다 — 다른 스크립트의 함수는 항목 함수 안에서만 쓴다.
 */
const BuilderFieldTypes = {
    items: {},

    register(name, item) {
        this.items[name] = item;
    },

    /** 칸 설정(FORM_DATA 항목)을 맡은 항목. 없으면 null (기존 switch 가 처리) */
    find(field) {
        const name = common.FIELD_JS?.[`${field.type}.${field.subtype}`];
        return (name && this.items[name]) || null;
    },

    /** 지금 화면의 컴포넌트 정의가 쓰는 항목들 */
    active() {
        return [...new Set(Object.values(common.FIELD_JS ?? {}))].map((name) => this.items[name]).filter(Boolean);
    },

    /** init·refresh·reset 을 폼 안의 요소마다 부른다 */
    run(step, form) {
        this.active().forEach((item) => {
            if(typeof item[step] !== 'function' || !item.selector) return;
            form.querySelectorAll(item.selector).forEach((node) => item[step](node, form));
        });
    },

    read(form, formData) {
        this.active().forEach((item) => {
            if(typeof item.read === 'function') item.read(form, formData);
        });
    },
};

// 켜고 끄는 스위치. 초기화는 일반 체크박스와 같고(resetFrmInputs), 끈 값 'N' 은 API 가 채운다
BuilderFieldTypes.register('field.onoff', {
    apply(form, value, field) {
        if(!value) return false;
        form.querySelectorAll(`[name="${field.name}"]`).forEach((input) => {
            input.checked = input.value == value;
        });
    },
});

// 에디터. 편집기는 값이 들어간 뒤(refresh) 만들고 BuilderForm.of(form).editors[{id}-quill] 에 둔다. 저장되는 값은 숨은 입력이다
BuilderFieldTypes.register('field.quill', {
    selector: '.textarea-quill',

    apply(form, value, field) {
        // HTML 을 그대로 넣는 예외: 저장 때 서버가 정화한 값이다 (sanitize_rich_html). 값이 없으면(등록 화면·NULL) 빈 내용
        document.getElementById(`${field.id}-quill`).innerHTML = value ?? '';
        form[field.name].value = value ?? '';
    },

    refresh(node, form) {
        const editor = BuilderForm.of(form).editors[node.id] = new Quill(`#${node.id}`, {
            bounds: `#${node.id}`,
            placeholder: 'Type Something...',
            modules: {
                formula: true,
                toolbar: toolbarDefault.quill
            },
            theme: 'snow'
        });

        // 내용이 바뀔 때마다 hidden 입력에 넣는다 (전에는 keydown 만 봐서 붙여넣기·툴바 서식이 빠질 수 있었음)
        editor.on('text-change', function() {
            $(`[data-textarea-id="${node.id}"]`).val(editor.root.innerHTML);
        });
    },
});

// 끌어놓기 파일 칸. 요소에 거는 옵션·미리보기는 app-page-utils.js 의 setDropzone·setDropzoneExistingFile
// Dropzone.instances 에는 화면의 모든 드롭존이 있으므로 폼 안의 것만 다룬다
BuilderFieldTypes.register('field.dropzone', {
    selector: '.dropzone-wrapper',

    instances(form) {
        return window['Dropzone'] ? Dropzone.instances.filter((inst) => form.contains(inst.element)) : [];
    },

    init(node) {
        setDropzone(node);
    },

    apply(form, value, field) {
        // 기존 파일을 그 필드의 드롭존에 미리보기로 (전에는 thumbnail 필드 고정)
        setTimeout(() => {
            if(value === undefined) console.warn(`applyFrmValues : data doesn't have '${field.name}'.`);
            const files = isArray(value) ? value : (value ? [value] : []);
            const inst = this.instances(form).find((item) => item.element.getAttribute('data-field') === field.field);
            if(!inst || !files.length || !files[0].file_id) return;
            setDropzoneExistingFile(inst, files[0], field.field);
        }, 0);
    },

    // 고른 파일과 기존 파일 미리보기를 비운다 — 남으면 사이드 폼을 닫고 연 다음 행의 저장에 섞인다
    reset(node, form) {
        const inst = this.instances(form).find((item) => item.element === node);
        if(!inst) return;
        inst.removeAllFiles(true);
        inst.existingFile?.previewElement?.remove();
        inst.existingFile = null;
        // 안내 문구를 다시 보인다 (Dropzone 기본 reset: dz-started 를 뺌)
        inst.emit('reset');
    },

    read(form, formData) {
        this.instances(form).forEach((inst) => {
            const field = inst.element.getAttribute('data-field');
            if(inst.files.length === 1) {
                formData.append(`${field}`, inst.files[0]);
            }else{
                inst.files.forEach((file, index) => {
                    formData.append(`${field}[${index}]`, file);
                });
            }
        });
    },
});

// 태그 입력. 값 넣기는 일반 custom 칸과 같다 (app-page-form.js switch 의 기본 분기)
BuilderFieldTypes.register('field.tag', {
    selector: '.tagify',

    init(node) {
        // 에셋은 태그 칸(custom.tag-base)이 있는 화면에만 붙는다. 다른 칸에 클래스만 준 경우 폼 전체가 멈추지 않게 한다
        if(window['Tagify'] === undefined) {
            console.warn('Tagify lib is not loaded');
            return;
        }
        new Tagify(node, appPlugins.form.tagify?.[node.name] ?? {
            // valuesArr 는 [{value:…}, {value:…}, …]
            originalInputValueFormat: valuesArr => {
                // ["aa","bb"] 형태의 배열을 JSON 문자열로
                return valuesArr.map(item => item.value);
            }
        });
    },
});

// 레코드 고르기. 저장되는 값은 숨은 입력이고 글자 칸({id}-text)은 보여 주기만 한다. 서버가 준비한 값은 data-picker 에 있다
BuilderFieldTypes.register('field.record-picker', {
    selector: '.record-picker',

    parts(node) {
        const id = node.dataset.fieldId;
        return {
            input: document.getElementById(id),
            text: document.getElementById(`${id}-text`),
            clear: node.querySelector('[data-picker-action="clear"]'),
            open: node.querySelector('[data-picker-action="open"]'),
            picker: JSON.parse(node.dataset.picker || '{}'),
        };
    },

    set(node, id, text) {
        const { input, text: textInput } = this.parts(node);
        input.value = id;
        textInput.value = text;
        this.refresh(node);
    },

    /** 사용자가 바꿨다: 다른 칸(show_if 등)과 화면 검사에 알린다 */
    change(node, form, id, text) {
        const { input } = this.parts(node);
        this.set(node, id, text);
        input.dispatchEvent(new Event('change', { bubbles: true }));
        const { fv } = BuilderForm.of(form);
        if(fv?.fields?.[input.name]) fv.revalidateField(input.name);
    },

    init(node, form) {
        const { clear, open, picker } = this.parts(node);
        clear.addEventListener('click', () => this.change(node, form, '', ''));
        open?.addEventListener('click', async () => {
            const picked = await BuilderModal.open({ source: picker.source, mode: 'pick', text: picker.text, params: { filter: picker.where } });
            if(picked) this.change(node, form, picked.id, picked.text);
        });
        this.refresh(node);
    },

    /** 저장된 값의 글자는 고를 목록의 API 에서 읽는다. 볼 수 없거나 지워진 행이면 식별자를 그대로 보여 준다 */
    apply(form, value, field) {
        const node = form.querySelector(`.record-picker[data-field-id="${field.id}"]`);
        if(!node) return;
        const id = String(value ?? '');
        this.set(node, id, id);

        const { input, text, picker } = this.parts(node);
        if(id === '' || !picker.api || !picker.text) return;
        $.ajax({ url: `${picker.api}/${encodeURIComponent(id)}`, dataType: 'json' }).done((response) => {
            const row = Array.isArray(response.data) ? response.data[0] : response.data;
            // 그 사이 다른 값으로 바뀌었으면 넣지 않는다
            if(input.value === id && row?.[picker.text]) text.value = row[picker.text];
        });
    },

    /** 고칠 수 없는 칸(editable·writable false)은 버튼을 잠근다 */
    refresh(node) {
        const { input, clear, open } = this.parts(node);
        const isLocked = input.hasAttribute('readonly');
        clear.classList.toggle('d-none', isLocked || input.value === '');
        if(open) open.disabled = isLocked;
    },

    reset(node) {
        const { input, text } = this.parts(node);
        if(input.value === '') text.value = '';
        this.refresh(node);
    },
});

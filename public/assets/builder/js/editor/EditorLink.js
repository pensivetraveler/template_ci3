/**
 * 링크의 입력: 이 사이트의 페이지·다른 사이트·메일·전화 가운데 고르고 그에 맞는 칸을 채운다 (docs/builder/v6-visual-builder.md 3-7).
 * 종류는 저장하지 않고 주소에서 알아낸다. 종류만 바꾼 동안에는 지금 주소가 그대로다.
 * 고를 페이지는 서버가 준다(PageEditor::getLinkPages). 여기서 거르는 것은 편의이고, 쓸 수 없는 주소는 저장할 때 서버가 거절한다
 */
class EditorLink {
    static KINDS = ['page', 'web', 'mail', 'tel', 'direct'];

    static make(panel, name, schema, option) {
        return new EditorLink(panel, name, schema, option).field;
    }

    /** option.kinds 는 고를 수 있는 종류 */
    constructor(panel, name, schema, option) {
        const { text } = panel;
        Object.assign(this, { panel, option, isRequired: Boolean(schema.required), pages: panel.choices.pages, value: '', kind: '' });
        this.kinds = (option.kinds ?? EditorLink.KINDS).filter((kind) => kind !== 'page' || this.pages.length);

        const box = panel.makeGroup(option.label, option.help);
        this.kindInput = this.makeSelect(text.link_kind);
        this.kindInput.append(...['', ...this.kinds].filter((kind) => kind || !this.isRequired).map((kind) => new Option(text[`link_${kind || 'none'}`], kind)));
        this.kindInput.addEventListener('change', () => this.pickKind(this.kindInput.value));
        this.pageInput = this.makeSelect(text.link_page);
        this.pageInput.append(new Option(text.link_pick, ''), ...this.pages.map(({ path, title, access }) => new Option([`${title} (${path})`, text[`access_${access}`]].filter(Boolean).join(' · '), path)));
        this.pageInput.addEventListener('change', () => { if(this.pageInput.value) this.write(this.pageInput.value); });
        this.input = panel.make('input', 'form-control form-control-sm');
        this.input.type = 'text';
        this.input.addEventListener('input', () => this.write(EditorLink.toUrl(this.kind, this.input.value)));
        this.note = panel.make('div', 'form-text');
        this.note.id = panel.makeId();
        this.input.setAttribute('aria-describedby', this.note.id);

        const legend = box.querySelector('legend');
        [this.note, this.input, this.pageInput, this.kindInput].forEach((node) => legend.after(node));
        this.field = Object.assign(panel.addField(name, box, (isForced) => this.refresh(isForced)), { isComposite: true, target: box, focus: () => this.focus() });
    }

    makeSelect(label) {
        const input = this.panel.make('select', 'form-select form-select-sm');
        input.setAttribute('aria-label', label);
        return input;
    }

    static findPage(pages, url) {
        return pages.find(({ path, alias }) => url === path || url === alias);
    }

    getKind(url) {
        if(url === '') return this.isRequired ? this.kinds[0] : '';
        if(EditorLink.findPage(this.pages, url)) return 'page';
        const kind = { http: 'web', https: 'web', mailto: 'mail', tel: 'tel' }[/^(https?(?=:\/\/)|mailto|tel)(?=:)/i.exec(url)?.[1].toLowerCase()];
        return this.kinds.includes(kind) ? kind : 'direct';
    }

    /** 칸에 적은 글을 주소로 */
    static toUrl(kind, text) {
        const url = text.trim();
        if(kind === 'mail') return url && `mailto:${url.replace(/^mailto:/i, '')}`;
        // 010 1234 5678 처럼 띄어 적은 것도 받는다
        if(kind === 'tel') return url && `tel:${url.replace(/^tel:|\s/gi, '')}`;
        if(kind !== 'web' || /^https?:\/\/./i.test(url)) return url;
        // https:// 를 치는 중
        return ['http://', 'https://'].some((start) => start.startsWith(url.toLowerCase())) ? '' : `https://${url}`;
    }

    write(url) {
        this.value = url;
        this.option.set(url === '' && !this.isRequired ? undefined : url);
        this.show(false);
    }

    pickKind(kind) {
        this.kind = kind;
        if(kind === '') this.write('');
        else this.show(true);
    }

    refresh(isForced = false) {
        const url = this.option.get() ?? '';
        // 다른 곳에서 바뀐 값이면 종류도 다시 본다. 여기서 치는 동안에는 고른 종류를 지킨다
        if(this.value !== url || (this.kind === '' && url === '')) {
            this.value = url;
            this.kind = this.getKind(url);
            this.show(true);
        }else this.show(isForced);
    }

    /** isForced 가 아니면 초점이 있는 칸의 글자는 다시 쓰지 않는다 */
    show(isForced) {
        const { kind, value, panel: { text } } = this;
        const isOther = value !== '' && this.getKind(value) !== kind && kind !== 'direct';
        this.kindInput.value = kind;
        this.pageInput.hidden = kind !== 'page';
        this.input.hidden = ['', 'page'].includes(kind);
        this.pageInput.value = EditorLink.findPage(this.pages, value)?.path ?? '';
        this.input.setAttribute('aria-label', text[`link_${kind || 'none'}`]);
        this.note.textContent = [text[`link_${kind}_help`], isOther ? this.panel.fill('link_now', { url: value }) : ''].filter(Boolean).join(' ');
        if(isForced || document.activeElement !== this.input) this.input.value = isOther ? '' : { mail: value.replace(/^mailto:/i, ''), tel: value.replace(/^tel:/i, '') }[kind] ?? value;
    }

    focus() {
        (this.input.hidden ? this.kindInput : this.input).focus();
    }
}

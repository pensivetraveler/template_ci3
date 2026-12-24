/**
 * 다른 화면의 블록을 모달·오프캔버스로 띄우는 쌓기 관리자 (docs/builder/components.md 7-3).
 *
 *   const picked = await BuilderModal.open({ source: 'companies/list', mode: 'pick', text: 'company_name' });
 *   // pick: {id, text}, 고르지 않고 닫으면 null · 그 밖: {changed: 저장·삭제가 있었는지} · 열지 못하면 null
 *
 * - 열기·닫기·포커스·겹치는 순서·깊이 한도(platform_config.modalMaxDepth → common.MODAL_MAX_DEPTH)를 여기서만 다룬다
 * - 띄울 때마다 번호를 붙여 받으므로(id 접미 --m{번호}) 같은 블록이 여러 번 떠도 겹치지 않는다
 * - 닫으면 인스턴스·이벤트·설정·요소를 모두 지운다
 */
const BuilderModal = {
    /** 떠 있는 틀. 뒤가 위 */
    stack: [],
    number: 0,
    isOpening: false,

    get maxDepth() {
        return Number(common.MODAL_MAX_DEPTH) || 3;
    },

    /**
     * @param {string} source  '{class}/{method}[/{widget id}]'
     * @param {string} [mode]  목록의 동작 browse·pick·manage
     * @param {object} [params] filter: 목록 조회에 늘 붙는 조건 {필드: 값}. 권한 경계가 아니다 — 볼 수 있는 행은 API 가 정한다
     * @param {string|number|object} [key] 수정·상세 블록의 레코드
     * @param {string} [layout] modal·offcanvas
     * @param {string} [text]  pick 결과 text 로 쓸 필드 (없으면 id)
     */
    async open({ source, mode = 'browse', params = {}, key = '', layout = 'modal', text = '' }) {
        // 두 번 누르면 하나만 연다
        if(this.isOpening) return null;
        if(this.stack.length >= this.maxDepth) {
            showAlert({ type: 'warning', text: getLocale('Too many windows are open', common.LOCALE) });
            return null;
        }

        const entry = { mode, text, changed: false, picked: null, opener: document.activeElement };
        this.isOpening = true;
        $('#loading').show();
        try {
            const data = await BuilderFragment.load(source, { layout, mode, key, number: ++this.number });
            entry.main = data.main;
            if(params.filter && data.widgets[data.main]) data.widgets[data.main].FIXED_FILTER = params.filter;
            entry.element = BuilderFragment.insert(document.body, data);
        } catch (error) {
            showAlert({ type: 'warning', text: error.message });
            return null;
        } finally {
            this.isOpening = false;
            $('#loading').hide();
        }
        return new Promise((resolve) => {
            entry.resolve = resolve;
            this.show(entry);
        });
    },

    show(entry) {
        const kind = entry.kind = entry.element.classList.contains('offcanvas') ? 'offcanvas' : 'modal';
        if(!this.stack.length) document.addEventListener('show.bs.modal', this.raise);
        this.stack.push(entry);

        // 목록은 폭을 재므로 다 보인 뒤에 만든다
        entry.element.addEventListener(`shown.bs.${kind}`, (event) => {
            if(event.target !== entry.element) return;
            try {
                BuilderFragment.mount(entry.element);
                this.connect(entry);
            } catch (error) {
                console.error('BuilderModal :', error);
                showAlert({ type: 'warning', text: getLocale('Request Failed', common.LOCALE) });
                this.close(entry);
            }
        }, { once: true });
        // 안쪽 요소의 hidden 이벤트도 올라온다
        entry.element.addEventListener(`hidden.bs.${kind}`, (event) => {
            if(event.target === entry.element) this.finish(entry);
        });

        entry.instance = kind === 'modal' ? new bootstrap.Modal(entry.element) : new bootstrap.Offcanvas(entry.element);
        entry.instance.show();
        this.placeBackdrop(entry.element, kind);
    },

    /**
     * 겹치는 순서는 문서 순서로 정한다: 모달·오프캔버스·알림창(swal)의 z-index 가 모두 같으므로 body 끝에 붙인 것이 위에 온다.
     * 틀마다 z-index 를 올리면 알림창·선택 목록·달력이 뒤로 숨는다. 뒤 막만 그 창과 같은 층으로 올려 바로 앞에 둔다
     */
    placeBackdrop(element, kind) {
        const backdrop = [...document.querySelectorAll(`.${kind}-backdrop`)].pop();
        if(!backdrop) return;
        backdrop.style.zIndex = getComputedStyle(element).zIndex;
        element.before(backdrop);
    },

    /** 떠 있는 틀에서 다른 모달(좁은 화면의 접힌 열 등)이 열리면 그것도 맨 위에 둔다 */
    raise(event) {
        if(BuilderModal.stack.some((entry) => entry.element === event.target)) return;
        // 뒤 막은 이 이벤트 뒤에 생긴다
        setTimeout(() => {
            const top = BuilderModal.stack[BuilderModal.stack.length - 1]?.element;
            if(top && event.target.compareDocumentPosition(top) & Node.DOCUMENT_POSITION_FOLLOWING) document.body.append(event.target);
            BuilderModal.placeBackdrop(event.target, 'modal');
        });
        event.target.addEventListener('hidden.bs.modal', () => BuilderModal.restore(), { once: true });
    },

    /** 폼은 저장하면 닫고, 보여 준 문구는 폼이 낸다 (BuilderForm.getPageMove) */
    connect(entry) {
        const instance = BuilderWidgets.get(entry.main);
        if(instance instanceof BuilderForm) {
            instance.onSaved = () => {
                entry.changed = true;
                this.close(entry);
            };
        }
    },

    /** 요소가 든 틀 */
    find(node) {
        return this.stack.find((entry) => entry.element.contains(node)) ?? null;
    },

    /** 고르기 목록에서 행을 골랐다 */
    pick(list, row) {
        const entry = this.find(list.element);
        if(!entry || entry.mode !== 'pick' || !row) return;
        const id = row[list.context.IDENTIFIER[0]];
        entry.picked = { id, text: String((entry.text && row[entry.text]) || id) };
        this.close(entry);
    },

    /** 틀 안의 목록에서 저장·삭제가 있었다 */
    markChanged(node) {
        const entry = this.find(node);
        if(entry) entry.changed = true;
    },

    /** 위에 쌓인 것이 있으면 함께 닫는다 */
    close(entry = this.stack[this.stack.length - 1]) {
        const index = this.stack.indexOf(entry);
        if(index < 0) return;
        this.stack.slice(index).reverse().forEach((item) => item.instance.hide());
    },

    /** 닫힌 뒤 정리 */
    finish(entry) {
        const index = this.stack.indexOf(entry);
        if(index < 0) return;
        this.stack.splice(index, 1);
        entry.instance.dispose();
        const saving = BuilderWidgets.get(entry.main)?.saving;
        BuilderFragment.remove(entry.element);
        if(!this.stack.length) document.removeEventListener('show.bs.modal', this.raise);
        this.restore();
        if(entry.opener?.isConnected) entry.opener.focus();
        const resolve = () => entry.resolve(entry.mode === 'pick' ? entry.picked : { changed: entry.changed });
        // 저장 중에 닫았으면 끝난 뒤에 알린다 (여는 쪽이 목록을 새로 그린다)
        if(saving) saving.done(() => { entry.changed = true; }).always(resolve);
        else resolve();
    },

    /** 부트스트랩은 모달 하나를 전제로 닫을 때 본문 스크롤 잠금과 포커스 가두기를 푼다 → 아래에 남은 창의 것을 되돌린다 */
    restore() {
        const open = [...document.querySelectorAll('.modal.show, .offcanvas.show')].pop();
        if(!open) return;
        const isModal = open.classList.contains('modal');
        if(isModal) {
            document.body.classList.add('modal-open');
            document.body.style.overflow = 'hidden';
        }
        const instance = (isModal ? bootstrap.Modal : bootstrap.Offcanvas).getInstance(open);
        // 위 창이 이벤트만 떼어 가서 켜져 있는 줄로 남아 있다 → 껐다 켠다
        instance?._focustrap?.deactivate?.();
        instance?._focustrap?.activate?.();
    },
};

/** 다른 화면의 블록을 띄우는 버튼(block.modal-trigger). 닫히면 요소에서 modalClosed 이벤트가 난다 (detail 은 open() 의 결과) */
class BuilderModalTrigger {
    constructor(element, id, config) {
        this.element = element;
        this.id = id;
        this.config = config;
    }

    init() {
        this.element.addEventListener('click', () => this.open());
    }

    async open() {
        const { SOURCE: source, MODE: mode, LAYOUT: layout, TEXT: text, RELOAD: reload } = this.config;
        // 조회 조건은 서버가 화면 문맥으로 채워 버튼에 적어 둔다
        const filter = JSON.parse(this.element.dataset.filter || '{}');
        const result = await BuilderModal.open({ source, mode, layout, text, params: { filter } });
        if(result === null && mode !== 'pick') return;
        if(result?.changed && reload) BuilderWidgets.get(reload)?.reload();
        this.element.dispatchEvent(new CustomEvent('modalClosed', { detail: result }));
    }
}

BuilderWidgets.register('block.modal-trigger', (element, id, config) => new BuilderModalTrigger(element, id, config));

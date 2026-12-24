/**
 * 시스템 코드 블록(block.system-code): 대분류 탭, 코드 목록(BuilderList)과 그 옆 폼, 대분류 폼.
 * 뷰는 layout/block_system_code.php. 대분류 버튼(.add-big-cd·.edit-big-cd·.delete-big-cd)과 탭은 이 요소 안의 것만 받는다.
 *
 * 설정(common.WIDGETS[id]): list = 코드 목록 widget id, big = 대분류(소분류 000) 폼 widget id
 */
class BuilderSystemCode {
    constructor(element, id, config) {
        this.element = element;
        this.id = id;
        this.config = config;
        /** API_URI·API_PARAMS 등. 목록·폼도 같은 것을 읽으므로 고른 대분류(API_PARAMS.big_cd)가 목록 조회에 붙는다 */
        this.context = BuilderWidgets.context(id);
        /** 코드 목록(BuilderList) */
        this.list = null;
        /** 대분류 폼(BuilderForm) */
        this.bigForm = null;
        /** 이 블록이 건 이벤트. destroy() 가 한 번에 끊는다 */
        this.listeners = new AbortController();
        this.actions = {
            '.add-big-cd': () => this.bigForm.ready('create'),
            '.edit-big-cd': () => {
                this.bigForm.ready('update');
                this.bigForm.fetch(this.bigKey);
            },
            '.delete-big-cd': () => deleteData(this.bigKey, { callback: reload }, this.context),
        };
    }

    init() {
        this.list = this.mountChild(this.config.list);
        this.adjustTable();
        this.prepareBigForm();

        const options = { signal: this.listeners.signal };
        this.element.addEventListener('shown.bs.tab', (event) => {
            if(event.target.closest('.system-code-nav .nav-item')?.dataset.id) this.adjustTable();
        }, options);
        this.element.addEventListener('click', (event) => {
            const tab = event.target.closest('.system-code-nav .nav-item');
            if(tab) {
                this.selectBigCd(tab.dataset.id);
                return;
            }
            const selector = Object.keys(this.actions).find((name) => event.target.closest(name));
            if(selector) this.actions[selector]();
        }, options);
    }

    /** 목록과 폼은 자기 인스턴스가 따로 정리한다 (BuilderWidgets.unmount) */
    destroy() {
        this.listeners.abort();
    }

    mountChild(id) {
        const element = this.element.querySelector(`[data-widget="${id}"]`);
        if(element === null) throw new Error(`${id} is not exist`);
        return BuilderWidgets.mountElement(element);
    }

    /** 지금 대분류 행의 키 */
    get bigKey() {
        return { cmb_cd: this.context.API_PARAMS.big_cd + '000' };
    }

    /** 안내 탭이면 비운다 */
    selectBigCd(bigCd) {
        if(!bigCd) {
            delete this.context.API_PARAMS.big_cd;
            return;
        }
        this.context.API_PARAMS.big_cd = bigCd;
        this.list.table.ajax.reload(null, false);
    }

    /** 숨은 탭에서 그린 표의 칸 폭을 다시 맞춘다. 보던 쪽은 그대로 */
    adjustTable() {
        this.list.table.responsive.recalc().columns.adjust().draw(false);
    }

    prepareBigForm() {
        const form = this.bigForm = this.mountChild(this.config.big);
        onLoadedLayout(form.form);
        preparePlugins(form.form);
        form.bindOffcanvas();
        form.validate({
            side: true,
            onMessagePlaced: moveMessageOutOfInputGroup,
            onValid: () => form.save({
                query: true,
                success: () => showAlert({
                    type: 'success',
                    title: 'Complete',
                    text: form.savedMessage,
                    callback: reload,
                }),
                error: (jqXHR) => form.markServerErrors(jqXHR),
            }),
        });
    }
}

BuilderWidgets.register('block.system-code', (element, id, config) => new BuilderSystemCode(element, id, config));

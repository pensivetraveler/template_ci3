/**
 * 화면 블록의 등록·마운트. 서버가 common.WIDGETS[{id}] = {component, …설정} 을 내려 주고(BuilderWebWidgetTrait),
 * [data-widget="{id}"] 요소마다 컴포넌트 이름으로 인스턴스를 만든다. 칸은 BuilderFieldTypes 가 맡는다.
 *
 * - 화면이 준비되면 저절로 마운트한다. 화면 스크립트($addJS['tail'])의 $(function(){…}) 보다 먼저 돌아 BuilderWidgets.get(id) 로 꺼내 쓴다
 * - API_URI·IDENTIFIER·PAGE_*_URI 처럼 화면에 하나뿐인 common 값은 context(id) 로 읽는다. widgets 화면의 블록은 자기 값(설정 CONTEXT)이 있다
 * - 만든 뒤 init() 을 부른다. 등록하지 않은 컴포넌트는 건너뛴다
 */
const BuilderWidgets = {
    components: {},
    instances: new Map(),
    contexts: new Map(),

    /** create(요소, id, 설정) 은 인스턴스를 돌려준다 */
    register(component, create) {
        this.components[component] = create;
    },

    /** 선택자·id 접두로 쓰므로 형식을 검사한다 (서버 addWidgetVars 와 같은 규칙) */
    isValidId(id) {
        return typeof id === 'string' && /^[a-z0-9][a-z0-9-]*$/.test(id);
    },

    config(id) {
        return common.WIDGETS?.[id] ?? {};
    },

    /**
     * 블록이 쓰는 화면 값. 설정 CONTEXT 에 있는 것은 그 값, 없는 것은 common 의 지금 값이다. CONTEXT 가 없는 화면은 common 그대로.
     * 목록에 딸린 옆 폼·모달 상세(설정 owner)는 그 목록의 값을 쓴다
     */
    context(id) {
        const config = this.config(id);
        if(!config.CONTEXT) return config.owner ? this.context(config.owner) : common;

        if(!this.contexts.has(id)) {
            const context = Object.assign(Object.create(common), config.CONTEXT);
            // PHP 의 빈 배열
            if(Array.isArray(context.API_PARAMS)) context.API_PARAMS = {};
            this.contexts.set(id, context);
        }
        return this.contexts.get(id);
    },

    /** 요소가 들어 있는 블록의 화면 값 */
    contextOf(node) {
        const element = node?.closest?.('[data-widget]');
        return element ? this.context(element.dataset.widget) : common;
    },

    /** 블록의 버튼을 찾을 범위. widgets 화면은 그 블록 안, 아니면 화면 전체(전용 뷰가 블록 밖에 버튼을 둘 수 있다) */
    scope(id) {
        return this.config(id).CONTEXT ? this.element(id) : document;
    },

    /** 블록 요소. 없으면 null */
    element(id) {
        return this.isValidId(id) ? document.querySelector(`[data-widget="${id}"]`) : null;
    },

    get(id) {
        return this.instances.get(id) ?? null;
    },

    /** root 안의 블록 요소. 틀 없는 fragment 처럼 root 자신이 블록이면 함께 */
    elements(root) {
        return [...(root.matches?.('[data-widget]') ? [root] : []), ...root.querySelectorAll('[data-widget]')];
    },

    /** 블록 하나가 실패해도 나머지는 만든다. 실패한 블록의 id 를 돌려준다 */
    mount(root = document) {
        return this.elements(root).filter((element) => {
            try {
                this.mountElement(element);
                return false;
            } catch (error) {
                console.error(`${element.dataset.widget} :`, error);
                return true;
            }
        }).map((element) => element.dataset.widget);
    },

    /** 이미 만든 id 면 그 인스턴스를 돌려준다 (목록이 자기 옆 폼을 먼저 만드는 경우) */
    mountElement(element) {
        const id = element.dataset.widget;
        if(!this.isValidId(id)) throw new Error(`BuilderWidgets : invalid widget id '${id}'`);
        if(this.instances.has(id)) return this.instances.get(id);

        const config = this.config(id);
        const create = this.components[config.component];
        if(!create) return null;

        const instance = create(element, id, config);
        // init 안에서 부르는 화면별 훅이 BuilderWidgets.get(id) 를 쓸 수 있게 먼저 넣는다
        this.instances.set(id, instance);
        try {
            instance.init();
        } catch (error) {
            // 만들다 만 인스턴스와 문서에 건 이벤트를 남기지 않는다
            this.discard(id, instance);
            throw error;
        }
        return instance;
    },

    /** 마운트만으로 시작하지 않는 블록(폼·상세)을 연다. 목록에 딸린 옆 폼·모달 상세는 목록이 연다 */
    open(id) {
        const instance = this.get(id);
        if(instance instanceof BuilderForm && instance.config.FORM_MODE) instance.openPage(instance.config.FORM_MODE);
        else if(instance instanceof BuilderView && instance.config.VIEW_TYPE !== 'modal') instance.openPage();
    },

    /** root 안(자기 포함)의 인스턴스를 없앤다. destroy() 가 요소 밖에 남는 것(document 이벤트, body 에 붙은 달력 등)을 지운다 */
    unmount(root) {
        this.instances.forEach((instance, id) => {
            if(!instance.element && !instance.form) return;
            if(!root.contains(instance.element ?? instance.form)) return;
            this.discard(id, instance);
        });
    },

    discard(id, instance) {
        try {
            instance.destroy?.();
        } catch (error) {
            console.error(`${id} :`, error);
        }
        this.instances.delete(id);
        this.contexts.delete(id);
    },
};

$(function () {
    BuilderWidgets.mount();
});

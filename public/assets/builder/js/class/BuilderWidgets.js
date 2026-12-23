/**
 * 화면 블록의 등록·마운트. 서버가 common.WIDGETS[{id}] = {component, …설정} 을 내려 주고(BuilderWebWidgetTrait),
 * [data-widget="{id}"] 요소마다 컴포넌트 이름으로 인스턴스를 만든다. 칸은 BuilderFieldTypes 가 맡는다.
 *
 * - 화면이 준비되면 저절로 마운트한다. 화면 스크립트($addJS['tail'])의 $(function(){…}) 보다 먼저 돌아 BuilderWidgets.get(id) 로 꺼내 쓴다
 * - 만든 뒤 init() 을 부른다. 등록하지 않은 컴포넌트는 건너뛴다
 */
const BuilderWidgets = {
    components: {},
    instances: new Map(),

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

    /** 블록 요소. 없으면 null */
    element(id) {
        return this.isValidId(id) ? document.querySelector(`[data-widget="${id}"]`) : null;
    },

    get(id) {
        return this.instances.get(id) ?? null;
    },

    mount(root = document) {
        root.querySelectorAll('[data-widget]').forEach((element) => this.mountElement(element));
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
        instance.init();
        return instance;
    },
};

$(function () {
    BuilderWidgets.mount();
});

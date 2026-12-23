/**
 * 화면 블록의 등록·마운트. 서버가 common.WIDGETS[{id}] = {component, …설정} 을 내려 주고(BuilderWebWidgetTrait),
 * mount() 가 [data-widget="{id}"] 요소마다 컴포넌트 이름으로 인스턴스를 만든다. 칸은 BuilderFieldTypes 가 맡는다.
 *
 * - 인스턴스는 new Class(요소, id, 설정) 뒤 init() 을 부른다. BuilderWidgets.get(id) 로 꺼낸다.
 * - 등록하지 않은 컴포넌트는 건너뛴다. 전용 화면(메뉴 관리·시스템 설정 등)은 자기 스크립트가 인스턴스를 다룬다.
 */
const BuilderWidgets = {
    components: {},
    instances: new Map(),

    register(component, WidgetClass) {
        this.components[component] = WidgetClass;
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
        const WidgetClass = this.components[config.component];
        if(!WidgetClass) return null;

        const instance = new WidgetClass(element, id, config);
        // init 안에서 부르는 화면별 훅이 BuilderWidgets.get(id) 를 쓸 수 있게 먼저 넣는다
        this.instances.set(id, instance);
        instance.init();
        return instance;
    },
};

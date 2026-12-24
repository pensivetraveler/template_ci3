/**
 * 로그 목록(block.log-list) 인스턴스. 조회·그리기는 CommonLogList 가 하고, 여기서는 블록의 설정과 요소를 잇는다.
 * 요소는 자기 [data-widget] 안의 data-log 로만 찾는다 (뷰 layout/block_log.php).
 *
 * 설정(common.WIDGETS[id]): LOG_LIMIT(한 쪽의 행 수)·LOG_INTERVAL(자동 갱신 간격 ms), filter = 검색 폼의 widget id
 */
class BuilderLogList extends CommonLogList {
    constructor(element, id, config) {
        const context = BuilderWidgets.context(id);
        const part = (name) => `[data-log="${name}"]`;
        super({
            root: element,
            apiUri: context.API_URI,
            apiParams: { ...context.API_PARAMS },

            // 검색 폼은 블록 안의 다른 widget 이다. 선택자 자리에 요소를 준다
            filterSelector: BuilderWidgets.element(config.filter),
            templateSelector: element.querySelector(part('item')),

            listSelector: part('list'),
            noResultSelector: part('empty'),
            noResultMessageSelector: part('empty-message'),
            spinnerSelector: part('spinner'),
            listInfoSelector: part('info'),
            playSelector: part('play'),
            stopSelector: part('stop'),
            refreshSelector: part('refresh'),
            pageLengthSelector: part('length'),

            limit: config.LOG_LIMIT,
            pollingInterval: config.LOG_INTERVAL,
        });
        this.element = element;
        this.id = id;
        this.config = config;
        this.request = null;
        this.isDestroyed = false;
    }

    fetch() {
        // 지운 뒤 늦게 온 검색 버튼·타이머
        if(this.isDestroyed) return null;
        this.request = super.fetch();
        return this.request;
    }

    /** 자동 갱신·이벤트를 멈추고, 아직 오지 않은 응답이 지운 요소를 그리지 않게 한다 (BuilderWidgets.unmount) */
    destroy() {
        this.isDestroyed = true;
        super.destroy();
        this.request?.abort();
    }
}

BuilderWidgets.register('block.log-list', (element, id, config) => new BuilderLogList(element, id, config));

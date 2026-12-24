/**
 * 통계 숫자 카드(block.stat) 인스턴스: 서버가 집계한 값 하나를 글자로 넣는다.
 * 요소는 자기 [data-widget] 안의 data-stat 로만 찾는다 (뷰 layout/block_stat.php).
 *
 * 설정(common.WIDGETS[id]): DATA_URI·SOURCE(무엇을 세는지는 서버가 이 이름으로 읽음)
 */
class BuilderStat {
    constructor(element, id, config) {
        this.element = element;
        this.id = id;
        this.config = config;
        this.request = null;
        this.isDestroyed = false;
    }

    find(name) {
        return this.element.querySelector(`[data-stat="${name}"]`);
    }

    init() {
        this.reload();
    }

    reload() {
        if(this.isDestroyed) return;
        this.cancel();
        const request = this.request = executeAjax({
            url: this.config.DATA_URI,
            data: { source: this.config.SOURCE },
            success: (response) => {
                if(!this.isStale(request)) this.show(response.data[0].value);
            },
            error: (jqXHR) => {
                if(!this.isStale(request)) this.show(null, getAjaxErrorMessage(jqXHR));
            },
        });
    }

    isStale(request) {
        return this.isDestroyed || this.request !== request;
    }

    /** jQuery 의 abort() 는 그 자리에서 error 를 부른다 → 먼저 비워 두어 오류로 보이지 않게 한다 */
    cancel() {
        const request = this.request;
        this.request = null;
        request?.abort();
    }

    /** 값이 없으면(평균인데 행이 없음, 오류) 0 이 아니라 - */
    show(value, message = '') {
        this.find('value').textContent = value === null ? '-' : Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 });
        const element = this.find('message');
        element.textContent = message;
        element.classList.toggle('d-none', !message);
    }

    destroy() {
        this.isDestroyed = true;
        this.cancel();
    }
}

BuilderWidgets.register('block.stat', (element, id, config) => new BuilderStat(element, id, config));

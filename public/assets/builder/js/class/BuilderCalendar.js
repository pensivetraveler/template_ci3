/**
 * 달력(block.calendar) 인스턴스: FullCalendar 에 그 리소스의 레코드를 보여 준다. 보기 전용이다.
 * 요소는 자기 [data-widget] 안의 data-calendar 로만 찾는다 (뷰 layout/block_calendar.php).
 *
 * 설정(common.WIDGETS[id]): DATA_URI·SOURCE(서버가 이 이름으로 칸 설정을 다시 읽음), CALENDAR_VIEW(month·list),
 * STACK.view(누르면 모달로 띄울 상세의 주소. 없으면 누를 수 없다)
 */
class BuilderCalendar {
    constructor(element, id, config) {
        this.element = element;
        this.id = id;
        this.config = config;
        this.calendar = null;
        this.request = null;
        this.isDestroyed = false;
    }

    static get colors() {
        return ['primary', 'secondary', 'success', 'info', 'warning', 'danger'];
    }

    find(name) {
        return this.element.querySelector(`[data-calendar="${name}"]`);
    }

    text(key) {
        return getLocale(key, common.LOCALE);
    }

    init() {
        const options = {
            plugins: [dayGridPlugin, listPlugin],
            initialView: this.config.CALENDAR_VIEW === 'list' ? 'listMonth' : 'dayGridMonth',
            headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,listMonth' },
            // 번들에 언어 파일이 없다. 날짜 이름은 브라우저(Intl)가 만든다
            locale: {
                code: document.documentElement.lang || 'ko',
                buttonText: { today: this.text('Today'), month: this.text('Month'), list: this.text('List') },
                allDayText: this.text('All day'),
                noEventsText: this.text('No data to display'),
                moreLinkText: (count) => `+${count} ${this.text('more')}`,
            },
            height: 'auto',
            dayMaxEvents: 3,
            editable: false,
            selectable: false,
            events: (range, success, failure) => this.fetch(range, success, failure),
        };
        if(this.config.STACK?.view) {
            options.eventClick = (info) => {
                info.jsEvent.preventDefault();
                this.open(info.event.extendedProps.key);
            };
        }
        this.calendar = new Calendar(this.find('body'), options);
        this.calendar.render();
    }

    /** 보이는 기간만 받는다. end 는 그날 앞까지 */
    fetch(range, success, failure) {
        this.cancel();
        const request = this.request = executeAjax({
            url: this.config.DATA_URI,
            data: { source: this.config.SOURCE, start: this.formatDate(range.start), end: this.formatDate(range.end) },
            success: (response) => {
                if(this.isStale(request)) return;
                const { events, truncated } = response.data[0];
                this.showMessage(truncated ? this.text('Too many items to display') : '');
                success(events.map((item) => this.toEvent(item)));
            },
            error: (jqXHR) => {
                if(this.isStale(request)) return;
                const message = getAjaxErrorMessage(jqXHR);
                this.showMessage(message);
                failure(new Error(message));
            },
        });
    }

    /** 지운 뒤나 다른 달로 넘어간 뒤 늦게 온 응답 */
    isStale(request) {
        return this.isDestroyed || this.request !== request;
    }

    /** jQuery 의 abort() 는 그 자리에서 error 를 부른다 → 먼저 비워 두어 오류로 보이지 않게 한다 */
    cancel() {
        const request = this.request;
        this.request = null;
        request?.abort();
    }

    /** 제목은 FullCalendar 가 글자로 넣는다. 색은 정해진 이름만 클래스가 된다 */
    toEvent({ key, title, start, end, allDay, color }) {
        const name = BuilderCalendar.colors.includes(color) ? color : 'primary';
        return { title, start, end, allDay, classNames: [`fc-event-${name}`], extendedProps: { key } };
    }

    /** 화면 시각 기준 Y-m-d (toISOString 은 UTC 라 하루 어긋난다) */
    formatDate(date) {
        const pad = (number) => String(number).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    }

    showMessage(text) {
        const element = this.find('message');
        element.textContent = text;
        element.classList.toggle('d-none', !text);
    }

    async open(key) {
        const result = await BuilderModal.open({ source: this.config.STACK.view, key });
        if(result?.changed) this.reload();
    }

    reload() {
        if(!this.isDestroyed) this.calendar?.refetchEvents();
    }

    /** 달력이 건 창 크기 이벤트 등을 떼고, 아직 오지 않은 응답을 버린다 (BuilderWidgets.unmount) */
    destroy() {
        this.isDestroyed = true;
        this.cancel();
        this.calendar?.destroy();
        this.calendar = null;
    }
}

BuilderWidgets.register('block.calendar', (element, id, config) => new BuilderCalendar(element, id, config));

/**
 * 차트(block.chart) 인스턴스: 서버가 집계한 값을 ApexCharts 로 그린다.
 * 요소는 자기 [data-widget] 안의 data-chart 로만 찾는다 (뷰 layout/block_chart.php).
 *
 * 설정(common.WIDGETS[id]): DATA_URI·SOURCE(무엇을 세는지는 서버가 이 이름으로 읽음), CHART_TYPE(line·bar·donut),
 * CHART_AGGREGATE(count·sum·avg — 보이는 이름에만), CHART_UNIT('' 이면 묶음별, day·month 면 날짜순)
 */
class BuilderChart {
    constructor(element, id, config) {
        this.element = element;
        this.id = id;
        this.config = config;
        this.chart = null;
        this.request = null;
        this.isDestroyed = false;
    }

    /** 색각 이상·배경 대비를 확인한 순서 (밝은 화면 #fff, 어두운 화면 #30334e). 순서를 바꾸지 않는다 */
    static get palette() {
        return {
            light: ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'],
            dark: ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#9887ef', '#eb6263'],
            others: '#9c9c9c',
        };
    }

    find(name) {
        return this.element.querySelector(`[data-chart="${name}"]`);
    }

    text(key) {
        return getLocale(key, common.LOCALE);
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
                if(!this.isStale(request)) this.render(response.data[0]);
            },
            error: (jqXHR) => {
                if(this.isStale(request)) return;
                this.clear();
                this.showMessage(getAjaxErrorMessage(jqXHR));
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

    render({ points, others }) {
        this.clear();
        const items = others === null ? points : [...points, { label: this.text('Others'), value: others, isOthers: true }];
        const isEmpty = !items.some(({ value }) => value);
        this.showMessage(isEmpty ? this.text('No data to display') : '');
        if(isEmpty) return;

        this.fillTable(items);
        this.chart = new ApexCharts(this.find('body'), this.getOptions(items));
        this.chart.render();
    }

    get name() {
        return this.text({ sum: 'Sum', avg: 'Average' }[this.config.CHART_AGGREGATE] ?? 'Count');
    }

    format(value) {
        return value === null || value === undefined ? '-' : Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 });
    }

    /**
     * ApexCharts 는 범례와 풍선 도움말을 innerHTML 로 넣는다 → 그 두 곳의 글자는 여기서 이스케이프한다.
     * 축 이름은 글자로 넣으므로 그대로 준다 (이스케이프하면 &lt; 가 보인다)
     */
    getOptions(items) {
        const { CHART_TYPE: type, CHART_UNIT: unit } = this.config;
        const isDark = typeof isDarkStyle !== 'undefined' && isDarkStyle;
        const palette = BuilderChart.palette[isDark ? 'dark' : 'light'];
        const theme = window.config[isDark ? 'colors_dark' : 'colors'];
        const labels = items.map(({ label }) => String(label));
        const values = items.map(({ value }) => value);
        const textStyle = { colors: theme.bodyColor };

        const options = {
            chart: { type, height: 320, fontFamily: 'inherit', foreColor: theme.bodyColor, toolbar: { show: false }, zoom: { enabled: false }, background: 'transparent' },
            tooltip: { theme: isDark ? 'dark' : 'light', y: { formatter: (value) => this.format(value) } },
        };
        if(type === 'donut') {
            return {
                ...options,
                series: values,
                labels,
                colors: items.map(({ isOthers }, index) => (isOthers ? BuilderChart.palette.others : palette[index])),
                stroke: { width: 2, colors: [theme.cardColor] },
                dataLabels: { enabled: true, formatter: (percent) => `${Math.round(percent)}%` },
                legend: { position: 'bottom', labels: { colors: theme.bodyColor }, formatter: (label, { seriesIndex }) => `${escapeHtml(label)} ${this.format(values[seriesIndex])}` },
                tooltip: { ...options.tooltip, y: { ...options.tooltip.y, title: { formatter: (label) => escapeHtml(label) } } },
            };
        }

        // 날짜는 왼쪽에서 오른쪽, 묶음은 이름이 길 수 있어 가로 막대
        const isHorizontal = type === 'bar' && unit === '';
        // 날짜 축은 월-일만 (연도까지는 풍선 도움말에)
        const formatLabel = (value) => (unit === 'day' ? String(value ?? '').slice(5) : value);
        return {
            ...options,
            series: [{ name: this.name, data: values }],
            colors: [palette[0]],
            stroke: type === 'line' ? { width: 2, curve: 'straight' } : { width: 0 },
            markers: { size: 0, hover: { size: 5 } },
            plotOptions: { bar: { horizontal: isHorizontal, borderRadius: 4, columnWidth: '60%', barHeight: '60%' } },
            dataLabels: { enabled: false },
            grid: { borderColor: theme.borderColor, xaxis: { lines: { show: isHorizontal } }, yaxis: { lines: { show: !isHorizontal } } },
            xaxis: {
                type: 'category',
                categories: labels,
                tickAmount: unit === '' ? undefined : Math.min(6, labels.length - 1) || undefined,
                axisBorder: { color: theme.borderColor },
                axisTicks: { show: false },
                tooltip: { enabled: false },
                labels: { rotate: 0, hideOverlappingLabels: true, style: textStyle, formatter: isHorizontal ? (value) => this.format(value) : formatLabel },
            },
            yaxis: { labels: { style: textStyle, maxWidth: 200, ...(isHorizontal ? {} : { formatter: (value) => this.format(value) }) } },
            tooltip: { ...options.tooltip, x: { formatter: (value, { dataPointIndex } = {}) => escapeHtml(labels[dataPointIndex] ?? value) } },
        };
    }

    fillTable(items) {
        const table = this.find('table');
        const makeRow = (tags) => {
            const row = document.createElement('tr');
            tags.forEach(([tag, text]) => {
                const cell = document.createElement(tag);
                cell.textContent = text;
                row.append(cell);
            });
            return row;
        };
        table.replaceChildren(makeRow([['th', this.text('Item')], ['th', this.name]]), ...items.map(({ label, value }) => makeRow([['th', String(label)], ['td', this.format(value)]])));
    }

    showMessage(text) {
        const element = this.find('message');
        element.textContent = text;
        element.classList.toggle('d-none', !text);
    }

    clear() {
        this.chart?.destroy();
        this.chart = null;
        this.find('table').replaceChildren();
    }

    /** 요소가 문서에 있을 때 부른다 — ApexCharts 는 부모 요소에 건 크기 감시를 뗀다 (BuilderWidgets.unmount) */
    destroy() {
        this.isDestroyed = true;
        this.cancel();
        this.clear();
    }
}

BuilderWidgets.register('block.chart', (element, id, config) => new BuilderChart(element, id, config));

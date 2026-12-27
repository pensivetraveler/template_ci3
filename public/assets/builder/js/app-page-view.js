/**
 * 상세(view) 값 표시 함수와 상세 화면 열기. 불러오기·버튼·모달은 class/BuilderView.js
 * - 값은 textContent 로 넣는다 (응답 값이 HTML 로 해석되지 않도록)
 * - 선택형 필드(options 가 있는 필드)는 값 대신 라벨을, 파일 필드는 다운로드 링크를 보여 준다
 */

function createViewFileLink(item, context = common) {
	const wrap = document.createElement('div');
	wrap.className = 'form-list-item d-flex align-items-center';

	const badge = document.createElement('div');
	badge.className = 'badge text-body text-truncate';

	const link = document.createElement('a');
	link.href = `${context.CURRENT_URI}/downloader/${encodeURIComponent(item.file_id)}`;

	const icon = document.createElement('i');
	icon.className = 'ri-file-download-fill ri-16px align-middle';

	const name = document.createElement('span');
	name.className = 'h6 mb-0 align-middle';
	name.textContent = item.orig_name ?? item.file_name ?? '';

	link.append(icon, name);
	badge.append(link);
	wrap.append(badge);
	return wrap;
}

function isViewFileList(value) {
	const list = isArray(value) ? value : [value];
	return list.length > 0 && list.every((item) => item !== null && typeof item === 'object' && Object.hasOwn(item, 'file_id'));
}

/**
 * 선택형 값의 라벨. options 는 {값: 라벨} 또는 [{id, text}] 형태
 */
function getViewOptionLabel(options, value) {
	if(isArray(options)) {
		const found = options.find((option) => option !== null && typeof option === 'object' && String(option.id ?? option.value) === String(value));
		return found ? (found.text ?? found.label ?? value) : value;
	}
	if(options !== null && typeof options === 'object' && Object.hasOwn(options, value)) return options[value];
	return value;
}

function formatViewValue(column, value) {
	if(value === null || value === undefined || value === '') return '';
	const options = column.options ?? null;
	if(options === null || (typeof options === 'object' && Object.keys(options).length === 0)) return value;

	// 다중 선택(체크박스 등)은 구분자로 나눠 각각 라벨로 바꾼다
	const seperator = column.option_attributes?.seperator ?? ',';
	const values = isArray(value) ? value : String(value).split(seperator);
	return values.map((item) => getViewOptionLabel(options, String(item).trim())).join(`${seperator} `);
}

function renderViewValue(element, column, value, context = BuilderWidgets.contextOf(element)) {
	if(isViewFileList(value)) {
		element.replaceChildren(...(isArray(value) ? value : [value]).map((item) => createViewFileLink(item, context)));
		element.classList.remove('d-none');
		return;
	}

	// 켬·끔 스위치(views/builder/custom/onoff)는 글자로 덮지 않고 상태만 맞춘다
	if(element.classList.contains('custom-toggle-wrapper')) {
		const input = element.querySelector('input[type="checkbox"]');
		if(input) input.checked = String(value ?? '') === input.value;
		return;
	}

	if(element.tagName === 'SPAN' || element.tagName === 'DIV' || element.tagName === 'P') {
		const text = formatViewValue(column, value);
		element.textContent = text === '' ? '-' : text;
	}else if(value !== null && value !== undefined) {
		element.value = value;
	}
}

/** 대표 이미지는 배경으로 표시 */
function renderViewThumbnail(element, value) {
	const link = isArray(value) && value.length ? value[0].file_link : null;
	// 모달은 같은 요소를 다시 쓰므로 이전 값을 지운다
	element.style.backgroundImage = link ? `url("${encodeURI(link)}")` : '';
	element.classList.toggle('none', !link);
}

$(function() {
	// 상세 화면에서만 (목록의 모달 상세는 BuilderList.openView, widgets 화면은 app-page-widgets.js 가 연다)
	const view = BuilderWidgets.get('view-detail');
	if(view && !view.config.CONTEXT) view.openPage();
});

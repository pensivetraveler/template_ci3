'use strict';

/**
 * 목록(block.list)의 셀·버튼을 그리는 함수. 표·이벤트·옆 폼 같은 상태는 class/BuilderList.js 의 인스턴스에 있고,
 * 목록이 필요한 함수는 그 인스턴스(list)를 인자로 받는다
 */
$.fn.dataTable.ext.errMode = 'throw';

/**
 * 컬럼 설정 → 그 목록의 화면 값(BuilderList.context). 셀을 그리는 함수는 컬럼만 받고 화면별 js 도 직접 부르므로 인자를 늘리지 않고 여기서 찾는다.
 * 목록의 컬럼이 아니면(화면별 js 가 만든 것) common
 */
const listColumnContexts = new WeakMap();

function setListColumnContext(column, context) {
	listColumnContexts.set(column, context);
}

function getListColumnContext(column) {
	return listColumnContexts.get(column) ?? common;
}

/** 좁은 화면에서 접힌 열을 보여 주는 모달의 내용 */
function renderResponsiveDetails(api, rowIdx, columns) {
	const data = $.map(columns, function (col) {
		return col.title !== '' // ? Do not show row in modal popup if title is blank (for check box)
			? `<tr data-dt-row="${col.rowIndex}" data-dt-column="${col.columnIndex}"><td>${col.title}:</td> <td>${col.data}</td></tr>`
			: '';
	}).join('');

	return data ? $('<table class="table"/><tbody />').append(data) : false;
}

function renderColumn(data, type, full, meta, column) {
	let wrap;
	switch (column.type) {
		case 'button':
			wrap = document.createElement('button');
			wrap.classList.add('btn', 'btn-sm', 'btn-info', 'waves-effect', 'waves-light', 'pe-3', 'ps-3');
			break;
        case 'checkbox':
            wrap = document.createElement('label');
            wrap.classList.add('d-inline-block')
            break;
		case 'text':
		case 'icon':
        case 'img':
		default :
			wrap = document.createElement('span');
			wrap.classList.add('d-inline-block')
			break;
	}

	// class
	if(column.classes.length)
		for(const className of column.classes) wrap.classList.add(className);

	// inner: 서버 값은 텍스트 노드로만 넣는다 (HTML 로 해석되지 않도록)
	let inner;
	if(['recent_dt', 'created_dt', 'updated_dt'].includes(column.field)) {
		if(!data) return '-';
		const dateObj = new Date(data);
		inner = document.createTextNode(dateObj.getFullYear().toString() + '-' + (dateObj.getMonth()+1).toString().padStart(2, '0') + '-' + dateObj.getDate().toString().padStart(2, '0'));
	}else{
		if(Object.hasOwn(column.onclick, 'kind')
			&& column.onclick.kind === 'download'
			&& !column.text
		) {
			column.text = 'Download';
		}

		switch (column.type) {
			case 'text':
				inner = createListText(column.text?getLocale(column.text, common.LOCALE):getListOptionLabel(column, data));
				break;
			case 'button':
                if(data === undefined) {
                    console.warn(`${column.field} is not defined.`, column)
                    return '-';
                }else if(['popup', 'redirect', 'download'].includes(column.onclick.kind)
                    && (data === null || data.length === 0)) {
                    console.warn(`${column.field} onclick data is empty`, column)
                    return '-';
                }
				inner = document.createTextNode(column.text?getLocale(column.text, common.LOCALE):getLocale(column.field, common.LOCALE));
				break;
			case 'icon':
				inner = document.createElement('i');
				inner.className = column.icon ?? '';
				break;
			case 'img':
				if(data === null || !data.length || !Object.hasOwn(data[0], 'file_link')) return '-';
				inner = createListImage(data[0].file_link);
				wrap.setAttribute('data-bs-content', inner.outerHTML);
				break;
			case 'select':
				inner = document.createElement('select');
				break;
			case 'checkbox':
				switch (column.subtype) {
					case 'boolean' :
						inner = createListCheckbox(full, column, Number(data) === 1);
						break;
					default :
						inner = document.createTextNode((data === null || data === undefined || data === '') ? '-' : data);
				}
				break;
			default :
				inner = document.createTextNode('-');
		}
	}

	// return
	if(isArray(full[column.field])) {
		const html = full[column.field].reduce((acc, curr) => {
			let currInner = inner;
			if(column.type === 'img') {
				// 파일 배열이면 원소마다 이미지를 만든다
				if(curr === null || typeof curr !== 'object' || !Object.hasOwn(curr, 'file_link')) return acc;
				currInner = createListImage(curr.file_link);
				wrap.setAttribute('data-bs-content', currInner.outerHTML);
			}
			return acc += renderColumnHTML(curr, full, column, wrap, currInner);
		}, '');
		return `<div>${html}</div>`;
	}else{
		return renderColumnHTML(data, full, column, wrap, inner);
	}
}

/**
 * 선택형 컬럼(option_attributes → options)이면 값 대신 라벨. 다중 값은 seperator(기본 ,)로 나눠 바꾼다
 */
function getListOptionLabel(column, data) {
	if(data === null || data === undefined) return '';
	const options = column.options;
	if(!options || typeof options !== 'object' || isArray(options) || !Object.keys(options).length) return data;
	const seperator = column.option_attributes?.seperator ?? ',';
	return String(data).split(seperator).map((value) => options[value.trim()] ?? value).join(`${seperator} `);
}

/**
 * 목록 셀 글자. 서버 값의 줄바꿈(\n)은 <br> 로 그리고, 나머지는 텍스트 노드로만 넣는다
 */
function createListText(text) {
	const lines = String(text ?? '').split(/\r?\n/);
	if(lines.length === 1) return document.createTextNode(lines[0]);
	const fragment = document.createDocumentFragment();
	lines.forEach((line, index) => {
		if(index) fragment.appendChild(document.createElement('br'));
		fragment.appendChild(document.createTextNode(line));
	});
	return fragment;
}

function createListImage(src) {
	const img = document.createElement('img');
	img.className = 'img-thumbnail d-inline rounded-2 overflow-hidden';
	if(isSafeListUrl(src)) img.setAttribute('src', src);
	return img;
}

/**
 * 목록 셀 체크박스. 변경은 data-* 와 위임 이벤트(BuilderList.bindCellEvents)로 처리한다 (inline onchange 금지)
 *   data-identifiers : 식별자 JSON, data-field : 필드명, data-onchange : 호출할 함수명(기본 afterCheckboxColumnChange)
 */
function createListCheckbox(full, column, checked, disabled = false, funcName = 'afterCheckboxColumnChange') {
	const context = getListColumnContext(column);
	const input = document.createElement('input');
	input.type = 'checkbox';
	input.value = '1';
	input.className = 'form-check-input list-cell-checkbox';
	if(checked) input.setAttribute('checked', 'checked');
	if(disabled) input.setAttribute('disabled', 'disabled');
	input.setAttribute('data-identifiers', getIdentifiersData(full, context.IDENTIFIER, true));
	input.setAttribute('data-field', column.field);
	input.setAttribute('data-onchange', funcName);
	return input;
}

/**
 * inner 는 DOM 노드(빌더가 만드는 셀) 또는 HTML 문자열(화면별 커스텀 렌더러 호환용).
 * 서버 값을 문자열로 넘기지 말고 노드로 만들어 넘길 것.
 */
function renderColumnHTML(data, full, column, wrap, inner) {
	const context = getListColumnContext(column);
	// attrs
	let value;
	if(data === null || data === undefined) {
		value = '';
	}else{
		value = typeof data === 'object'?JSON.stringify(data):data;
	}

	const attrs = {
		...Object.fromEntries(
			Object.entries({
				identifiers : getIdentifiersData(full, context.IDENTIFIER, true),
				value : value,
			}).map(([key, value]) => [`data-${key}`, value])
		)
	};

	if(Object.keys(column.onclick).length) {
		wrap.classList.add('cursor-pointer');
		const action = getColumnClickAction(data, full, column);
		if(action) attrs['data-cell-click'] = JSON.stringify(action);

		if(!Object.hasOwn(column.onclick, 'noValue')) column.onclick.noValue = false;
		if(!column.onclick.noValue && value === '') inner = '';

        switch (column.onclick.kind) {
            case 'bs' :
                if(column.onclick.noValue || value !== '') {
                    if(!Object.hasOwn(column.onclick, 'attrs')) column.onclick.attrs = {};
                    if(Object.keys(column.onclick.attrs).length) {
                        Object.entries(column.onclick.attrs).map(([key, value]) => attrs[`data-bs-${key}`] = value )
                    }
                }
                break;
            case 'redirect' :
                break;
            case 'view' :
                if(column.type !== 'button') {
                    wrap.classList.add('text-primary', 'text-decoration-underline')
                }
                break;
        }
	}

	Object.entries(attrs).map(([key, value]) => wrap.setAttribute(key, value));

	// return
	if(inner instanceof Node) {
		wrap.replaceChildren(inner.cloneNode(true));
	}else{
		wrap.innerHTML = inner ?? '';
	}
	return wrap.outerHTML;
}

function renderSelectColumn(data, type, full, meta, column) {
	const context = getListColumnContext(column);
	const wrap = document.createElement('div');
	wrap.classList.add('bootstrap-select', 'w-px-100')
	const select = document.createElement('select');
	select.classList.add('datatable-selectpicker','w-px-100')

	if(Object.hasOwn(column, 'options')) {
		for(const value of Object.keys(column.options)){
			const option = document.createElement('option');
			option.value = value;
			option.innerText = column.options[value];
			if(data !== null && data !== undefined && String(data) === value) option.setAttribute('selected', 'selected')
			select.appendChild(option);
		}
	}

	let funcName = 'afterSelectColumnChange';
	if(Object.hasOwn(column, 'onChange') || Object.hasOwn(column, 'onchange')) {
		const key = Object.hasOwn(column, 'onChange')?'onChange':'onchange';
		funcName = column[key];
	}
	// 변경은 위임 이벤트(BuilderList.bindCellEvents)로 처리 (inline onchange 금지)
	select.setAttribute('data-identifiers', getIdentifiersData(full, context.IDENTIFIER, true));
	select.setAttribute('data-field', column.field);
	select.setAttribute('data-onchange', funcName);

	wrap.appendChild(select)
	return wrap.outerHTML;
}

function renderButtonColumn(data, type, full, meta, column) {
	const wrap = document.createElement('button');
	wrap.classList.add('btn', 'btn-info', 'waves-effect', 'waves-light', 'pe-3', 'ps-3');

	// class
	if(column.classes.length)
		for(const className of column.classes) wrap.classList.add(className);

	if(Object.hasOwn(column.onclick, 'kind')
		&& column.onclick.kind === 'download'
		&& !column.text
	) {
		column.text = 'Download';
	}

	const inner = document.createTextNode(column.text?getLocale(column.text, common.LOCALE):getLocale(column.field, common.LOCALE));

	// return
	if(isArray(full[column.field])) {
		const html = full[column.field].reduce((acc, curr) => {
			return acc += renderColumnHTML(curr, full, column, wrap, inner);
		}, '');
		return `<div>${html}</div>`;
	}else{
		return renderColumnHTML(data, full, column, wrap, inner);
	}
}

/**
 * javascript:·data:·vbscript: 같은 스킴은 막는다 (상대 경로·http(s)·mailto·tel 허용)
 */
function isSafeListUrl(url) {
	if(url === null || url === undefined) return false;
	// 제어 문자를 끼워 javascript: 검사를 피하지 못하게 지운다
	// eslint-disable-next-line no-control-regex
	const value = String(url).trim().replace(/[\u0000-\u001F\u007F]/g, '');
	return !/^(javascript|data|vbscript):/i.test(value);
}

/**
 * 셀 클릭 동작을 data-cell-click(JSON)로 표현한다. BuilderList.bindCellEvents 가 실행한다.
 *   {type:'url', url, target} | {type:'modal', ids, target} | {type:'popup', url, title} | {type:'func', func, params}
 */
function getColumnClickAction(data, full, column) {
	const context = getListColumnContext(column);
	const key = Object.hasOwn(column, 'onClick')?'onClick':'onclick';
	if(!Object.hasOwn(column, key)) return null;
	const onclick = column[key];
	if(!onclick.kind) throw new Error(`getColumnClickAction : onclick kind is not defined. (${column.field})`);

	const ids = () => getIdentifiersData(full, onclick.params??context.IDENTIFIER);
	switch (onclick.kind) {
		case 'view' : {
			let uri;
			if(onclick.attrs && Object.hasOwn(onclick.attrs, 'href')) uri = onclick.attrs.href;
			else if(context.PAGE_VIEW_URI) uri = context.PAGE_VIEW_URI;

			const target = onclick.attrs?.target ?? '_self';
			if(uri && ['_self', '_blank'].includes(target)) {
				return {type: 'url', url: getUrlWithIdentifiers(uri, ids()), target: target};
			}
			return {type: 'modal', ids: ids(), target: ['_self', '_blank'].includes(target) ? '' : target};
		}
		case 'redirect' :
			return {type: 'url', url: data, target: onclick.attrs?.target === '_blank' ? '_blank' : '_self'};
		case 'download' :
			if(data === null || data === undefined || !data.file_id) return null;
			return {type: 'url', url: `${context.CURRENT_URI}/downloader/${encodeURIComponent(data.file_id)}`, target: '_self'};
		case 'popup' : {
			// 셀 값(링크) 또는 attrs.href + 행 식별자를 화면 전체 모달의 iframe 으로 연다
			const url = onclick.attrs?.href ? getUrlWithIdentifiers(onclick.attrs.href, ids()) : data;
			if(url === null || url === undefined || String(url).trim() === '') return null;
			const title = onclick.attrs?.title ?? column.label ?? column.field;
			return {type: 'popup', url: String(url).trim(), title: getLocale(title, common.LOCALE)};
		}
		case 'bs' :
			return null;
		default : {
			if(typeof window[onclick.kind] !== 'function') return null;
			let params = null;
			if(onclick.params !== undefined && onclick.params !== null && onclick.params !== '') {
				if(typeof onclick.params !== 'object' || Object.keys(onclick.params).length) params = onclick.params;
			}
			return {type: 'func', func: onclick.kind, params: params};
		}
	}
}

// 이전 이름 호환: 지금은 inline onclick 문자열을 만들지 않는다
function getColumnOnclick(data, full, column) {
	return '';
}

function getListButtons(list) {
	const { LIST_BUTTONS, LIST_ACTIONS, LIST_CHEKBOX } = list.config;
	const data = getListExports(list);

	for(const btnName of Object.keys(LIST_BUTTONS)) {
		if(['excel', 'add'].includes(btnName)) continue;

		const btnObj = LIST_BUTTONS[btnName];
		// 끈 버튼(false)·잘못 적은 값은 건너뜀 (그대로 그리면 빈 버튼이 생겼음)
		if(btnObj === null || typeof btnObj !== 'object') continue;
		data.push(
			{
				text: '<span class="d-none d-sm-inline-block">' + getLocale(btnObj.text, common.LOCALE) + '</span>',
				className: (Array.isArray(btnObj.classes) ? btnObj.classes.join(' ') : btnObj.classes) || 'btn btn-primary waves-effect waves-light me-4',
				action: function () {
					if(btnObj.action !== undefined && btnObj.action.length) {
						window[btnObj.action](this, btnObj.params??null, list);
					}else{
						console.warn(`${btnName} Action is not Defined`);
					}
				}
			}
		);
	}

	// 체크박스로 고른 행 삭제 (체크박스가 켜져 있고 행 삭제 권한이 있을 때)
	if(LIST_CHEKBOX && Array.isArray(LIST_ACTIONS) && LIST_ACTIONS.includes('delete')) {
		data.push(
			{
				text: '<i class="ri-delete-bin-7-line ri-16px me-0 me-sm-2 align-baseline"></i><span class="d-none d-sm-inline-block">' + getLocale('Delete Selected', common.LOCALE) + '</span>',
				className: 'btn btn-outline-danger waves-effect me-4',
				action: function () {
					deleteSelectedRecords(list);
				}
			}
		);
	}

	if(Object.hasOwn(LIST_BUTTONS, 'excel') && LIST_BUTTONS['excel']) {
		data.push(
			{
				text: '<i class="ri-add-line ri-16px me-0 me-sm-2 align-baseline"></i><span class="d-none d-sm-inline-block">' + getLocale('Upload Excel', common.LOCALE) + '</span>',
				className: 'btn btn-primary waves-effect waves-light me-4',
				action: function () {
					if (list.context.PAGE_EXCEL_URI.length) {
						location.href = list.context.PAGE_EXCEL_URI;
					}else{
						console.warn('PAGE_EXCEL_URI is not defined')
					}
				}
			}
		);
	}

	if(Object.hasOwn(LIST_BUTTONS, 'add') && LIST_BUTTONS['add']) {
		data.push(
			{
				text: '<i class="ri-add-line ri-16px me-0 me-sm-2 align-baseline"></i><span class="d-none d-sm-inline-block">'+getLocale('Add New Record', common.LOCALE)+'</span>',
				className: 'btn btn-primary waves-effect waves-light',
				action: function () {
					list.openAdd();
				}
			}
		);
	}

	return data;
}

/**
 * 체크한 행을 하나씩 DELETE (행마다 서버의 권한·데이터 범위·삭제 hook 을 그대로 거친다)
 */
function deleteSelectedRecords(list) {
	const targets = [];
	$(list.element).find('.datatables-records tbody input.dt-checkboxes:checked').each(function() {
		const full = list.table.row($(this).closest('tr')).data();
		if(full) targets.push(getIdentifiersData(full, list.context.IDENTIFIER));
	});

	if(!targets.length) {
		showAlert({type: 'warning', text: getLocale('No rows selected', common.LOCALE)});
		return;
	}

	Swal.fire({
		title: getLocale('Do you really want to delete?', common.LOCALE),
		text: `${targets.length} / ` + getLocale('You can\'t undo this action', common.LOCALE),
		icon: 'warning',
		showCancelButton: true,
		confirmButtonText: getLocale('Delete', common.LOCALE),
		cancelButtonText: getLocale('Cancel', common.LOCALE),
		customClass: {
			confirmButton: 'btn btn-primary me-3 waves-effect waves-light',
			cancelButton: 'btn btn-outline-secondary waves-effect'
		},
		buttonsStyling: false
	}).then(function (result) {
		if(!result.isConfirmed) return;

		let done = 0;
		let failed = 0;
		// 순서 값을 다시 매기는 표가 있어 한 건씩 차례로 지운다
		const removeNext = function(index) {
			if(index >= targets.length) {
				showDeleteResult();
				return;
			}
			const idData = targets[index];
			executeAjax({
				url: getUrlWithIdentifiers(list.context.API_URI, Object.keys(idData).length === 1 ? Object.values(idData)[0] : idData, list.context.API_PARAMS),
				method: 'delete',
				success: function() { done++; },
				error: function() { failed++; },
				complete: function() { removeNext(index + 1); },
			});
		};

		const showDeleteResult = function() {
			showAlert({
				type: failed ? 'warning' : 'success',
				text: getLocale('Deleted', common.LOCALE) + ` ${done}` + (failed ? ` / ` + getLocale('Failed', common.LOCALE) + ` ${failed}` : ''),
				callback: () => list.reload(),
			});
		};

		removeNext(0);
	});
}

function getListExports(list) {
	const { LIST_EXPORTS, LIST_COLUMNS } = list.config;
	const btns = [];
	// control·checkbox·actions 열을 뺀 LIST_COLUMNS 열 인덱스
	const exportColumns = LIST_COLUMNS
		.map((column, index) => column.type === 'actions' ? null : list.columnOffset + index)
		.filter((index) => index !== null);
	for(const kind in LIST_EXPORTS) {
		if(LIST_EXPORTS[kind] === false) continue;

		switch (kind) {
			case 'print' :
				btns.push({
					extend: 'print',
					text: `<i class="ri-printer-line me-1" ></i>${getLocale('Print', common.LOCALE)}`,
					className: 'dropdown-item',
					exportOptions: {
						columns: exportColumns,
						// prevent avatar to be display
						format: {
							body: function (inner, coldex, rowdex) {
								if (inner.length <= 0) return inner;
								var el = $.parseHTML(inner);
								var result = '';
								$.each(el, function (index, item) {
									if (item.classList !== undefined && item.classList.contains('user-name')) {
										result = result + item.lastChild.firstChild.textContent;
									} else if (item.innerText === undefined) {
										result = result + item.textContent;
									} else result = result + item.innerText;
								});
								return result;
							}
						}
					},
					customize: function (win) {
						//customize print view for dark
						$(win.document.body)
							.css('color', config.colors.headingColor)
							.css('border-color', config.colors.borderColor)
							.css('background-color', config.colors.bodyBg);
						$(win.document.body)
							.find('table')
							.addClass('compact')
							.css('color', 'inherit')
							.css('border-color', 'inherit')
							.css('background-color', 'inherit');
					}
				});
				break;
			case 'csv' :
			case 'excel' :
				btns.push({
					extend: kind,
					text: kind === 'csv'
						? `<i class="ri-file-text-line me-1" ></i>${getLocale('Csv', common.LOCALE)}`
						: `<i class="ri-file-excel-line me-1"></i>${getLocale('Excel', common.LOCALE)}`,
					className: 'dropdown-item',
					action: function (e, dt, node, config) {
                        prepareExports(kind, list.getFilters(), list.context);
					},
				})
				break;
			case 'pdf' :
				btns.push({
					extend: 'pdf',
					text: `<i class="ri-file-pdf-line me-1"></i>${getLocale('Pdf', common.LOCALE)}`,
					className: 'dropdown-item',
					exportOptions: {
						columns: exportColumns,
						// prevent avatar to be display
						format: {
							body: function (inner, coldex, rowdex) {
								if (inner.length <= 0) return inner;
								var el = $.parseHTML(inner);
								var result = '';
								$.each(el, function (index, item) {
									if (item.classList !== undefined && item.classList.contains('user-name')) {
										result = result + item.lastChild.firstChild.textContent;
									} else if (item.innerText === undefined) {
										result = result + item.textContent;
									} else result = result + item.innerText;
								});
								return result;
							}
						}
					}
				});
				break;
			case 'copy' :
				btns.push({
					extend: 'copy',
					text: `<i class="ri-file-copy-line me-1"></i>${getLocale('Copy', common.LOCALE)}`,
					className: 'dropdown-item',
					exportOptions: {
						columns: exportColumns,
						// prevent avatar to be display
						format: {
							body: function (inner, coldex, rowdex) {
								if (inner.length <= 0) return inner;
								var el = $.parseHTML(inner);
								var result = '';
								$.each(el, function (index, item) {
									if (item.classList !== undefined && item.classList.contains('user-name')) {
										result = result + item.lastChild.firstChild.textContent;
									} else if (item.innerText === undefined) {
										result = result + item.textContent;
									} else result = result + item.innerText;
								});
								return result;
							}
						}
					}
				});
				break;
		}
	}

	if(btns.length > 0) {
		return [
			{
				extend: 'collection',
				className: 'btn btn-outline-secondary dropdown-toggle me-4 waves-effect waves-light',
				text: `<i class="ri-external-link-line me-sm-1"></i> <span class="d-none d-sm-inline-block">${getLocale('Export', common.LOCALE)}</span>`,
				buttons: btns,
			}
		];
	}else{
		return [];
	}
}

function getListActions(btns, full, identifiers = []) {
	let btnIcons = {
		pick : '<i class="ri-check-line ri-20px"></i>',
		edit : '<i class="ri-edit-box-line"></i>',
		view : '<i class="ri-eye-line ri-20px"></i>',
		delete : '<i class="ri-delete-bin-7-line ri-20px"></i>',
		duplicate : '<i class="ri-file-copy-2-fill ri-20px"></i>',
	};

	let btnHtml = '<div class="d-flex align-items-center gap-50">';
	for(const btn of btns) {
		if(btnIcons[btn] === undefined) {
			console.warn(`${btn} Icon is not defined`);
			continue;
		}
		const title = pascalize(btn);

		const a = document.createElement('a');
		a.href = '#';
		a.classList.add('btn', 'btn-sm', 'btn-icon', 'btn-text-secondary', 'rounded-pill', 'waves-effect', `${btn}-record`);
		a.setAttribute('data-bs-toggle', 'tooltip');
		a.setAttribute('title', `${title} Record`);
		a.innerHTML = btnIcons[btn];

		if(identifiers.length) {
			const idData = getIdentifiersData(full, identifiers);
			if(Object.keys(idData).length === 1) {
				a.setAttribute('data-id', Object.values(idData)[0]);
			}else{
				for(const field of Object.keys(idData)) a.setAttribute('data-'+field, idData[field]);
			}
		}

		btnHtml += a.outerHTML;
	}
	btnHtml += '</div>';

	return btnHtml;
}

/** list 를 넘기지 않으면(3인자로 부르는 화면별 js) 화면의 API 로 보내고 화면의 목록을 다시 불러온다 */
function afterSelectColumnChange(idData, field, value, list = null) {
    executeAjax({
		url: getUrlWithIdentifiers((list?.context ?? common).API_URI, idData),
		method: 'patch',
		data: { [field]: value },
		success: function (response) {
			showAlert({
				type: 'success',
				title: 'Complete',
				text: 'Your Data Is Updated',
				callback: () => list ? list.reload() : $('.datatables-records').DataTable().ajax.reload(null, false),
			});
		},
		error: function (jqXHR, textStatus, errorThrown) {
			showAlert({
				type: 'warning',
				text: getAjaxErrorMessage(jqXHR),
			});
		}
	});
}

/**
 * 팝업으로 열 수 있는 주소인지: http(s) 또는 같은 사이트 경로만 (iframe 에 mailto·tel 등은 의미가 없다)
 */
function getPopupUrl(url) {
	if(!isSafeListUrl(url)) return null;
	let parsed;
	try { parsed = new URL(url, location.href); } catch (error) { return null; }
	return ['http:', 'https:'].includes(parsed.protocol) ? parsed : null;
}

/**
 * 목록 셀 onclick.kind 'popup': 화면 전체 모달 안 iframe 으로 주소를 연다
 * iframe 을 막는 외부 사이트가 많아 머리글에 새 창으로 열기 링크를 둔다. 닫으면 iframe 을 비운다(영상·소리 정지)
 */
function openPopupModal(url, title = '') {
	const parsed = getPopupUrl(url);
	if(!parsed) {
		console.warn('openPopupModal : unsupported url', url);
		return;
	}

	let modalEl = document.getElementById('listPopupModal');
	if(!modalEl) {
		modalEl = document.createElement('div');
		modalEl.className = 'modal fade';
		modalEl.id = 'listPopupModal';
		modalEl.tabIndex = -1;
		modalEl.setAttribute('aria-hidden', 'true');
		modalEl.innerHTML = `
			<div class="modal-dialog modal-fullscreen">
				<div class="modal-content">
					<div class="modal-header">
						<h5 class="modal-title text-truncate"></h5>
						<a class="btn btn-sm btn-outline-secondary ms-auto me-2 popup-new-window" target="_blank" rel="noopener noreferrer"></a>
						<button type="button" class="btn-close ms-0" data-bs-dismiss="modal"></button>
					</div>
					<div class="modal-body p-0">
						<iframe class="w-100 h-100 border-0"></iframe>
					</div>
				</div>
			</div>`;
		modalEl.querySelector('.popup-new-window').textContent = getLocale('Open In New Window', common.LOCALE);
		modalEl.querySelector('.btn-close').setAttribute('aria-label', getLocale('Close', common.LOCALE));
		modalEl.addEventListener('hidden.bs.modal', () => {
			modalEl.querySelector('iframe').src = 'about:blank';
		});
		document.body.append(modalEl);
	}

	const iframe = modalEl.querySelector('iframe');
	// 외부 주소에는 관리자 화면 주소(referrer)를 보내지 않는다
	if(parsed.origin === location.origin) iframe.removeAttribute('referrerpolicy');
	else iframe.setAttribute('referrerpolicy', 'no-referrer');
	iframe.title = title;
	iframe.src = parsed.href;

	modalEl.querySelector('.modal-title').textContent = title;
	modalEl.querySelector('.popup-new-window').href = parsed.href;

	bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function afterCheckboxColumnChange(idData, field, value, list = null) {
    executeAjax({
		url: getUrlWithIdentifiers((list?.context ?? common).API_URI, idData),
		method: 'patch',
		data: { [field]: value },
		success: function (response) {
			showAlert({
				type: 'success',
				title: 'Complete',
				text: 'Your Data Is Updated',
				callback: () => list ? list.reload() : $('.datatables-records').DataTable().ajax.reload(null, false),
			});
		},
		error: function (jqXHR, textStatus, errorThrown) {
			showAlert({
				type: 'warning',
				text: getAjaxErrorMessage(jqXHR),
			});
		}
	});
}

function reloadDatatable(datatable) {
    datatable.ajax.reload();
}

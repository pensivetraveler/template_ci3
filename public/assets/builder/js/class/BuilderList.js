/**
 * 목록(block.list) 인스턴스: DataTable·첫 조회 여부·행 버튼·셀 이벤트, 연결된 검색 폼·옆 폼·모달 상세.
 * 셀·버튼을 그리는 함수는 상태가 없으므로 app-page-list.js 에 둔다. 목록이 필요한 함수는 인스턴스를 인자로 받는다.
 *
 * 설정(common.WIDGETS[id]): LIST_COLUMNS·LIST_BUTTONS·LIST_EXPORTS·LIST_ACTIONS·LIST_CHEKBOX·LIST_PAGING 과
 *   filter·form·view = 연결된 widget id (없을 수 있음)
 */
class BuilderList {
	constructor(element, id, config) {
		this.element = element;
		this.id = id;
		this.config = config;
		this.isFirstDraw = true;
		/** DataTables API (init 뒤) */
		this.table = null;
		/** 옆 폼(BuilderForm). 없으면 null */
		this.form = null;
	}

	/** 표 앞쪽의 화면 전용 열 수: 반응형 열 + 체크박스 열 */
	get columnOffset() {
		return 1 + this.config.LIST_CHEKBOX;
	}

	/** 검색 폼 요소. 없으면 null */
	get filterElement() {
		return BuilderWidgets.element(this.config.filter);
	}

	init() {
		this.createTable();
		this.bindCellEvents();
		this.bindRowEvents();
		this.prepareForm();
	}

	/** 보던 쪽 그대로 다시 불러온다. 첫 쪽부터는 reload(true) */
	reload(resetPaging = false) {
		this.table.ajax.reload(null, resetPaging);
	}

	getFilters(isFirstDraw = null) {
		return getFilterData(this.filterElement, isFirstDraw);
	}

	createTable() {
		const list = this;
		const $table = $(this.element).find('.datatables-records');
		const columns = this.config.LIST_COLUMNS;

		if(!$table.length) throw new Error(`${this.id} : table is not defined!`);
		if(!columns || !columns.length) throw new Error(`${this.id} : check LIST_COLUMNS.`);
		if($table.find('thead th').length !== this.columnOffset + columns.length)
			throw new Error(`${this.id} : th and LIST_COLUMNS length are not matched.`);

		// 화면별 *_preset.js 가 끼워 넣는 DataTable 훅
		const callHook = (name, ...args) => {
			const hook = appPlugins.list.datatable[name];
			if(typeof hook === 'function') hook(...args);
		};

		this.table = $table
			.on('preXhr.dt', function () {
				$('#loading').show();
			})
			.on('xhr.dt', function () {
				list.isFirstDraw = false;
				$('#loading').hide();
			})
			.DataTable({
				scrollX: true,
				scrollCollapse: true,
				processing: true,
				serverSide: true,
				paging: this.config.LIST_PAGING,
				ajax: getAjaxOptions({
					url: common.API_URI,
					data: (data) => this.getRequestData(data),
					complete: function(jqXHR) {
						// 세션 만료·HTML 오류 화면처럼 JSON 이 아닌 응답도 안내한다 (v3.0 감사 영역 5)
						const code = jqXHR.responseJSON?.code;
						if(Math.floor(code/10) !== 200) {
							showAlert({
								type: 'warning',
								text: getAjaxErrorMessage(jqXHR),
							})
						}
					},
				}),
				columns: [
					{ data: null },
					...(this.config.LIST_CHEKBOX ? [{ data: null }] : []),
					...columns.map((column) => ({
						data: column.field,
						title: getLocale(column.label, common.LOCALE),
					})),
				],
				columnDefs: this.getColumnDefs(),
				// 처음에는 정렬을 보내지 않음 (모델 기본 정렬) — 사용자가 머리글을 누르면 서버 정렬
				order: [],
				dom:
					'<"card-header d-flex rounded-0 flex-wrap pb-md-0 pt-0 justify-content-end"' +
					'<"d-flex justify-content-start justify-content-md-end align-items-baseline"<"dt-action-buttons d-flex align-items-start align-items-md-center justify-content-sm-center gap-4"lB>>' +
					'>t' +
					'<"row mx-1"' +
					'<"col-sm-12 col-md-6"i>' +
					'<"col-sm-12 col-md-6"p>' +
					'>',
				language: {
					sLengthMenu: '_MENU_',
					search: '',
					searchPlaceholder: getLocale('Search', common.LOCALE),
					info: '검색결과 총 _TOTAL_ 개 데이터 중 _START_ ~ _END_ 표시'
				},
				buttons: getListButtons(this),
				responsive: {
					details: {
						display: $.fn.dataTable.Responsive.display.modal({
							header: function () {
								return 'Details of ' + common.TITLE;
							}
						}),
						type: 'column',
						renderer: renderResponsiveDetails,
					}
				},
				preDrawCallback: function(settings) {
					// 첫 생성 때와 ajax 실행 뒤 각 1회. 검색 폼은 표의 첫 조회보다 먼저 준비한다
					callHook('preDrawCallback', settings);
					activateFilterForm(list.filterElement, reloadDatatable, this.api());
				},
				initComplete: function (settings, json) {
					callHook('initComplete', settings, json);
				},
				drawCallback: function(settings) {
					callHook('drawCallback', settings);

					$(this).find('.datatable-selectpicker').selectpicker({
						width: 'fit',
						container: 'body',
						style: 'btn-outline-primary p-2',
					});
				},
				rowCallback: function (row, data, displayNum, displayIndex, dataIndex) {
					callHook('rowCallback', row, data, displayNum, displayIndex, dataIndex);
				}
			});
	}

	/** DataTable 요청 → 빌더 API 목록 요청 */
	getRequestData(data) {
		const req = {
			_mode : 'list',
			...common.API_PARAMS,
			format: 'datatable',
			draw: data.draw,
			pageNo: Math.floor(data.start / data.length) ,
			limit: data.length,
			searchWord: data.search.value || '',
			searchCategory: data.search.category || '',
			filters : {},
		};

		// 서버 정렬: 사용자가 고른 컬럼만 보낸다 (서버가 목록 설정·실제 컬럼인지 다시 확인)
		const order = (data.order || [])[0];
		if(order) {
			const column = this.config.LIST_COLUMNS[order.column - this.columnOffset];
			if(column && column.field) {
				req.orderField = column.field;
				req.orderDir = order.dir;
			}
		}

		if(this.filterElement) req.filters = this.getFilters(this.isFirstDraw);

		return req;
	}

	getColumnDefs() {
		const offset = this.columnOffset;
		const columns = this.config.LIST_COLUMNS;
		return [
			{
				// For Responsive
				className: 'control',
				searchable: false,
				orderable: false,
				responsivePriority: 2,
				targets: 0,
				render: () => '',
			},
			...(this.config.LIST_CHEKBOX
				? [{
					targets: 1,
					orderable: false,
					render: () => '<input type="checkbox" class="dt-checkboxes form-check-input">',
					checkboxes: {
						selectAllRender: '<input type="checkbox" class="form-check-input">'
					}
				}]
				: []),
			...columns.map((column, index) => {
				switch (column.type) {
					case 'row_num' :
						return {
							targets: offset,
							searchable: false,
							orderable: false,
							// 전체 행 개수에서 내려가는 번호
							render: (data, type, full, meta) => meta.settings._iRecordsDisplay - (meta.row + meta.settings._iDisplayStart),
						};
					case 'actions' :
						return {
							targets: offset + columns.length - 1,
							searchable: false,
							orderable: false,
							render: (data, type, full) => getListActions(this.config.LIST_ACTIONS, full, common.IDENTIFIER),
						};
					case 'select' :
						return {
							targets: offset + index,
							searchable: false,
							orderable: false,
							render: (data, type, full, meta) => renderSelectColumn(data, type, full, meta, column),
						};
					default :
						return {
							searchable: true,
							// 기본은 정렬 허용, 컬럼 설정 orderable: false 로 끔
							orderable: column.orderable !== false,
							targets: offset + index,
							render: (data, type, full, meta) => this.renderCell(data, type, full, meta, column),
						};
				}
			}),
		];
	}

	/** 컬럼 설정의 render.callback > 화면별 js 의 renderColumn{Field} > 기본. 훅의 마지막 인자는 이 인스턴스 */
	renderCell(data, type, full, meta, column) {
		const callback = column.render?.callback;
		if(callback) {
			if(typeof window[callback] === 'function') return window[callback](data, type, full, meta, column, column.render.params ?? null, this);
			console.warn(`DataTable : '${callback}' render function is not defined.`);
		}
		const hook = window[`renderColumn${pascalize(column.field)}`];
		if(typeof hook === 'function') return hook(data, type, full, meta, column, this);
		return renderColumn(data, type, full, meta, column);
	}

	/**
	 * 셀 클릭·체크박스·select 변경 (data-* + 위임 이벤트).
	 * 반응형 상세 모달은 목록 요소 밖(body)에 그려지므로 document 에 건다 — 행 버튼도 같다
	 */
	bindCellEvents() {
		const list = this;

		$(document).on('click', '[data-cell-click]', function() {
			let action;
			try { action = JSON.parse(this.getAttribute('data-cell-click')); } catch (error) { return; }
			if(!action) return;

			switch (action.type) {
				case 'url' :
					if(!isSafeListUrl(action.url)) return;
					if(action.target === '_blank') window.open(action.url, '_blank', 'noopener');
					else location.href = action.url;
					break;
				case 'modal' :
					list.openView(action.ids, action.target);
					break;
				case 'popup' :
					openPopupModal(action.url, action.title);
					break;
				case 'func' :
					if(typeof window[action.func] === 'function') window[action.func](this, action.params, list);
					break;
			}
		});

		$(document).on('change', 'input.list-cell-checkbox[data-onchange], select.datatable-selectpicker[data-onchange]', function() {
			if(this.disabled) return;
			const func = this.getAttribute('data-onchange');
			if(typeof window[func] !== 'function') return;
			let ids = {};
			try { ids = JSON.parse(this.getAttribute('data-identifiers') || '{}'); } catch (error) { return; }
			const value = this.type === 'checkbox' ? (this.checked ? 1 : 0) : this.value;
			window[func](ids, this.getAttribute('data-field'), value, list);
		});
	}

	bindRowEvents() {
		const list = this;
		const getRowKey = (button) => {
			if(!common.IDENTIFIER.length) throw new Error(`Identifier is not defined`);
			return getRedirectActionData(button, common.IDENTIFIER);
		};

		// 모달 안의 버튼을 누르면 모달을 먼저 닫는다 (사이드 폼을 가리거나 지운 행이 남지 않도록). 모달 상세(.view-modal)도 같다
		$(document).on('click', '.dtr-bs-modal .view-record, .dtr-bs-modal .edit-record, .dtr-bs-modal .delete-record, .dtr-bs-modal .duplicate-record, .view-modal .edit-record, .view-modal .delete-record', function() {
			const modalEl = this.closest('.modal');
			if(modalEl && window.bootstrap && bootstrap.Modal.getInstance(modalEl)) bootstrap.Modal.getInstance(modalEl).hide();
			else if(modalEl) $(modalEl).modal('hide');
		});

		$(document).on('click', '.view-record', function() {
			const key = getRowKey(this);
			if(common.PAGE_VIEW_URI) location.href = getRedirectActionUrl(this, common.PAGE_VIEW_URI, common.IDENTIFIER);
			else list.openView(key);
		});

		$(document).on('click', '.edit-record', function() {
			const key = getRowKey(this);
			if(list.form) {
				list.form.ready('update');
				list.form.fetch(key);
				return;
			}
			if(!common.PAGE_EDIT_URI.length) throw new Error(`PAGE_EDIT_URI is not defined`);
			location.href = getRedirectActionUrl(this, common.PAGE_EDIT_URI, common.IDENTIFIER);
		});

		$(document).on('click', '.delete-record', function () {
			deleteData(getRowKey(this), {
				callback: () => list.reload(),
			});
		});

		$(document).on('click', '.duplicate-record', function() {
			executeAjax({
				url: getUrlWithIdentifiers(common.API_URI + '/' + 'duplicate', getRowKey(this)),
				method: 'post',
				success: function(response) {
					showAlert({
						type: 'success',
						title: 'Complete',
						text: response.msg,
						callback: () => list.reload(),
					});
				},
			});
		});

		const $filter = $(this.filterElement);
		const filterField = (name) => $filter.find(`#${this.config.filter}-${name}`);
		filterField('search_word').on('keydown', function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				if(filterField('search_category').val()) $filter.find('.btn-search').click();
			}
		});
	}

	/** 옆 폼으로 등록·수정하는 목록 */
	prepareForm() {
		if(!this.config.form) return;
		const element = BuilderWidgets.element(this.config.form);
		if(element === null) throw new Error(`${this.config.form} is not exist`);

		const form = this.form = BuilderWidgets.mountElement(element);
		form.prepare();
		form.bindOffcanvas();
		form.validate({
			onValid: () => form.save({
				success: () => {
					showAlert({
						type: 'success',
						title: 'Complete',
						text: form.savedMessage,
						callback: () => this.reload(),
					});
					updateFormLifeCycle('transFrmValues', form.form);
				},
			}),
		});
	}

	/** 등록 버튼: 옆 폼 또는 등록 화면 */
	openAdd() {
		if(this.form) this.form.ready('create');
		else if(common.PAGE_ADD_URI && common.PAGE_ADD_URI.length) location.href = common.PAGE_ADD_URI;
		else console.warn('PAGE_ADD_URI is not defined');
	}

	/**
	 * 모달 상세 (list method properties.viewConfig → view_modal.php)
	 * @param dataId 행 식별자 값 또는 {필드: 값}
	 * @param modalId 다른 모달을 쓸 때 그 요소의 id (컬럼 onclick.attrs.target). 값 요소 id 는 {modalId}-{필드}
	 */
	openView(dataId, modalId = '') {
		const modalEl = modalId ? document.getElementById(modalId) : BuilderWidgets.element(this.config.view);
		if(!modalEl) {
			console.warn('BuilderList.openView : view modal is not defined (list properties.viewConfig)');
			return;
		}
		const view = modalId ? new BuilderView(modalEl, modalId, BuilderWidgets.config(this.config.view)) : BuilderWidgets.mountElement(modalEl);
		if(dataId === null || typeof dataId !== 'object') dataId = {[common.IDENTIFIER[0]]: dataId};

		const actions = Array.isArray(this.config.LIST_ACTIONS) ? this.config.LIST_ACTIONS : [];
		view.open(dataId, {
			canEdit: actions.includes('edit') && !!(this.form || common.PAGE_EDIT_URI),
			canDelete: actions.includes('delete'),
		});
	}
}

BuilderWidgets.register('block.list', (element, id, config) => new BuilderList(element, id, config));

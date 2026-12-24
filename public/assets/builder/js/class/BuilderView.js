/**
 * 상세(block.view) 인스턴스: 상세 화면(view.php)과 목록의 모달 상세(view_modal.php)가 함께 쓴다.
 * 값을 표시하는 함수는 상태가 없으므로 app-page-view.js 에 둔다.
 *
 * - 설정 VIEW_COLUMNS 의 필드마다 API 응답 값을 그 칸의 요소에 넣는다
 * - appPlugins.view[필드] 가 함수면 기본 표시 대신 그 함수를 부른다: (element, value, data, column, view)
 */
class BuilderView {
	constructor(element, id, config) {
		this.element = element;
		this.id = id;
		this.config = config;
		/** 이 상세의 API_URI·KEY·PAGE_*_URI 등 (BuilderWidgets.context) */
		this.context = BuilderWidgets.context(id);
		/** 지금 표시한 행 */
		this.record = null;
	}

	get columns() {
		return isArray(this.config.VIEW_COLUMNS) ? this.config.VIEW_COLUMNS : [];
	}

	/** 마운트만으로는 불러오지 않는다. 상세 화면은 app-page-view.js 가 openPage(), 모달은 목록이 open() 을 부른다 */
	init() {}

	openPage() {
		this.markRead();
		this.load(this.context.KEY);
		this.bindPage();
	}

	/** 열람 기록: 설정 READ_API_URI(properties.readApi)가 있으면 {식별자: 키} 를 PUT. 실패해도 화면은 그대로다 */
	markRead() {
		const key = this.context.KEY;
		if(!this.config.READ_API_URI || !key) return;
		executeAjax({
			url: this.config.READ_API_URI,
			method: 'put',
			data: isObject(key) ? key : { [this.context.IDENTIFIER[0]]: key },
			success: () => {},
			error: () => {},
		});
	}

	/** 데이터를 불러와 채운다. 채운 데이터를 돌려준다 (없으면 null) */
	load(dataId) {
		try {
			const data = getData(dataId, {
				_mode : 'view',
			}, this.context);
			if(!data) return null;

			this.record = data;
			this.render(data);
			this.notifyForm(data);
			document.body.setAttribute('data-onload', true);
			return data;
		} finally {
			// 나중에 끼운 상세(fragment·모달)의 막은 화면 준비 때(app-page-onload.js) 지워지지 않는다
			this.element.querySelector('.view-loader')?.classList.add('d-none');
		}
	}

	render(data) {
		const plugins = (typeof appPlugins !== 'undefined' && appPlugins.view) ? appPlugins.view : {};
		const handled = new Set();

		this.columns.forEach((column) => {
			if(!column.field) return;
			handled.add(column.field);
			const element = this.find(column.field);
			if(element === null) return;

			const value = data[column.field];
			if(typeof plugins[column.field] === 'function') plugins[column.field](element, value, data, column, this);
			// 게시글 본문처럼 저장 때 서버가 정화한 HTML (sanitize_rich_html)
			else if(this.config.VIEW_HTML?.includes(column.field)) element.innerHTML = value || '';
			else if(column.field === 'thumbnail') renderViewThumbnail(element, value);
			else renderViewValue(element, column, value, this.context);
		});

		// VIEW_COLUMNS 에 없지만 화면에 같은 id 요소가 있는 값(전용 뷰의 제목 등)도 채운다
		Object.keys(data).forEach((key) => {
			if(handled.has(key)) return;
			const element = this.find(key);
			if(element === null) return;
			if(typeof plugins[key] === 'function') plugins[key](element, data[key], data, {field: key}, this);
			else renderViewValue(element, {field: key}, data[key], this.context);
		});
	}

	/** 필드의 값 요소: id '{widget id}-{필드}' (get_form_item_id) */
	find(field) {
		return this.element.querySelector(`#${CSS.escape(`${this.id}-${field.replaceAll('.', '_')}`)}`);
	}

	/** 상세 안의 폼에 플러그인을 걸고 불러온 행을 알린다 (fetchViewData) */
	notifyForm(data) {
		const form = this.element.querySelector('.view-form');
		if(!form) return;

		// 모달은 열 때마다 다시 채우므로 플러그인 준비는 한 번만 (폼 자산이 없는 화면이면 건너뜀)
		if(typeof preparePlugins === 'function' && !form.dataset.pluginsReady) {
			preparePlugins(form);
			form.dataset.pluginsReady = '1';
		}

		form.dispatchEvent(
			new CustomEvent('fetchViewData', {
				bubbles : false,
				cancelable : true,
				composed : false,
				detail: { record: data },
			}),
		);

		if(typeof refreshPlugins === 'function') refreshPlugins(form);
	}

	/** 작성자만 수정·삭제할 수 있는 화면(method properties.checkOwner)인데 내 데이터가 아님 */
	isLocked(dataId) {
		return !!this.config.VIEW_CHECK_OWNER && !isMyData(dataId, false, this.context);
	}

	/** 상세 화면의 목록·수정·삭제 버튼 */
	bindPage() {
		// 수정 화면이 없으면(사이드 폼으로 수정하는 화면 등) 수정 버튼을 숨김
		const context = this.context;
		const $scope = $(BuilderWidgets.scope(this.id));
		if(!context.PAGE_EDIT_URI) $scope.find('.btn-view-edit').remove();
		if(this.isLocked(context.KEY)) $scope.find('.btn-view-edit, .btn-view-delete').remove();

		$scope.find('.btn-view-list').on('click', function() {
			location.href = context.PAGE_LIST_URI;
		});

		$scope.find('.btn-view-edit').on('click', function() {
			if(context.PAGE_EDIT_URI) location.href = getUrlWithIdentifiers(context.PAGE_EDIT_URI, context.KEY);
		});

		$scope.find('.btn-view-delete').on('click', function() {
			if(!context.KEY) throw new Error(`KEY is not defined`);
			deleteData(context.KEY, {
				callback: redirect,
				params: context.PAGE_LIST_URI,
			}, context);
		});
	}

	/**
	 * 모달 상세를 연다. 수정·삭제 버튼에 행 식별자를 넣어 목록의 .edit-record·.delete-record 처리를 그대로 쓴다
	 * @param {object} dataId {식별자 필드: 값}
	 */
	open(dataId, { canEdit = false, canDelete = false } = {}) {
		if(!this.load(dataId)) {
			showAlert({type: 'warning', text: getLocale('Data Not Exist', common.LOCALE)});
			return;
		}

		if((canEdit || canDelete) && this.isLocked(dataId)) canEdit = canDelete = false;

		this.element.querySelectorAll('.edit-record, .delete-record').forEach((button) => {
			// getRedirectActionData 가 jQuery data 로 읽는다
			Object.keys(dataId).forEach((key) => $(button).data(key, dataId[key]));
			const show = button.classList.contains('edit-record') ? canEdit : canDelete;
			button.classList.toggle('d-none', !show);
		});

		bootstrap.Modal.getOrCreateInstance(this.element).show();
	}
}

BuilderWidgets.register('block.view', (element, id, config) => new BuilderView(element, id, config));

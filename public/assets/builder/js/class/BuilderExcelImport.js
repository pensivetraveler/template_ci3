/**
 * 엑셀 가져오기(block.excel-import) 인스턴스: 파일을 읽어 표로 보여 주고, 고친 행을 50행씩 검증한 뒤 저장한다.
 * 요소는 자기 [data-widget] 안의 [data-excel="…"] 로만 찾는다 (뷰 layout/block_excel.php).
 * 파일의 내용은 사용자가 쓴 글자라 textContent·value 로만 넣는다. 저장할 수 있는 값인지는 API 가 다시 본다.
 *
 * 설정(common.WIDGETS[id]): EXCEL_HEADERS [{field, label, required}] — 표의 열 순서와 같다
 */
class BuilderExcelImport {
	constructor(element, id, config) {
		this.element = element;
		this.id = id;
		this.config = config;
		this.context = BuilderWidgets.context(id);
		this.headers = config.EXCEL_HEADERS ?? [];
		this.reader = null;
		this.request = null;
		this.isSubmitting = false;
		this.editingErrors = [];
		this.isDestroyed = false;
		// 문서에 거는 이벤트를 블록마다 따로 지울 수 있게 id 를 붙인다
		this.events = `.builderExcelImport.${id}`;
	}

	init() {
		$(this.element)
			.on(`change${this.events}`, '[data-excel="file"]', (e) => this.readFile(e.currentTarget))
			.on(`click${this.events}`, '[data-excel="reset-sample"]', () => this.resetSample())
			.on(`click${this.events}`, '[data-excel="find-error"]', () => this.scrollToError())
			.on(`click${this.events}`, '[data-excel="submit"]', () => this.submit())
			.on(`click${this.events}`, '[data-excel="reset"]', () => this.clear())
			.on(`click${this.events}`, 'button[value="remove"]', (e) => {
				e.currentTarget.closest('tr').remove();
				this.refresh();
			})
			.on(`click${this.events}`, 'td.tabledit-view-mode', (e) => {
				e.preventDefault();
				this.editCell(e.currentTarget);
			})
			.on(`change${this.events}`, 'input.tabledit-input', (e) => this.onCellChange(e.currentTarget));

		$(document)
			.on(`click${this.events}`, (e) => {
				const td = this.editingCell;
				if(td && !td.contains(e.target)) this.resetCell(td);
			})
			.on(`keyup${this.events}`, (e) => this.onKeyup(e));
	}

	/** 이벤트를 지우고 읽던 파일·보내던 요청을 멈춘다. 이미 보낸 저장 요청은 서버에서 끝날 수 있다 (BuilderWidgets.unmount) */
	destroy() {
		this.isDestroyed = true;
		$(this.element).off(this.events);
		$(document).off(this.events);
		this.reader?.abort();
		this.request?.abort();
	}

	part(name) {
		return this.element.querySelector(`[data-excel="${name}"]`);
	}

	get table() {
		return this.part('table');
	}

	get body() {
		return this.table.querySelector('tbody');
	}

	/* ------------------------------ 파일 → 표 ------------------------------ */

	readFile(input) {
		const file = input.files[0];
		if(!file) return;

		if(!/(\.xls|\.xlsx)$/i.test(file.name)) {
			showAlert({
				type: 'warning',
				text: '엑셀 파일(.xls, .xlsx)만 업로드 가능합니다.',
			});
			input.value = '';
			return;
		}
		// fragment 로 끼운 화면에는 외부 라이브러리가 없을 수 있다
		if(typeof XLSX === 'undefined') {
			console.error(`${this.id} : XLSX is not loaded`);
			showAlert({ type: 'error', text: 'Request Failed' });
			return;
		}

		this.reader?.abort();
		const reader = this.reader = new FileReader();
		reader.onload = () => {
			if(this.isDestroyed) return;
			const workbook = XLSX.read(new Uint8Array(reader.result), { type: 'array' });
			// 첫 번째 시트만 사용
			this.load(XLSX.utils.sheet_to_json(workbook.Sheets[workbook.SheetNames[0]], { header: 1 }));
		};
		reader.onerror = () => console.error('파일 읽기 오류:', reader.error);
		reader.readAsArrayBuffer(file);
	}

	/** lines: 시트의 행 배열. 1행의 헤더 이름으로 열을 찾는다 (열 순서는 샘플과 달라도 됨) */
	load(lines) {
		if(!lines.length) {
			showAlert({
				type: 'error',
				text: '업로드 파일을 확인해주세요.',
			});
			return;
		}

		const labels = this.headers.map((item) => item.label);
		const headerRow = Array.from(lines[0] ?? [], (item) => String(item ?? '').trim());
		const unknown = headerRow.filter((item) => item !== '' && !labels.includes(item));
		const missing = this.headers.filter((item) => item.required && !headerRow.includes(item.label)).map((item) => item.label);
		if(unknown.length || missing.length) {
			this.showMessages([
				...(unknown.length ? ['허용되지 않는 컬럼이 포함되어있습니다: ' + unknown.join(', ')] : []),
				...(missing.length ? ['필수 컬럼이 없습니다: ' + missing.join(', ')] : []),
			]);
			return;
		}

		const columns = labels.map((label) => headerRow.indexOf(label));
		const rows = [];
		lines.forEach((line, index) => {
			if(index === 0 || !line || line.length === 0) return;
			// 엑셀 행 번호(1행이 헤더)를 함께 두어 서버 오류를 그 행에 표시한다
			rows.push(this.createRow(index + 1, columns.map((column) => column === -1 ? '' : (line[column] ?? ''))));
		});
		this.body.replaceChildren(...rows);
		this.refresh();
	}

	createRow(number, values) {
		const tr = document.createElement('tr');
		tr.setAttribute('data-row', number);
		const first = document.createElement('td');
		first.textContent = number;
		tr.append(first, ...values.map((value, index) => this.createCell(value, this.headers[index].required)));

		const last = document.createElement('td');
		const button = document.createElement('button');
		button.className = 'btn btn-danger p-1';
		button.textContent = '삭제';
		button.value = 'remove';
		last.append(button);
		tr.append(last);
		return tr;
	}

	/** 글자(span)와 누르면 나오는 입력 칸. 한 줄 입력이라 줄바꿈은 뺀다 */
	createCell(value, required) {
		const text = String(value).replace(/[\r\n]+/g, '');
		const td = document.createElement('td');
		if(required && !text.length) td.classList.add('edit-required');
		td.classList.add('tabledit-view-mode');
		td.style.cursor = 'pointer';

		const span = document.createElement('span');
		span.className = 'tabledit-span';
		span.textContent = text;
		const input = document.createElement('input');
		input.type = 'text';
		input.className = 'tabledit-input form-control form-control-sm';
		input.value = text;
		input.style.display = 'none';
		input.disabled = true;
		td.append(span, input);
		return td;
	}

	/** 표를 비우고 처음 상태로. 파일 칸은 reset 버튼이 비운다 */
	clear() {
		const tr = document.createElement('tr');
		tr.className = 'no-result';
		const td = document.createElement('td');
		td.setAttribute('colspan', this.headers.length + 2);
		td.className = 'text-center';
		td.textContent = '파일을 업로드하세요';
		tr.append(td);
		this.body.replaceChildren(tr);
		this.refresh();
	}

	/** 남은 행·오류 수에 맞춰 건수와 버튼을 맞춘다 */
	refresh() {
		const rowCount = this.body.querySelectorAll('tr[data-row]').length;
		const errorCount = this.body.querySelectorAll('td.edit-required, tr.edit-required').length;
		this.part('row-count').textContent = String(rowCount);
		this.part('error-count').textContent = String(errorCount);
		this.part('find-error').toggleAttribute('disabled', errorCount === 0);
		this.part('submit').toggleAttribute('disabled', errorCount > 0 || rowCount === 0);
	}

	/* ------------------------------ 칸 수정 ------------------------------ */

	get editingCell() {
		return this.body.querySelector('td.tabledit-edit-mode');
	}

	editCell(td) {
		const current = this.editingCell;
		if(current) this.resetCell(current);

		// 되돌릴 때 함께 되돌릴 오류 표시. 바깥을 누르면 change 가 먼저 와서 고친 값 기준으로 바꿔 놓는다
		this.editingErrors = [td, td.closest('tr')].filter((node) => node.classList.contains('edit-required'));

		const input = td.querySelector('input');
		td.querySelector('span').style.display = 'none';
		input.disabled = false;
		input.style.display = '';
		td.classList.replace('tabledit-view-mode', 'tabledit-edit-mode');
		input.focus();
	}

	closeCell(td) {
		const input = td.querySelector('input');
		input.blur();
		input.style.display = 'none';
		input.disabled = true;
		td.querySelector('span').style.display = '';
		td.classList.replace('tabledit-edit-mode', 'tabledit-view-mode');
	}

	resetCell(td) {
		td.querySelector('input').value = td.querySelector('span').textContent;
		this.closeCell(td);
		[td, td.closest('tr')].forEach((node) => node.classList.toggle('edit-required', this.editingErrors.includes(node)));
		this.refresh();
	}

	commitCell(td) {
		td.querySelector('span').textContent = td.querySelector('input').value;
		this.closeCell(td);
	}

	/** Enter 확정, Tab 확정하고 다음 칸, Esc 되돌리기 */
	onKeyup(event) {
		const td = this.editingCell;
		if(!td) return;
		if(event.key === 'Escape') this.resetCell(td);
		if(event.key === 'Enter' || event.key === 'Tab') this.commitCell(td);
		if(event.key === 'Tab' && td.nextElementSibling?.classList.contains('tabledit-view-mode')) this.editCell(td.nextElementSibling);
	}

	/** 고친 칸과 그 행(헤더에 없는 필드의 오류)의 서버 오류 표시는 지우고 필수만 다시 본다 */
	onCellChange(input) {
		const td = input.closest('td');
		input.value = input.value.trim();
		td.classList.toggle('edit-required', !!this.headers[td.cellIndex - 1]?.required && !input.value.length);
		td.closest('tr').classList.toggle('edit-required', false);
		this.refresh();
	}

	scrollToError() {
		const td = this.table.querySelector('td.edit-required');
		if(!td) return;

		const container = this.table.closest('.table-responsive');
		const containerPos = container.getBoundingClientRect();
		const columnPos = td.getBoundingClientRect();
		window.scrollTo(0, columnPos.y - 100);
		setTimeout(() => {
			$(container).animate({ scrollLeft: Math.max(columnPos.x - containerPos.width, 0) }, 500);
		}, 500);
	}

	/* ------------------------------ 검증·저장 ------------------------------ */

	async submit() {
		// 응답 전에 다시 누르면 같은 행을 두 번 보낸다
		if(this.isSubmitting) return;
		// 이미 저장된 행(submit-completed)은 다시 보내지 않는다
		const items = Array.from(this.body.querySelectorAll('tr[data-row]:not(.submit-completed)'), (tr) => {
			const data = { _row: Number(tr.getAttribute('data-row')) };
			this.headers.forEach((item, index) => {
				data[item.field] = tr.children[index + 1].textContent.trim();
			});
			return { tr, data };
		});
		if(!items.length) return;

		this.isSubmitting = true;
		this.part('submit').setAttribute('disabled', 'disabled');
		try {
			if(!await this.send('validateExcel', items)) return;
			// 중간에 실패해도 다시 저장할 때 보내지 않게 저장된 행을 표시한다
			if(!await this.send('uploadExcel', items, (item) => item.tr.classList.add('submit-completed'))) return;
			showAlert({
				type: 'success',
				text: 'Registered Successfully',
				callback: reload,
			});
		} finally {
			this.isSubmitting = false;
			if(!this.isDestroyed) this.refresh();
		}
	}

	/** 50행씩 차례로 보낸다. 모두 성공했는지를 돌려준다 */
	async send(path, items, onSent = null, chunkSize = 50) {
		for(let index = 0; index < items.length; index += chunkSize) {
			const chunk = items.slice(index, index + chunkSize);
			try {
				this.request = $.ajax({
					url: `${this.context.API_URI}/${path}`,
					type: 'POST',
					dataType: 'json',
					contentType: 'application/json',
					data: JSON.stringify(chunk.map((item) => item.data)),
				});
				await this.request;
			} catch (xhr) {
				if(!this.isDestroyed) this.showRequestError(xhr);
				return false;
			}
			if(this.isDestroyed) return false;
			if(onSent) chunk.forEach(onSent);
		}
		return true;
	}

	showRequestError(xhr) {
		if(xhr.status === 422 && Array.isArray(xhr.responseJSON?.errors)) {
			this.showErrors(xhr.responseJSON.errors);
			return;
		}
		showAlert({
			type: 'error',
			text: xhr.responseJSON ? getAjaxErrorMessage(xhr) : 'Unknown Error',
		});
	}

	/** 서버 검증 오류 [{param: 필드, value: 엑셀 행 번호, msg}]: 그 칸에 표시하고 앞의 몇 건을 글자로 알린다 */
	showErrors(errors) {
		errors.forEach((error) => {
			const tr = this.body.querySelector(`tr[data-row="${CSS.escape(String(error.value ?? ''))}"]`);
			if(!tr) return;
			const index = this.headers.findIndex((item) => item.field === error.param);
			const node = index === -1 ? tr : tr.children[index + 1];
			node.classList.add('edit-required');
			// 응답을 기다리는 동안 고치던 칸을 되돌려도 남는다
			this.editingErrors.push(node);
		});
		this.refresh();

		const messages = errors.slice(0, 5).map((error) => {
			const label = this.headers.find((item) => item.field === error.param)?.label ?? error.param ?? '';
			return `${error.value}행${label ? ' ' + label : ''} : ${error.msg ?? ''}`;
		});
		this.showMessages(messages, 'mb-1 text-start', errors.length > 5 ? `외 ${errors.length - 5}건` : '');
	}

	/** 여러 줄 알림. showAlert 의 html 은 그대로 들어가므로 이스케이프한다 */
	showMessages(messages, className = '', more = '') {
		showAlert({
			type: 'error',
			html: messages.map((message) => `<p class="${className}">${escapeHtml(message)}</p>`).join('')
				+ (more ? `<p class="mb-0 text-muted small">${escapeHtml(more)}</p>` : ''),
		});
	}

	/** 서버의 샘플 파일을 지운다. 화면을 다시 열면 지금 헤더로 새로 만든다 */
	resetSample() {
		this.request = executeAjax({
			url: `${this.context.API_URI}/deleteExcelFile`,
			method: 'PATCH',
			success: () => {
				if(this.isDestroyed) return;
				showAlert({
					type: 'success',
					title: 'Complete',
					text: 'Reset Completed',
					callback: reload,
				});
			},
			error: (xhr) => {
				if(!this.isDestroyed) this.showRequestError(xhr);
			},
		});
	}
}

BuilderWidgets.register('block.excel-import', (element, id, config) => new BuilderExcelImport(element, id, config));

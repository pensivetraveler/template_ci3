/*
 * 게시판의 글쓰기·수정 폼과 삭제 버튼, 댓글(views/web/board). 빌더 스크립트·jQuery 없이 돈다. 편집기는 quill.
 * 무엇을 쓸 수 있는지는 서버가 정한다. 여기의 검사는 보내기 전에 알려 주는 것뿐이다
 */
(function () {
	/** 요청을 보내고 성공하면 응답 본문을, 아니면 알릴 문구를 던진다 */
	async function send(url, body, alertBox) {
		const response = await fetch(url, {
			method: 'POST',
			headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
			body,
		});
		const result = await response.json().catch(() => ({}));
		if (response.ok) return result;

		const error = new Error(result.msg || alertBox.dataset.failed);
		error.fields = response.status === 422 ? result.errors || [] : [];
		// 401 은 요청 횟수 제한(Retry-After)이거나 로그인이 풀린 것이다. 쓴 글이 사라지지 않게 화면을 옮기지 않는다
		if (response.status === 401) error.message = response.headers.has('Retry-After') ? alertBox.dataset.limit : alertBox.dataset.login;
		throw error;
	}

	function showAlert(alertBox, message) {
		alertBox.textContent = message;
		alertBox.hidden = message === '';
	}

	/** 연결 실패(TypeError)의 문구는 브라우저의 것이라 쓰지 않는다 */
	function getMessage(error, alertBox) {
		return error instanceof TypeError ? alertBox.dataset.failed : error.message;
	}

	function setupRemove(button) {
		const alertBox = document.querySelector('[data-post-error]');
		button.hidden = false;
		button.addEventListener('click', async () => {
			if (button.disabled || !window.confirm(button.dataset.confirm)) return;
			button.disabled = true;
			showAlert(alertBox, '');
			try {
				await send(button.dataset.postRemove, undefined, alertBox);
				window.location.assign(button.dataset.redirect);
			} catch (error) {
				showAlert(alertBox, getMessage(error, alertBox));
				button.disabled = false;
			}
		});
	}

	function setupEditor(box) {
		const buttons = box.querySelectorAll('.web-post-toolbar button');
		const quill = new Quill(box.querySelector('#post-content'), {
			// 이미지·동영상·색은 서버가 받지 않는다. 붙여 넣어도 들어가지 않는다
			formats: ['bold', 'italic', 'underline', 'strike', 'header', 'list', 'blockquote', 'link'],
			modules: {
				toolbar: {
					container: box.querySelector('.web-post-toolbar'),
					handlers: {
						link(value) {
							const url = value ? (window.prompt(box.dataset.linkPrompt, 'https://') || '').trim() : '';
							if (value && !/^(https?:\/\/|mailto:)./i.test(url)) return;
							this.quill.format('link', value ? url : false, 'user');
						},
					},
				},
				// Tab 은 다음 칸으로 간다. 편집기 안에 갇히지 않게
				keyboard: { bindings: { indent: false, outdent: false, 'remove tab': false, tab: false } },
			},
		});
		quill.root.setAttribute('role', 'textbox');
		quill.root.setAttribute('aria-multiline', 'true');
		quill.root.setAttribute('aria-labelledby', 'post-content-label');
		quill.root.setAttribute('aria-describedby', 'post-content-hint post-content-error');
		document.getElementById('post-content-label').addEventListener('click', () => quill.focus());
		// 끌어다 놓은 파일로 브라우저가 화면을 바꾸거나 본문에 이미지를 넣지 않게
		quill.root.addEventListener('drop', (event) => {
			if (event.dataTransfer && event.dataTransfer.files.length) event.preventDefault();
		});
		quill.on('editor-change', () => {
			for (const button of buttons) button.setAttribute('aria-pressed', String(button.classList.contains('ql-active')));
		});
		return quill;
	}

	function setupForm(form) {
		const alertBox = form.querySelector('[data-post-error]');
		const button = form.querySelector('button[type=submit]');
		const editorBox = form.querySelector('[data-post-editor]');
		const uploads = document.getElementById('post-uploads');
		const quill = setupEditor(editorBox);
		const targets = {
			subject: { box: document.getElementById('post-subject'), focus: document.getElementById('post-subject') },
			content: { box: editorBox, focus: quill.root },
			uploads: { box: uploads, focus: uploads },
		};

		function setFieldError(name, message) {
			const { box, focus } = targets[name];
			box.classList.toggle('is-invalid', message !== '');
			if (message === '') focus.removeAttribute('aria-invalid');
			else focus.setAttribute('aria-invalid', 'true');
			document.getElementById('post-' + name + '-error').textContent = message;
		}

		/** 칸이 있는 오류는 칸 아래에 알리고 첫 칸으로 간다. 하나도 없으면 false */
		function showFieldErrors(errors) {
			const known = errors.filter(({ param }) => param in targets);
			for (const { param, msg } of known) setFieldError(param, msg);
			if (known.length) targets[known[0].param].focus.focus();
			return known.length > 0;
		}

		function findErrors() {
			const errors = [];
			if (targets.subject.box.value.trim() === '') errors.push({ param: 'subject', msg: targets.subject.box.dataset.required });

			const files = Array.from(uploads.files);
			const limits = uploads.dataset;
			// PHP 는 max_file_uploads 를 넘은 파일을 알리지 않고 버린다
			if (files.length > Math.min(limits.maxFiles, limits.maxUploads)) errors.push({ param: 'uploads', msg: limits.tooMany });
			else if (files.some((file) => file.size > limits.maxSize)) errors.push({ param: 'uploads', msg: limits.tooBig });
			// 본문과 폼의 나머지가 차지할 자리(1MB)를 뺀다
			else if (files.reduce((sum, file) => sum + file.size, 0) > limits.maxPost - 1048576) errors.push({ param: 'uploads', msg: limits.tooLarge });
			return errors;
		}

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (button.disabled) return;
			showAlert(alertBox, '');
			for (const name of Object.keys(targets)) setFieldError(name, '');
			if (showFieldErrors(findErrors())) return;

			button.disabled = true;
			try {
				const body = new FormData(form);
				body.set('content', quill.root.innerHTML);
				const result = await send(form.action, body, alertBox);
				window.location.assign(form.dataset.redirect + '/' + Number([].concat(result.data)[0].article_id));
			} catch (error) {
				if (!showFieldErrors(error.fields || [])) showAlert(alertBox, getMessage(error, alertBox));
				button.disabled = false;
			}
		});
	}

	/* 댓글: 목록은 서버가 그린다. 저장한 뒤에는 그 댓글이 있는 쪽을 다시 연다 */

	const STATUS_KEY = 'web-comment-status';

	/** 다음 화면에서 알릴 문구를 남기고 옮긴다. 지금 화면과 # 뒤만 다른 주소는 옮겨도 다시 읽지 않는다 */
	function openComments(address, message) {
		try {
			window.sessionStorage.setItem(STATUS_KEY, message);
		} catch {
			// 저장소를 막은 브라우저에서는 알림만 없다
		}
		const { location, history } = window;
		const url = new URL(address, location.href);
		if (url.pathname + url.search !== location.pathname + location.search) {
			location.assign(url.href);
			return;
		}
		history.replaceState(null, '', url.href);
		history.scrollRestoration = 'manual';
		location.reload();
	}

	/** 저장·삭제한 뒤 다시 연 화면: 결과를 알리고 그 댓글(지웠으면 제목)로 간다 */
	function showCommentStatus(section) {
		let message = null;
		try {
			message = window.sessionStorage.getItem(STATUS_KEY);
			window.sessionStorage.removeItem(STATUS_KEY);
		} catch {
			return;
		}
		if (!message) return;
		const target = document.getElementById(window.location.hash.slice(1));
		if (target !== null && section.contains(target)) target.focus();
		// 처음부터 들어 있던 글자는 낭독기가 읽지 않는다
		window.setTimeout(() => { section.querySelector('[data-comment-status]').textContent = message; }, 100);
	}

	function setupComments(section) {
		const labels = section.dataset;
		const template = section.querySelector('[data-comment-template]');
		let formCount = 0;

		/** 쓰기·답글·수정 폼. onCancel 이 없으면 취소 버튼도 없다 */
		function createForm({ url, label, content = '', parentId = '', onCancel = null }) {
			const form = template.content.firstElementChild.cloneNode(true);
			const input = form.querySelector('textarea');
			const invalid = form.querySelector('[data-comment-invalid]');
			const alertBox = form.querySelector('[data-comment-error]');
			const button = form.querySelector('[type=submit]');
			const cancel = form.querySelector('[data-comment-cancel]');
			formCount += 1;
			form.querySelector('[data-comment-label]').textContent = label;
			invalid.id = 'comment-invalid-' + formCount;
			input.setAttribute('aria-describedby', invalid.id);
			input.value = content;
			if (onCancel === null) cancel.remove();
			else cancel.addEventListener('click', onCancel);

			function setInvalid(message) {
				invalid.textContent = message;
				invalid.classList.toggle('d-block', message !== '');
				input.classList.toggle('is-invalid', message !== '');
				if (message === '') {
					input.removeAttribute('aria-invalid');
					return;
				}
				input.setAttribute('aria-invalid', 'true');
				input.focus();
			}

			form.addEventListener('submit', async (event) => {
				event.preventDefault();
				if (button.disabled) return;
				showAlert(alertBox, '');
				setInvalid('');
				if (input.value.trim() === '') {
					setInvalid(labels.required);
					return;
				}

				button.disabled = true;
				try {
					const body = new FormData();
					body.set('content', input.value);
					if (parentId !== '') body.set('parent_id', parentId);
					const result = await send(url, body, section);
					const id = Number([].concat(result.data)[0].comment_id);
					openComments(labels.view + '?comment=' + id + '#comment-' + id, labels.saved);
				} catch (error) {
					const invalidContent = (error.fields || []).find(({ param }) => param === 'content');
					if (invalidContent) setInvalid(invalidContent.msg);
					else showAlert(alertBox, getMessage(error, section));
					button.disabled = false;
				}
			});
			return { form, input };
		}

		/** 버튼을 누르면 댓글 아래에 폼을 연다. 연 폼을 닫을 때까지 그 댓글의 버튼은 숨긴다 */
		function openForm(buttons, opener, options, hidden = null) {
			const { form, input } = createForm({
				...options,
				onCancel() {
					form.remove();
					buttons.hidden = false;
					if (hidden !== null) hidden.hidden = false;
					opener.focus();
				},
			});
			buttons.hidden = true;
			if (hidden !== null) hidden.hidden = true;
			buttons.parentElement.after(form);
			input.focus();
		}

		async function removeComment(id, buttons, button) {
			if (button.disabled || !window.confirm(labels.confirm)) return;
			const alertBox = buttons.parentElement.querySelector('[data-comment-error]');
			button.disabled = true;
			showAlert(alertBox, '');
			try {
				await send(labels.remove + id, undefined, section);
				openComments(labels.view + (Number(labels.page) > 1 ? '?comments=' + labels.page : '') + '#comments-title', labels.removed);
			} catch (error) {
				showAlert(alertBox, getMessage(error, section));
				button.disabled = false;
			}
		}

		for (const buttons of section.querySelectorAll('[data-comment-buttons]')) {
			const id = buttons.dataset.commentButtons;
			const text = buttons.parentElement.querySelector('[data-comment-text]');
			const reply = buttons.querySelector('[data-comment-reply]');
			const edit = buttons.querySelector('[data-comment-edit]');
			const remove = buttons.querySelector('[data-comment-remove]');
			if (reply !== null) reply.addEventListener('click', () => openForm(buttons, reply, { url: labels.add, label: reply.dataset.commentReply, parentId: id }));
			if (edit !== null) edit.addEventListener('click', () => openForm(buttons, edit, { url: labels.edit + id, label: labels.editLabel, content: text.textContent }, text));
			if (remove !== null) remove.addEventListener('click', () => removeComment(id, buttons, remove));
			buttons.hidden = false;
		}
		// 쓰기를 닫은 게시판에는 폼이 없다. 자기 댓글 삭제만 된다
		if (template !== null) section.append(createForm({ url: labels.add, label: labels.writeLabel }).form);
		showCommentStatus(section);
	}

	const form = document.querySelector('form[data-post-form]');
	if (form !== null) setupForm(form);
	const removeButton = document.querySelector('[data-post-remove]');
	if (removeButton !== null) setupRemove(removeButton);
	const comments = document.querySelector('[data-comments]');
	if (comments !== null) setupComments(comments);
})();

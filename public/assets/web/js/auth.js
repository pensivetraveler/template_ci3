/*
 * 사용자 페이지의 로그인·가입·로그아웃(views/web/auth)과 내 정보(views/web/myinfo) 폼. 빌더 스크립트·jQuery 없이 돈다.
 * 폼의 값을 action 으로 보내고 오류를 칸 아래에 알린다. 옮길 주소는 서버가 확인해 data-redirect 에 넣은 것만 쓴다
 */
(function () {
	const form = document.querySelector('form[data-auth-form]');
	if (form === null) return;
	const alertBox = form.querySelector('[data-auth-error]');
	const button = form.querySelector('button[type=submit]');

	function showAlert(message) {
		alertBox.textContent = message;
		alertBox.hidden = message === '';
	}

	function setFieldError(input, message) {
		input.classList.toggle('is-invalid', message !== '');
		if (message === '') input.removeAttribute('aria-invalid');
		else input.setAttribute('aria-invalid', 'true');
		document.getElementById(input.id + '-error').textContent = message;
	}

	/** 칸이 있는 오류는 칸 아래에, 나머지는 폼 위에 */
	function showErrors(status, body) {
		// 여기까지 온 401 은 요청 횟수 제한이다
		if (status === 401) return showAlert(alertBox.dataset.limit);

		const rest = [];
		let first = null;
		for (const { param, msg } of body.errors || []) {
			const input = param ? document.getElementById('auth-' + param) : null;
			if (input === null) {
				if (param && msg) rest.push(msg);
				continue;
			}
			setFieldError(input, msg);
			first = first || input;
		}
		if (first !== null) first.focus();
		if (first === null || rest.length) showAlert(rest.join(' ') || body.msg || alertBox.dataset.failed);
	}

	function finish(body) {
		if (form.dataset.redirect) return window.location.assign(form.dataset.redirect);

		const done = document.querySelector('[data-auth-done]');
		const notice = body.data && body.data[0] && body.data[0].notice;
		if (notice) done.querySelector('[data-auth-notice]').textContent = notice;
		form.hidden = true;
		done.hidden = false;
		done.focus();
	}

	form.addEventListener('submit', async (event) => {
		event.preventDefault();
		if (button.disabled) return;
		button.disabled = true;
		showAlert('');
		for (const input of form.querySelectorAll('.is-invalid')) setFieldError(input, '');

		try {
			const response = await fetch(form.action, {
				method: 'POST',
				headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
				body: new URLSearchParams(new FormData(form)),
			});
			const body = await response.json().catch(() => ({}));
			// 이미 로그아웃된 사람의 로그아웃은 된 것이다
			if (response.ok || (response.status === 401 && form.dataset.authForm === 'logout')) finish(body);
			// 회원 화면에서 요청 제한(Retry-After)이 아닌 401 은 로그인이 풀린 것이다. 다시 열면 서버가 로그인 화면으로 안내한다
			else if (response.status === 401 && 'authMember' in form.dataset && !response.headers.has('Retry-After')) window.location.reload();
			else showErrors(response.status, body);
		} catch (error) {
			showAlert(alertBox.dataset.failed);
		} finally {
			button.disabled = false;
		}
	});
})();

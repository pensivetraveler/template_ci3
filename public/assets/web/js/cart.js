/*
 * 장바구니: 상품 상세의 담기(views/web/shop/offer.php)와 /cart 의 수량 바꾸기·지우기(views/web/cart). 빌더 스크립트·jQuery 없이 돈다.
 * 가격과 합계는 여기서 계산하지 않는다. 바꾼 뒤에는 화면을 다시 열어 서버가 그린 것을 보인다
 */
(function () {
	const STATUS_KEY = 'web-cart-status';
	const statusBox = document.querySelector('[data-cart-status]');
	const alertBox = document.querySelector('[data-cart-error]');
	if (statusBox === null || alertBox === null) return;

	function showAlert(message) {
		alertBox.textContent = message;
		alertBox.hidden = message === '';
		// 줄이 많으면 알림이 화면 밖에 있다
		if (message !== '') alertBox.scrollIntoView({ block: 'nearest' });
	}

	/** 저장했으면 '', 아니면 알릴 문구 */
	async function send(form) {
		const labels = alertBox.dataset;
		try {
			const response = await fetch(form.action, {
				method: 'POST',
				headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
				body: new URLSearchParams(new FormData(form)),
			});
			if (response.ok) return '';
			// 401 은 요청 횟수 제한(Retry-After)이거나 로그인이 풀린 것이다
			if (response.status === 401) return response.headers.has('Retry-After') ? labels.limit : labels.login;
			const result = await response.json();
			if (response.status === 422) return result.errors[0].msg;
			return response.status === 404 && result.msg ? result.msg : labels.failed;
		} catch {
			return labels.failed;
		}
	}

	/** 결과를 남기고 다시 연다. 저장소를 막은 브라우저에서는 알림만 없다 */
	function reload(form) {
		try {
			window.sessionStorage.setItem(STATUS_KEY, JSON.stringify([form.dataset.done, form.dataset.focus]));
		} catch {}
		window.location.reload();
	}

	/** 다시 연 화면: 바꾼 줄(지웠으면 제목)로 가고 결과를 한 번 알린다 */
	function showStatus() {
		let saved = null;
		try {
			saved = JSON.parse(window.sessionStorage.getItem(STATUS_KEY));
			window.sessionStorage.removeItem(STATUS_KEY);
		} catch {}
		if (!Array.isArray(saved)) return;
		const target = document.getElementById(saved[1]);
		if (target !== null) target.focus();
		// 처음부터 들어 있던 글자는 낭독기가 읽지 않는다
		window.setTimeout(() => { statusBox.textContent = saved[0]; }, 100);
	}

	for (const form of document.querySelectorAll('form[data-cart-form]')) {
		const button = form.querySelector('button[type=submit]');
		button.disabled = false;
		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (button.disabled) return;
			button.disabled = true;
			showAlert('');
			statusBox.textContent = '';
			const message = await send(form);
			if (message === '' && form.dataset.cartForm !== 'add') {
				reload(form);
				return;
			}
			button.disabled = false;
			// 막아 둔 동안 버튼이 초점을 잃는 브라우저가 있다
			button.focus({ preventScroll: true });
			if (message === '') statusBox.textContent = form.dataset.done;
			else showAlert(message);
		});
	}
	showStatus();
})();

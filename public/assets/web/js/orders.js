/*
 * 주문 상세의 취소 버튼(views/web/order/detail.php). 빌더 스크립트·jQuery 없이 돈다.
 * 취소했거나 그 사이에 상태가 바뀌었으면(409) 서버가 새로 그린 주문으로 바꾸고 결과를 알린다
 */
(function () {
	function showMessage(message) {
		const box = document.querySelector('[data-order-message]');
		box.textContent = message;
		if (message !== '') box.focus();
	}

	/** 주문을 다시 그린다. 버튼을 다시 쓸 수 있는지도 서버가 정한다 */
	async function refresh() {
		const response = await fetch(window.location.href);
		const page = new DOMParser().parseFromString(await response.text(), 'text/html');
		const order = page.querySelector('[data-order]');
		if (!response.ok || order === null) return false;
		document.querySelector('[data-order]').replaceWith(document.adoptNode(order));
		bind();
		return true;
	}

	async function send(form) {
		const response = await fetch(form.action, {
			method: 'POST',
			headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
			body: new URLSearchParams(new FormData(form)),
		});
		// 401 은 요청 횟수 제한(Retry-After)이거나 로그인이 풀린 것이다
		if (response.status === 401) return response.headers.has('Retry-After') ? form.dataset.limit : form.dataset.login;
		if (!response.ok && response.status !== 409) return form.dataset.failed;
		const { msg } = await response.json();
		return (await refresh()) ? msg : form.dataset.failed;
	}

	function bind() {
		const form = document.querySelector('form[data-order-cancel]');
		if (form === null) return;
		const button = form.querySelector('button[type=submit]');
		button.disabled = false;
		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (button.disabled || !window.confirm(form.dataset.confirm)) return;
			button.disabled = true;
			showMessage('');
			let message = form.dataset.failed;
			try {
				message = await send(form);
			} catch {
				// 답을 받지 못했다. 취소되었을 수도 있다
			}
			button.disabled = false;
			showMessage(message);
		});
	}

	bind();
})();

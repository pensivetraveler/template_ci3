/*
 * 주문서(views/web/order/index.php). 빌더 스크립트·jQuery 없이 돈다.
 * 금액은 계산하지도 보내지도 않는다. 상품이나 가격이 바뀌었으면(409) 상품 부분만 다시 읽어 바꾸고 적던 배송지는 둔다
 */
(function () {
	const form = document.querySelector('form[data-order-form]');
	if (form === null) return;
	const button = form.querySelector('button[type=submit]');
	const alertBox = form.querySelector('[data-order-error]');

	function showAlert(message) {
		alertBox.textContent = message;
		alertBox.hidden = message === '';
		if (message !== '') alertBox.focus();
	}

	function setFieldError(input, message) {
		input.classList.toggle('is-invalid', message !== '');
		if (message === '') input.removeAttribute('aria-invalid');
		else input.setAttribute('aria-invalid', 'true');
		document.getElementById(input.id + '-error').textContent = message;
	}

	/** 칸이 있는 오류는 칸 아래에, 나머지는 버튼 위에 */
	function showErrors(errors) {
		const rest = [];
		let first = null;
		for (const { param, msg } of errors) {
			const input = document.getElementById('order-' + param);
			if (input === null) {
				rest.push(msg);
				continue;
			}
			setFieldError(input, msg);
			first = first || input;
		}
		if (rest.length) showAlert(rest.join('\n'));
		if (first !== null) first.focus();
	}

	/** 상품 부분을 서버가 새로 그린 것으로 바꾸고 새 총액의 글을 돌려준다. 주문할 수 없게 되었으면 화면을 다시 열고 null */
	async function refreshSummary() {
		const response = await fetch(window.location.href);
		const page = new DOMParser().parseFromString(await response.text(), 'text/html');
		const summary = page.querySelector('[data-order-summary]');
		if (summary === null) {
			window.location.reload();
			return null;
		}
		form.querySelector('[data-order-summary]').replaceWith(document.adoptNode(summary));
		return [...summary.querySelectorAll('.web-order-total > *')].map((node) => node.textContent).join(' ');
	}

	/** 화면을 떠나면 true */
	async function send() {
		const response = await fetch(form.action, {
			method: 'POST',
			headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
			body: new URLSearchParams(new FormData(form)),
		});
		// 401 은 요청 횟수 제한(Retry-After)이거나 로그인이 풀린 것이다
		if (response.status === 401) {
			showAlert(response.headers.has('Retry-After') ? alertBox.dataset.limit : alertBox.dataset.login);
			return false;
		}
		const body = await response.json();
		if (response.ok) {
			// 뒤로 와도 이 주문서로 돌아오지 않는다
			window.location.replace(form.dataset.complete + encodeURIComponent(body.data[0].order_no));
			return true;
		}
		if (response.status === 409) {
			const total = await refreshSummary();
			if (total === null) return true;
			// 버튼 옆에서는 위의 상품 부분이 보이지 않을 수 있다
			showAlert(`${body.msg}\n${total}`);
		} else if (response.status === 422) showErrors(body.errors);
		else showAlert(alertBox.dataset.failed);
		return false;
	}

	button.disabled = false;
	form.addEventListener('submit', async (event) => {
		event.preventDefault();
		if (button.disabled) return;
		button.disabled = true;
		showAlert('');
		for (const input of form.querySelectorAll('.is-invalid')) setFieldError(input, '');
		let isLeaving = false;
		try {
			isLeaving = await send();
		} catch {
			showAlert(alertBox.dataset.failed);
		}
		button.disabled = isLeaving;
	});
})();

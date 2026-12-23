$(function() {
	// 인증 화면의 폼은 하나다 (login-form·find-id-form 등)
	const root = document.querySelector('form.form-type-page[data-widget]');
	if(root === null) throw new Error(`form is not exist`);
	const form = BuilderForm.of(root);

	onLoadedLayout(root);
	preparePlugins(root);
	// 서버가 빈 폼을 내려주므로 초기화하지 않는다. 스크립트가 뜨기 전에 사용자가 체크한 자동 로그인·
	// 브라우저 자동완성 값을 resetFrmInputs 가 지우던 문제 (bizsoft #빌더-31 확인)
	form.ready('create');
	form.refresh();

	form.validate({
		plugins: {
			message: new FormValidation.plugins.Message({
				container: (field, element) => element.closest('.form-validation-unit'),
			}),
		},
		onMessagePlaced: (e) => {
			// 중복된 fv-plugins-message-container 제거
			const containers = e.element.closest('.form-validation-unit').querySelectorAll('.fv-plugins-message-container');
			if (containers.length > 1) containers[1].remove();
			moveMessageOutOfInputGroup(e);
		},
		onValid: () => form.save({
			success: function(response) {
				console.log(response)
				if(response.data !== undefined && response.data.length > 0) {
					const data = response.data[0];
					if(data.notice !== undefined) {
						showAlert({
							type: 'success',
							html: escapeHtml(data.notice),
							callback: redirect,
							params: data.redirect_to??common.REDIRECT_URI??null,
						})
					}else if(data.result !== undefined) {
						let key = Object.keys(data.result)[0];
						let val = data.result[key];
						showAlert({
							type: 'success',
							html: `데이터가 조회되었습니다.<br><p class="text-danger mt-2 mb-0">(${getLocale('user.'+key, common.LOCALE)} : ${escapeHtml(val)})</p>`,
							callback: redirect,
							params: data.redirect_to??common.REDIRECT_URI??null,
						})
					}else{
						redirect(data.redirect_to??common.REDIRECT_URI??null)
					}
				}else{
					showAlert({
						type: 'success',
						text: response.msg,
					})
				}
			},
			error: (jqXHR) => form.markServerErrors(jqXHR),
		}),
	});
});

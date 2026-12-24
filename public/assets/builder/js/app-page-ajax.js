/**
 * 오류 응답의 안내 문구. HTML 오류 페이지·네트워크 끊김처럼 JSON 이 아닌 응답에도 안내가 나오게 한다
 */
function getAjaxErrorMessage(jqXHR) {
	return jqXHR?.responseJSON?.msg || getLocale('Request Failed', common.LOCALE);
}

function getAjaxOptions(obj = {}) {
	try {
		if(obj.url === undefined) throw new Error(`getAjaxOptions : url is not valid !`);

		let url = obj.url;
		let method = 'get';
		['method', 'type'].forEach(function(key) {
			if(obj[key] !== undefined) {
				if(typeof obj[key] !== 'string') throw new Error(`getAjaxOptions : method is not valid !`);
				if(!isEmpty(obj[key]) && !['get', 'post', 'delete', 'put', 'patch'].includes(obj[key].toLowerCase()))
					throw new Error(`getAjaxOptions : method is not valid !`);
				method = obj[key];
			}
		})

		let dataType = 'json';
		if(obj.dataType !== undefined) {
			if(typeof obj.dataType !== 'string') throw new Error(`getAjaxOptions : dataType is not valid !`);
			dataType = obj.dataType.toLowerCase();
		}

		let data = {};
		if(obj.data !== undefined) {
			if(!isObject(obj.data) && typeof obj.data !== 'function' && typeof obj.data !== 'string')
				throw new Error(`getAjaxOptions : data is not valid type !`);
			data = obj.data;
		}

		const ajaxOption = {
			async: obj.async === undefined?true:obj.async,
			url: url,
			method: method,
			data: data,
			dataType: dataType,
			error: function (xhr, status, error) {
				// 기본 에러 메시지 대신 커스텀 처리
				console.log(xhr.responseJSON)
			},
		};

		for(const key of ['headers', 'complete', 'contentType', 'processData', 'xhrFields', 'responseFields']){
			if(Object.hasOwn(obj, key)) ajaxOption[key] = obj[key];
		}

		return ajaxOption;
	} catch (error) {
		customErrorHandler(error);
	}
}

function executeAjax(obj = {}, test = false) {
	const options = getAjaxOptions(obj);

	if(obj.success !== undefined) {
		options.success = obj.success;
	}else{
		options.success = function(response, textStatus, jqXHR) {
			console.log(response)
			if (Math.floor(response.code/10) === 200) {
				if(obj.after !== undefined && obj.after.callback !== undefined) {
					if(obj.after.callback.name === 'showAlert'){
						if(obj.after.params.text === undefined) obj.after.params.text = response.msg;
						showAlert(obj.after.params);
					}else{
						callUserFunc(obj.after.callback, obj.after.params);
					}
				}else{
					showAlert({
						type: 'success',
						text: response.msg,
					});
				}
			} else {
				console.warn(jqXHR.responseJSON)
				showAlert({
					type: 'warning',
					text: getAjaxErrorMessage(jqXHR),
				});
			}
		}
	}

	if(obj.error !== undefined) {
		options.error = obj.error;
	}else{
		options.error = function(jqXHR, textStatus, errorThrown) {
			console.warn(jqXHR.responseJSON)
			showAlert({
				type: 'error',
				text: getAjaxErrorMessage(jqXHR),
			});
		}
	}

	if(test) {
		const form = document.createElement('form');
		if(obj.data !== undefined) {
			for(const [name, value] of Object.entries(obj.data)) {
				const input = document.createElement('input');
				input.name = name;
				input.value = value;
				form.appendChild(input);
			}
		}
		form.target = '_blank';
		form.action = obj.url;
		form.method = obj.method;
		document.body.appendChild(form);
		form.submit();
		form.remove();
	}else{
		// 호출부가 끝나기를 기다릴 수 있게 돌려준다 (await 는 실패 응답에서 예외가 난다)
		return $.ajax(options);
	}
}

/**
 * @param {string|HTMLFormElement} target 폼 요소 또는 선택자
 */
function submitAjax(target, options = {}, queryString = false, test = false) {
	const form = typeof target === 'string' ? document.querySelector(target) : target;
	const formData = Object.hasOwn(options, 'data') ? options.data : getFormData(form);

	let url;
	if(!Object.hasOwn(options, 'url')) {
		const context = BuilderWidgets.contextOf(form);
		url = context.API_URI;
		if(context.API_URI_ADD?.length>0) url += '/'+context.API_URI_ADD;
		url = getUrlWithIdentifiers(url
			, getIdentifiersDataFromForm(form
				, context.IDENTIFIER
				, false
				, Object.hasOwn(form, '_mode')?formModeName(form._mode.value) === 'create':false)
			, context.API_PARAMS)
	}else{
		url = options.url;
	}

	options = Object.assign({
		url : url,
		method: 'post',
		contentType: false, // jQuery가 contentType을 자동으로 설정하지 않도록 함
		processData: false, // jQuery가 데이터를 처리하지 않도록 함
		data: formData,
		success: function(response) {
			console.log(response)
			showAlert({
				type: 'success',
				title: 'Complete',
				text: BuilderForm.of(form).savedMessage,
			});
		},
	}, options);

	if(test) {
		form.querySelectorAll('input, textarea, select').forEach(function(node) {
			if(!node.name) return;
			if(!checkInputSubmittable(node, form)) node.setAttribute('disabled', 'disabled');
		});

		form.action = options.url;
		form.method = options.method ?? 'post';
		form.target = '_blank';
		form.submit();

		form.querySelectorAll('[disabled]').forEach(function(node) {
			node.removeAttribute('disabled');
		});
	}else{
		// 응답을 기다리는 동안 다시 보내지 않는다 (두 번 눌러 두 건 저장되는 것을 막음)
		if(form.dataset.submitting === 'true') return;
		form.dataset.submitting = 'true';
		const buttons = [...form.querySelectorAll('[type="submit"]')];
		buttons.forEach((button) => { button.disabled = true; });

		const complete = options.complete;
		options.complete = function(...args) {
			form.dataset.submitting = 'false';
			buttons.forEach((button) => { button.disabled = false; });
			if(typeof complete === 'function') complete.apply(this, args);
		};
		return executeAjax(options);
	}
}

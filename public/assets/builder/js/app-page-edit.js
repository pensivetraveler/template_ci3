'use strict';

let fv;

$(function () {
	const formSelector = '#formRecord';
	const formRecord = document.querySelector(formSelector);
	if(formRecord === null) throw new Error(`formRecord is not exist`);

	onLoadedLayout(formRecord);
	preparePlugins(formRecord);
	resetFrmInputs(formRecord, common.FORM_DATA);
	readyFrmInputs(formRecord, 'edit', common.FORM_DATA);
	// 프로젝트 onload 스크립트가 첫 로드 때 record 를 바로 읽는다
	fetchFrmValues(formRecord, common.KEY, {}, {async: false});
	applyFrmValues(formRecord, record, common.FORM_DATA);
	refreshPlugins(formRecord, record);

	for(const rule of Object.keys(customValidatorsPreset.validators))
		FormValidation.validators[rule] = customValidatorsPreset.validators[rule];

    const dropzoneFieldSet = new Set(
        common.FORM_DATA
            .filter((item) => item.subtype.indexOf('dropzone') !== -1)
            .map((item) => item.field)
    );

	// Form validation for Add new record
	fv = FormValidation.formValidation(
		formRecord,
		{
			fields: reformatFormData(formRecord, common.FORM_DATA, common.FORM_REGEXP, false),
            plugins: {
                // message: new FormValidation.plugins.Message({
                // 	container: function (field, element) {
                // 		// Dropzone 필드 메시지를 특정 컨테이너에 표시
                // 		if (dropzoneList.find((item) => item.field === field)) {
                // 			return document.querySelector(`#${field}-dropzone-wrapper`);
                // 		}
                // 		return element.closest('.form-validation-unit');
                // 	},
                // }),
                trigger: new FormValidation.plugins.Trigger(),
                bootstrap5: new FormValidation.plugins.Bootstrap5({
                    // Use this for enabling/changing valid/invalid class
                    // eleInvalidClass: '',
                    eleValidClass: '',
                    rowSelector: function(field, ele) {
                        if (dropzoneFieldSet.has(field)) {
                            return `#${field}-dropzone-wrapper`;
                        }else{
                            switch (field) {
                                default:
                                    return '.form-validation-unit';
                            }
                        }
                    },
                }),
                submitButton: new FormValidation.plugins.SubmitButton(),
                // submit button의 type을 submit으로 원할 경우
                // defaultSubmit: new FormValidation.plugins.DefaultSubmit(),
                autoFocus: new FormValidation.plugins.AutoFocus(),
            },
            // init: instance => {
            // 	instance.on('plugins.message.placed', function (e) {
            // 		// console.log('[message placed]', e.field, e.messageElement);
            // 		const containers = e.element.closest('.form-validation-unit').querySelectorAll('.fv-plugins-message-container');
            // 		for(let i = 0; i < containers.length - 1; i++) containers[i].remove();
            // 		//* Move the error message out of the `input-group` element
            // 		if (e.element.parentElement.classList.contains('input-group')) {
            // 			// `e.field`: The field name
            // 			// `e.messageElement`: The message element
            // 			// `e.element`: The field element
            // 			e.element.parentElement.insertAdjacentElement('afterend', e.messageElement);
            // 		}
            // 	});
            //
            // 	instance.on('plugins.essage.displayed', function (e) {
            // 		// console.log('[message displayed]', e.field, e.messageElement);
            // 	});
            // }
		}
	).on('plugins.message.displayed', function (event) {
		// e.messageElement presents the error message element
	}).on('core.field.init', function(event) {
		// When a field is initialized, bind the input event to it
		var field = event.field;
		var element = event.elements[0];  // The field element
		element.addEventListener('change', function() {
			// Revalidate field when flatpickr
			if(element.classList.contains('form-input_date-flatpickr')) fv.revalidateField(field);
			// Revalidate field whenever input changes
			// e.fv.revalidateField(field);
		});
    }).on('core.form.validating', function(event) {
        // 유효성 검사 시작 전
        console.log('%c The form validation has started.', 'color: green')
        const form = event.formValidation.form;
        if(form['_event'] !== undefined) form['_event'].value = 'submit';
    }).on('core.validator.validating', function(event) {
        // 특정 요소에 대한 유효성 검사 시작 전
        console.log('============================================================');
        console.log('%c Validator for the field ' + event.field + ' is validating.', 'color: skyblue');
        if(event.element.hasAttribute('data-textarea-id')) {
            if(event.element.getAttribute('data-textarea-id')) {
                const textareaId = event.element.getAttribute('data-textarea-id');
                event.element.value = editors[`${textareaId}`].root.innerHTML;
            }
        }
        console.log('value : ', event.element.type === 'password' ? '********' : event.element.value);
	}).on('core.validator.validated', function(event) {
		// 특정 요소에 대한 유효성 검사 시작 후
		console.log('%c Validator for the field ' + event.field + ' is validated.', 'color: skyblue');
		if(!event.result.valid) {
			console.log('------------------------------------------------------------');
			console.log('%c Validator for the field ' + event.field + ' is invalid.', 'color: red');
			console.log('Invalid validator:', event.validator);
			console.log('Invalid field:', event.field);
			console.log('Error message:', event.result.message);
			console.log('Result Object:',event.result)
			console.log('------------------------------------------------------------');
		}
	}).on('core.form.valid', function(event) {
		// 유효성 검사 완료 후
		updateFormLifeCycle('checkFrmValues', formRecord);

		// Send the form data to back-end
		// You need to grab the form data and create an Ajax request to send them
		submitAjax(formSelector, {
			success: function(response) {
				updateFormLifeCycle('transFrmValues', formRecord);
				showAlert({
					type: 'success',
					title: 'Complete',
					text: formRecord['_mode'].value === 'edit' ? 'Your Data Is Updated' : 'Registered Successfully',
					...(() => {
                        if (Object.hasOwn(response.data, 'redirect_to')) {
                            return {
                                callback: redirect,
                                params: response.data.redirect_to,
                            };
                        }else if (common.PAGE_LIST_URI) {
                            return {
                                callback: redirect,
                                params: common.PAGE_LIST_URI,
                            };
                        } else {
                            return {
                                callback: reload,
                            };
                        }
					})(),
				});
			},
			error: function(jqXHR, textStatus, errorThrown) {
				console.warn(jqXHR.responseJSON)
				if(jqXHR.status === 422) {
					// 화면 검사기에 없는 칸(숨은 칸 등)의 오류는 표시할 곳이 없어 알림으로 보여 준다
					const unshown = [];
					(jqXHR.responseJSON?.errors ?? []).forEach((error) => {
						const field = getFvFieldKey(fv, error.param);
						if (!field) {
							unshown.push(error.msg);
							return;
						}
						// 서버 메시지 i18n(선택)
						// FormValidation 은 메시지를 innerHTML 로 그린다 — 서버 문구는 이스케이프 (v3.0 감사 영역 5)
							const msg = escapeHtml(getLocale ? getLocale(error.msg, common.LOCALE) : error.msg);
						// 서버 type → FV validator 매핑 (있으면 사용)
						const map = { password_matches: 'identical', required: 'notEmpty' /* ... */ };
						const vKey = map[error.type];
						const hasValidator = vKey && fv.fields[field].validators && fv.fields[field].validators[vKey];
						if (hasValidator) {
							fv.updateValidatorOption(field, vKey, 'message', msg);
							fv.updateFieldStatus(field, 'Invalid', vKey);
						} else {
							// 항상 존재하는 server validator로 폴백
							fv.updateValidatorOption(field, 'server', 'message', msg);
							fv.enableValidator(field, 'server');
							fv.updateFieldStatus(field, 'Invalid', 'server');
						}
					});
					if(unshown.length) showAlert({type: 'warning', text: unshown.join('\n')});
					showInvalidFieldTab(formRecord);
				}else{
					showAlert({
						type: 'warning',
						text: getAjaxErrorMessage(jqXHR),
					});
				}
			}
		});
	}).on('core.form.invalid', function () {
		// if fields are invalid
		console.log('core.form.invalid')
		showInvalidFieldTab(formRecord);
	});

	if(common.PAGE_LIST_URI === undefined) $('.btn-list').addClass('d-none');
});

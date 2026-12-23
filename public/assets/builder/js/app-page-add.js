'use strict';

// 등록 화면. 폼의 동작은 class/BuilderForm.js
$(function () {
	const form = document.querySelector('form.form-type-page[data-widget]');
	if(form === null) throw new Error(`form is not exist`);

	BuilderForm.of(form).openPage('create');
});

'use strict';

/**
 * widgets 로 놓은 화면(서버 BuilderWebBlockTrait::viewWidgets): 폼·상세 블록을 연다. 목록·검색 폼은 마운트만으로 시작한다.
 * 블록 하나가 실패해도 나머지는 연다
 */
$(function () {
	BuilderWidgets.instances.forEach((instance, id) => {
		try {
			if(instance instanceof BuilderForm && instance.config.FORM_MODE) instance.openPage(instance.config.FORM_MODE);
			else if(instance instanceof BuilderView && instance.config.VIEW_TYPE !== 'modal') instance.openPage();
		} catch (error) {
			console.error(`${id} :`, error);
		}
	});
});

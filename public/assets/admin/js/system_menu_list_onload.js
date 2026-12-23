$(function () {
    document.querySelector('[data-widget="menu-list-form"]').addEventListener('refreshPlugins', function (e) {
        setSelect2Readonly('#menu-list-form-class', true);
        setSelect2Readonly('#menu-list-form-method', true);

        if(Object.hasOwn(e.detail, 'record') && e.detail.record !== null) {
            if(parseInt(e.detail.record.is_sub_menu)) {
                setSelect2Readonly('#menu-list-form-class');
                setSelect2Readonly('#menu-list-form-method');
            }
        }
    });
});

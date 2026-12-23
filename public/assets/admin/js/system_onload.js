$(function () {
    if(document.querySelector('[data-widget="menu-list-form"]')) {
        document.querySelector('[data-widget="menu-list-form"]').addEventListener('applyFrmValues', function (e) {
            if(Object.hasOwn(e.detail, 'record') && e.detail.record !== null) {
                if(e.detail.record.class) {
                    const value = e.detail.record.class.toLowerCase();
                    const options = document.querySelectorAll("#menu-list-form-class option");
                    options.forEach(opt => {
                        if (value === opt.value) {
                            $('#menu-list-form-class').val(opt.value).trigger('change');
                        }
                    });
                }
            }
        });

        document.querySelector('[data-widget="menu-list-form"]').addEventListener('refreshPlugins', function (e) {
            setSelect2Readonly('#menu-list-form-class', true);
            setSelect2Readonly('#menu-list-form-method', true);

            if(Object.hasOwn(e.detail, 'record') && e.detail.record !== null) {
                const isSubMenu = parseInt(e.detail.record.is_sub_menu) === 1;
                if(e.detail.record.class && !isSubMenu) {
                    const url = getUrlWithIdentifiers(common.API_URI+'/options', {}, {
                        class: e.detail.record.class
                    });
                    reloadSelect2('#menu-list-form-method', url, [$('#menu-list-form-class').val()]);
                }else{
                    if(isSubMenu) {
                        setSelect2Readonly('#menu-list-form-class');
                        setSelect2Readonly('#menu-list-form-method');
                    }
                    resetSelect2('#menu-list-form-class', true);
                    resetSelect2('#menu-list-form-method', true);
                }
            }
        });
    }
});

$(function () {
    $('.datatables-records').DataTable().responsive.recalc()   // DOM 크기 변경 등에 맞춰 리스판시브 재계산
        .columns.adjust()      // 컬럼 폭도 다시 맞추고
        .draw(false);          // 페이징 유지;

    $('[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
        if($(this).parent('.nav-item').data('id')){
            $('.datatables-records').DataTable().responsive.recalc()   // DOM 크기 변경 등에 맞춰 리스판시브 재계산
                .columns.adjust()      // 컬럼 폭도 다시 맞추고
                .draw(false);          // 페이징 유지;
        }
    });

    $('.system-code-nav .nav-item').on('click', function(e) {
        if($(this).data('id')){
            common.API_PARAMS.big_cd = $(this).data('id');
            $('.datatables-records').DataTable().ajax.reload(null, false);
        }else{
            delete common.API_PARAMS.big_cd;
        }
    })

    // 대분류(소분류 000)
    const bigForm = BuilderWidgets.get('big-cd-form');
    if(bigForm === null) throw new Error(`big-cd-form is not exist`);

    onLoadedLayout(bigForm.form);
    preparePlugins(bigForm.form);
    bigForm.bindOffcanvas(document.querySelector('#offcanvasBigCd'));

    $('.add-big-cd').on('click', function (e) {
        bigForm.ready('create');
    })

    $('.edit-big-cd').on('click', function (e) {
        bigForm.ready('update');
        bigForm.fetch({
            'cmb_cd' : common.API_PARAMS.big_cd+'000'
        });
    })

    $('.delete-big-cd').on('click', function (e) {
        deleteData({'cmb_cd' : common.API_PARAMS.big_cd+'000'}, {
            callback: reload,
        });
    })

    bigForm.validate({
        side: true,
        onMessagePlaced: moveMessageOutOfInputGroup,
        onValid: () => bigForm.save({
            query: true,
            success: () => showAlert({
                type: 'success',
                title: 'Complete',
                text: bigForm.savedMessage,
                callback: reload,
            }),
            error: (jqXHR) => bigForm.markServerErrors(jqXHR),
        }),
    });
});

// 가입 승인 버튼 (list_user_approvals_config 의 onclick kind)
function approveSignup(element, params, list) {
    const ids = JSON.parse(element.getAttribute('data-identifiers'));

    Swal.fire({
        title: getLocale('Approve this signup?', common.LOCALE),
        text: getLocale('This member will be able to log in', common.LOCALE),
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: getLocale('Approve', common.LOCALE),
        cancelButtonText: getLocale('Cancel', common.LOCALE),
        customClass: {
            confirmButton: 'btn btn-primary me-3 waves-effect waves-light',
            cancelButton: 'btn btn-outline-secondary waves-effect',
        },
        buttonsStyling: false,
    }).then(function (result) {
        if(!result.isConfirmed) return;

        executeAjax({
            url: `${list.context.API_URI}/approve/${encodeURIComponent(ids.user_id)}`,
            method: 'patch',
            success: function (response) {
                // 머리글의 대기 수도 바뀌므로 화면을 새로 읽는다
                showAlert({
                    type: 'success',
                    text: response.msg,
                    callback: reload,
                });
            },
        });
    });
}

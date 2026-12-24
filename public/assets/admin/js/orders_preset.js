// 받는 사람으로 찾을 때 이름을 주소에 넣지 않는다. 주소는 웹 서버의 접근 로그와 요청 기록(tbl_rest_logs)에 남는다
$(document).on('preXhr.dt', function (event, settings, data) {
    const like = data.filters?.like ?? [];
    const name = like.find((item) => item.field === 'receiver_name')?.value ?? '';
    if(like.length) data.filters.like = like.filter((item) => item.field !== 'receiver_name');
    settings.ajax.headers = name === '' ? {} : { 'X-Order-Receiver': encodeURIComponent(String(name).trim().slice(0, 50)) };
});

// 주문 상세: 주문 줄, 상태를 바꾼 기록, 상태 바꾸기 버튼 (api/Orders 의 items·logs·moves). 글은 모두 textContent 로 넣는다
function createOrderNode(tag, text = '', className = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = className;
    return node;
}

appPlugins.view.items = function (element, items) {
    const columns = [['product_name', 'product'], ['option_name', 'option'], ['sku', 'sku'], ['unit_price', 'price'], ['quantity', 'quantity'], ['amount', 'amount']];
    const table = createOrderNode('table', '', 'table mb-0');
    const head = table.createTHead().insertRow();
    columns.forEach(([, label]) => {
        const cell = createOrderNode('th', common.ORDER[label]);
        cell.scope = 'col';
        head.append(cell);
    });
    const body = table.createTBody();
    items.forEach((item) => {
        const row = body.insertRow();
        columns.forEach(([field]) => { row.insertCell().textContent = item[field] || '-'; });
    });
    element.className = 'table-responsive w-100';
    element.replaceChildren(table);
};

appPlugins.view.logs = function (element, logs) {
    if(!logs.length) {
        element.textContent = common.ORDER.noLogs;
        return;
    }
    const list = createOrderNode('ol', '', 'list-unstyled mb-0');
    list.setAttribute('role', 'list');
    logs.forEach((log) => list.append(createOrderNode('li', `${log.created_dt} · ${log.text} · ${log.actor}`)));
    element.replaceChildren(list);
};

appPlugins.view.moves = function (element, moves, data, column, view) {
    if(!moves.length || !common.ORDER.canMove) {
        element.textContent = moves.length ? common.ORDER.noPermission : common.ORDER.noMoves;
        return;
    }
    element.className = 'd-flex flex-wrap gap-4';
    element.replaceChildren(...moves.map((move) => {
        const button = createOrderNode('button', move.text, `btn ${move.to === 'cancelled' ? 'btn-outline-danger' : 'btn-primary'}`);
        button.type = 'button';
        button.addEventListener('click', () => confirmOrderMove(view, data, move));
        return button;
    }));
};

function confirmOrderMove(view, data, move) {
    Swal.fire({
        title: move.text,
        text: move.confirm,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: move.text,
        cancelButtonText: common.ORDER.close,
        customClass: {
            confirmButton: 'btn btn-primary me-3 waves-effect waves-light',
            cancelButton: 'btn btn-outline-secondary waves-effect',
        },
        buttonsStyling: false,
    }).then(function (result) {
        if(!result.isConfirmed) return;

        executeAjax({
            url: `${view.context.API_URI}/move/${encodeURIComponent(data.order_id)}`,
            method: 'patch',
            // 화면이 본 상태를 함께 보낸다. 그 사이에 바뀌었으면 서버가 409 로 거절한다
            data: { from: data.status, to: move.to },
            success: (response) => showAlert({ type: 'success', text: response.msg, callback: reload }),
            error: (jqXHR) => showAlert({ type: 'warning', text: getAjaxErrorMessage(jqXHR), ...(jqXHR.status === 409 ? { callback: reload } : {}) }),
        });
    });
}

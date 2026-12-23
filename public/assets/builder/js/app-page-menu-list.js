/**
 * 메뉴 관리 페이지 스크립트
 */
function flatMenuList(container, depth = 1) {
    return Array.from(container.querySelectorAll(`.menu-item`))
        .map(el => ({
            depth:    parseInt(el.dataset.depth, 10),
            sort:     parseInt(el.dataset.srt, 10),
            title:    el.querySelector('.menu-title').textContent.trim(),
            // 아이콘 정보가 필요하면 아래처럼 추출 가능
            icon:     (() => {
                const i = el.querySelector('.menu-title i');
                return i ? Array.from(i.classList).sort().join(' ') : null;
            })(),
            parentId: (() => {
                return parseInt(el.dataset.depth, 10)===1?0:getIndexInParent(el.parentElement.closest('.menu-item'));
            })(),
        })).sort((a, b) => a.sort - b.sort);
}

// 폼 인스턴스(BuilderWidgets 마운트)가 준비된 뒤에 돈다
$(function() {
    // 메뉴 데이터 로드
    loadMenuData();

    // 이벤트 리스너 등록
    document.getElementById('addMenuBtn').addEventListener('click', handleAddMenu);
    document.getElementById('saveMenuBtn').addEventListener('click', handleSaveMenu);
    document.getElementById('resetMenuBtn').addEventListener('click', handleResetMenu);
    document.getElementById('refreshMenuBtn').addEventListener('click', () => {
        loadMenuData(true)
    });
    document.getElementById('saveCacheBtn').addEventListener('click', handleCacheMenu);
    document.getElementById('recalcBaseAuthBtn')?.addEventListener('click', handleRecalcBaseAuth);
    document.getElementById('syncFromConfigBtn')?.addEventListener('click', handleSyncFromConfig);
    document.getElementById('addMenuCodeBtn').addEventListener('click', handleAddMenuCode);
    document.getElementById('checkConfigBtn').addEventListener('click', handleCheckConfig);

    // 메뉴 데이터 로드 함수
    function loadMenuData(alert = false) {
        fetch(common.API_BASE_URI + 'menuList', {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...getApiAuthHeaders(),
            }
        })
            .then(response => response.json())
            .then(result => {
                if (result.code === 2001 && Array.isArray(result.data)) {
                    if(result.data.length > 0) {
                        renderMenuTree(result.data);
                        initializeSortable();
                    }else{
                        document.getElementById('checkConfigBtn').classList.add('d-none');
                    }
                } else {
                    console.error('메뉴 데이터 로드 실패:', result.msg);
                }

                if(alert) {
                    showAlert({
                        type: 'success',
                        title: 'Complete',
                        text: 'Your Data Is Refreshed',
                    })
                }
            })
            .then(() => {
                if(!deepEqual(flatMenuList(document.getElementById('menuCachedContainer')), flatMenuList(document.getElementById('menuDBContainer'))))
                    document.getElementById('notConfEqual').classList.remove('d-none');
            })
            .catch(error => {
                console.error('API 호출 중 오류 발생:', error);
            });
    }

    // 메뉴 트리 렌더링 함수
    function renderMenuTree(menuItems) {
        const container = document.getElementById('menuContainer');
        container.innerHTML = ''; // 컨테이너 초기화

        menuItems.forEach(item => {
            container.appendChild(createMenuItem(item, true));
        });

        const dbContainer = document.getElementById('menuDBContainer');
        dbContainer.innerHTML = ''; // 컨테이너 초기화

        menuItems.forEach(item => {
            dbContainer.appendChild(createMenuItem(item, false));
        });

        // 이벤트 리스너 등록
        attachEventListeners();
    }

    // 메뉴 아이템 생성 함수
    function createMenuItem(item, isButtons = true, isSubMenu = false) {
        const menuItem = document.createElement('div');
        menuItem.className = 'menu-item';
        menuItem.dataset.menuId = item.menu_id;
        menuItem.dataset.depth = item.depth;
        menuItem.dataset.srt = item.srt;
        menuItem.dataset.parentId = item.parent_id;
        menuItem.dataset.isUse = item.is_use;

        const header = document.createElement('div');
        header.className = 'menu-header';

        // 메뉴 제목 (아이콘 포함)
        const title = document.createElement('span');
        title.className = 'menu-title';

        if(isButtons) {
            const code = document.createElement('span');
            code.classList.add('badge', 'me-2');
            if (item.code) {
                code.classList.add('bg-gray');
                code.textContent = item.code;
            } else {
                code.classList.add('bg-danger');
                code.innerHTML = `<span class="d-none d-inline d-md-inline">${getLocale('MenuCode')}</span> ${getLocale('Unregistered')}`;
            }
            title.appendChild(code);
        }

        // 아이콘이 있는 경우에만 아이콘 추가
        if (item.icon) {
            const icon = document.createElement('i');
            icon.className = `icon-base ${item.icon} me-2`;
            title.appendChild(icon);
        }

        // 메뉴 제목 텍스트 추가
        title.appendChild(document.createTextNode(item.title));

        header.appendChild(title);

        if(isButtons) {
            // 메뉴 액션 버튼들
            const actions = document.createElement('div');
            actions.className = 'menu-actions';

            // 메뉴 정보 표시
            if ((item.class && item.method) || item.attr.href) {
                const badge = document.createElement('span');
                badge.classList.add('badge', 'me-2');
                if(item.class && item.method) {
                    badge.classList.add('bg-gray');
                    badge.textContent = `${item.class}/${item.method}`;
                }else{
                    badge.classList.add('bg-warning');
                    badge.textContent = `Redirect`;
                }
                actions.appendChild(badge);
            }

            if(!isSubMenu) {
                // 하위메뉴 추가 버튼
                const addSubmenuBtn = document.createElement('button');
                addSubmenuBtn.className = 'btn btn-sm btn-outline-primary add-submenu';
                addSubmenuBtn.textContent = getLocale('Add New SubMenu', common.LOCALE);
                actions.appendChild(addSubmenuBtn);
            }

            // 수정 버튼
            const editBtn = document.createElement('button');
            editBtn.className = 'btn btn-sm btn-outline-secondary edit-menu';
            editBtn.textContent = getLocale('Edit', common.LOCALE);
            actions.appendChild(editBtn);

            // 삭제 버튼
            const deleteBtn = document.createElement('button');
            deleteBtn.className = 'btn btn-sm btn-outline-danger delete-menu';
            deleteBtn.textContent = getLocale('Delete', common.LOCALE);
            actions.appendChild(deleteBtn);

            header.appendChild(actions);
        }

        menuItem.appendChild(header);

        // 하위메뉴 컨테이너
        const submenuContainer = document.createElement('div');
        submenuContainer.classList.add('menu-container', 'submenu-container');

        // 하위메뉴가 있는 경우 재귀적으로 추가
        if (item.sub_menu && item.sub_menu !== 'a:0:{}') {
            const subMenus = typeof item.sub_menu === 'string' ?
                JSON.parse(item.sub_menu.replace(/a:\d+:\{/g, '[').replace(/\}/g, ']')) :
                item.sub_menu;

            if (Array.isArray(subMenus)) {
                subMenus.forEach(subItem => {
                    submenuContainer.appendChild(createMenuItem(subItem, isButtons, true));
                });
            }
        }

        menuItem.appendChild(submenuContainer);
        return menuItem;
    }

    // Sortable 초기화 함수
    function initializeSortable() {
        const containers = document.querySelectorAll('.menu-container[data-sortable="1"]');
        containers.forEach(container => {
            new Sortable(container, {
                group: {
                    name: 'nested',
                    pull: true,
                    put: function(to, from, dragEl) {
                        // 최상위 컨테이너로는 항상 이동 가능
                        if (!to.el.closest('.menu-item')) return true;
                        return dragEl.querySelectorAll('.menu-item').length === 0;
                    }
                },
                animation: 150,
                fallbackOnBody: true,
                swapThreshold: 0.65,
                ghostClass: 'ghost',
                chosenClass: 'chosen',
                dragClass: 'drag',
                handle: '.menu-title',
                onStart: function(evt) {
                    const item = evt.item;
                    item.removeAttribute('data-depth');

                    if(!item.querySelectorAll('.menu-item').length) {
                        // 드래그 시작 시 depth 1인 메뉴 아이템의 submenu-container만 보이게 설정
                        document.querySelectorAll('[data-depth="1"]>.submenu-container').forEach(container => {
                            container.style.display = 'block';
                            container.style.minHeight = '2rem';
                        });
                    }
                },
                onEnd: function(evt) {
                    const item = evt.item;
                    const fromContainer = evt.from;
                    const toContainer = evt.to;
                    const fromDepth = parseInt(fromContainer.closest('.menu-item')?.dataset.depth || 0);
                    const toDepth = parseInt(toContainer.closest('.menu-item')?.dataset.depth || 0);

                    // 메뉴 아이템의 깊이 업데이트 (최대 depth 2)
                    const newDepth = Math.min(toDepth + 1, 2);
                    item.dataset.depth = newDepth;
                    item.dataset.parentId = toContainer.closest('.menu-item')?.dataset.menuId || '0';

                    // 부모-자식 관계 시각적 업데이트
                    updateMenuVisuals(item, newDepth);

                    // 모든 submenu-container의 표시 상태 업데이트
                    document.querySelectorAll('.menu-item').forEach(menuItem => {
                        const submenuContainer = menuItem.querySelector('.submenu-container');
                        if (submenuContainer) {
                            // 하위메뉴가 있는 경우에만 컨테이너 표시
                            submenuContainer.style.display =
                                submenuContainer.querySelector('.menu-item') ? 'block' : 'none';
                            // 하위메뉴가 없는 경우 minHeight 제거
                            if (!submenuContainer.querySelector('.menu-item')) {
                                submenuContainer.style.minHeight = '';
                            }
                        }
                    });

                    // 메뉴 순서 업데이트
                    updateMenuOrder();
                }
            });
        });
    }

    // 메뉴 시각적 요소 업데이트 함수
    function updateMenuVisuals(menuItem, depth) {
        // 깊이에 따른 스타일 클래스 업데이트
        menuItem.classList.remove('depth-1', 'depth-2', 'depth-3');
        menuItem.classList.add(`depth-${depth}`);

        // 하위메뉴 컨테이너 업데이트는 onEnd에서 처리
    }

    // 메뉴 순서 업데이트 함수
    function updateMenuOrder() {
        const menuItems = document.querySelectorAll('#menuContainer .menu-item');
        const menuOrder = Array.from(menuItems).map(item => ({
            menu_id: item.dataset.menuId,
            parent_id: item.dataset.parentId,
            depth: item.dataset.depth,
            srt: Array.from(item.parentElement.children).indexOf(item) + 1,
        }));

        // TODO: 서버에 순서 업데이트 요청 보내기
        console.log('Updated menu order:', menuOrder);

        executeAjax({
            url: common.API_URI + '/' + 'saveAll',
            method: 'post',
            data: JSON.stringify(menuOrder),
            dataType: 'json',
            success: function(response) {
                showAlert({
                    type: 'success',
                    title: 'Complete',
                    text: response.msg,
                    callback: reload,
                });
            },
        });
    }

    // 이벤트 리스너 등록 함수
    function attachEventListeners() {
        // 하위메뉴 추가 버튼
        document.querySelectorAll('.add-submenu').forEach(btn => {
            btn.addEventListener('click', handleAddSubmenu);
        });

        // 메뉴 수정 버튼
        document.querySelectorAll('.edit-menu').forEach(btn => {
            btn.addEventListener('click', handleEditMenu);
        });

        // 메뉴 삭제 버튼
        document.querySelectorAll('.delete-menu').forEach(btn => {
            btn.addEventListener('click', handleDeleteMenu);
        });
    }

    // 새 메뉴 추가 핸들러
    function handleAddMenu() {
        // TODO: 새 메뉴 추가 모달 표시
        console.log('Add new menu');
        $('[name="depth"]').val(1);
        $('[name="srt"]').val(document.querySelectorAll('#menuContainer .menu-item[data-depth="1"]').length+1);

        // 위에서 넣은 단계·순서를 칸 기본값으로 덮어쓰지 않도록 칸 설정을 넘기지 않는다
        form.ready('create', []);
    }

    // 하위메뉴 추가 핸들러
    function handleAddSubmenu(event) {
        const menuItem = event.target.closest('.menu-item');
        const subItems = menuItem.querySelectorAll('.submenu-container .menu-item').length;
        // TODO: 하위메뉴 추가 모달 표시
        console.log('Add submenu to:', menuItem.dataset.menuId);
        $('[name="parent_id"]').val(menuItem.dataset.menuId).trigger('change');
        $('[name="depth"]').val(2);
        $('[name="is_sub_menu"]').val(subItems>0);
        $('[name="srt"]').val(subItems+1);

        form.ready('create', []);
    }

    // 메뉴 수정 핸들러
    function handleEditMenu(event) {
        const menuItem = event.target.closest('.menu-item');
        // TODO: 메뉴 수정 모달 표시
        console.log('Edit menu:', menuItem.dataset.menuId);

        form.ready('update');
        form.fetch({
            'menu_id' : menuItem.dataset.menuId
        });
    }

    // 메뉴 삭제 핸들러
    function handleDeleteMenu(event) {
        const menuItem = event.target.closest('.menu-item');
        if (confirm('정말로 이 메뉴를 삭제하시겠습니까?')) {
            // TODO: 메뉴 삭제 API 호출
            console.log('Delete menu:', menuItem.dataset.menuId);

            deleteData({
                menu_id: menuItem.dataset.menuId
            })
        }
    }

    // 메뉴 저장 핸들러
    function handleSaveMenu() {
        // TODO: 전체 메뉴 구조 저장 API 호출
        console.log('Save menu structure');

        updateMenuOrder();
    }

    function handleResetMenu() {
        executeAjax({
            url: common.API_URI + '/' + 'reset',
            method: 'post',
            success: function(response) {
                showAlert({
                    type: 'success',
                    title: 'Complete',
                    text: response.msg,
                    callback: reload,
                });
            },
        });
    }

    function handleCacheMenu() {
        // TODO: 전체 메뉴 구조 캐싱 API 호출
        console.log('Caching menu structure');

        executeAjax({
            url: common.API_URI + '/' + 'caching',
            success: function(response) {
                showAlert({
                    type: 'success',
                    title: 'Complete',
                    text: response.msg,
                    callback: reload,
                });
            },
        });
    }

    // nav 설정에 있는데 DB 에 없는 메뉴를 가져옴 (있는 메뉴는 그대로)
    function handleSyncFromConfig() {
        executeAjax({
            url: common.API_URI + '/syncFromConfig',
            method: 'post',
            success: function(response) {
                const added = Array.isArray(response.data) ? response.data : [];
                const box = document.createElement('div');
                if(added.length) {
                    added.forEach((title) => {
                        const line = document.createElement('div');
                        line.textContent = String(title);
                        box.appendChild(line);
                    });
                }else{
                    box.textContent = getLocale('No changes', common.LOCALE);
                }
                showAlert({
                    type: 'success',
                    title: 'Complete',
                    html: box.innerHTML,
                    callback: added.length ? reload : null,
                });
            },
        });
    }

    // 메뉴 기본 권한을 지금 설정으로 다시 계산 (바뀐 메뉴와 전후 값을 보여 줌)
    function handleRecalcBaseAuth() {
        executeAjax({
            url: common.API_URI + '/recalcBaseAuth',
            method: 'post',
            success: function(response) {
                const changed = Array.isArray(response.data) ? response.data : [];
                // 메뉴 이름은 텍스트 노드로 넣는다 (html 로 해석되지 않게)
                const box = document.createElement('div');
                if(changed.length) {
                    changed.forEach((item) => {
                        const line = document.createElement('div');
                        line.textContent = `${item.title} : ${item.before} → ${item.after}`;
                        box.appendChild(line);
                    });
                }else{
                    box.textContent = getLocale('No changes', common.LOCALE);
                }
                showAlert({
                    type: 'success',
                    title: 'Complete',
                    html: box.innerHTML,
                });
            },
        });
    }

    function handleAddMenuCode() {
        // TODO: 전체 메뉴 구조 캐싱 API 호출
        console.log('Caching menu structure');

        executeAjax({
            url: common.API_URI + '/' + 'generateMenuCode',
            method: 'post',
            success: function(response) {
                showAlert({
                    type: 'success',
                    title: 'Complete',
                    text: response.msg,
                    callback: reload,
                });
            },
        });
    }

    function handleCheckConfig() {
        const wrap = document.querySelectorAll('.menu-check-wrapper [class^="col-md-"]');
        if(document.querySelectorAll('.menu-check-wrapper .col-md-4').length) {
            document.getElementById('checkConfigBtn').textContent = getLocale('Show Config', common.LOCALE);
            wrap.forEach(function (el) {
                if(el.querySelector('#menuConfContainer')) el.classList.add('d-none');
                el.classList.replace('col-md-4', 'col-md-6');
            });
        }else{
            document.getElementById('checkConfigBtn').textContent = getLocale('Hide Config', common.LOCALE);
            wrap.forEach(function (el) {
                el.classList.remove('d-none');
                el.classList.replace('col-md-6', 'col-md-4');
            });
        }
    }

    // offcanvas
    const form = BuilderWidgets.get('menu-list-form');
    if(form === null) throw new Error(`menu-list-form is not exist`);
    form.prepare();
    form.bindOffcanvas(document.querySelector('#offcanvasRecord'));

    form.validate({
        // 칸 검사는 서버가 한다
        fields: null,
        side: true,
        onMessagePlaced: moveMessageOutOfInputGroup,
        onValid: () => form.save({
            query: true,
            success: () => {
                showAlert({
                    type: 'success',
                    title: 'Complete',
                    text: form.savedMessage,
                    callback: loadMenuData,
                    params: [false]
                });
                updateFormLifeCycle('transFrmValues', form.form);
            },
            error: (jqXHR) => form.markServerErrors(jqXHR),
        }),
    });
});

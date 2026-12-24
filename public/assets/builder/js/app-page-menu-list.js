/**
 * 메뉴 관리 블록(block.menu-list): 저장된 메뉴 트리, 순서·캐시·설정 비교 버튼, 옆 폼.
 * 뷰는 layout/block_menu_list.php. 버튼은 [data-menu-action], 트리는 [data-menu-tree] 로 이 요소 안에서만 찾는다.
 *
 * 설정(common.WIDGETS[id]): form = 옆 폼 widget id
 */
class BuilderMenuList {
    constructor(element, id, config) {
        this.element = element;
        this.id = id;
        this.config = config;
        /** API_URI·API_PARAMS 등 (BuilderWidgets.context) */
        this.context = BuilderWidgets.context(id);
        /** 옆 폼(BuilderForm) */
        this.form = null;
        this.sortables = [];
        /** 이 블록이 건 이벤트와 조회. destroy() 가 한 번에 끊는다 */
        this.listeners = new AbortController();
        this.actions = {
            add: () => this.addMenu(),
            addSub: (menuItem) => this.addSubMenu(menuItem),
            edit: (menuItem) => this.editMenu(menuItem),
            delete: (menuItem) => this.deleteMenu(menuItem),
            save: () => this.saveOrder(),
            refresh: () => this.load(true),
            reset: () => this.request('reset', 'post'),
            cache: () => this.request('caching', 'get'),
            addCode: () => this.request('generateMenuCode', 'post'),
            recalcBaseAuth: () => this.recalcBaseAuth(),
            syncFromConfig: () => this.syncFromConfig(),
            toggleConfig: () => this.toggleConfig(),
        };
    }

    init() {
        this.prepareForm();
        this.element.addEventListener('click', (event) => {
            const button = event.target.closest('[data-menu-action]');
            if(button) this.actions[button.dataset.menuAction]?.(button.closest('.menu-item'));
        }, { signal: this.listeners.signal });
        this.load();
    }

    /** 옆 폼은 자기 인스턴스가 따로 정리한다 (BuilderWidgets.unmount) */
    destroy() {
        this.listeners.abort();
        this.sortables.forEach((sortable) => sortable.destroy());
        this.sortables = [];
    }

    get isDestroyed() {
        return this.listeners.signal.aborted;
    }

    /** edit(고치는 트리)·config(nav 설정)·cached(캐시)·db(저장된 메뉴) */
    tree(name) {
        return this.element.querySelector(`[data-menu-tree="${name}"]`);
    }

    button(name) {
        return this.element.querySelector(`[data-menu-action="${name}"]`);
    }

    /* 조회·트리 그리기 */

    load(alert = false) {
        // 저장 알림을 닫을 때 부르는데 그 사이 블록이 지워졌을 수 있다
        if(this.isDestroyed) return;
        fetch(this.context.API_URI, {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...getApiAuthHeaders(),
            },
            signal: this.listeners.signal,
        })
            .then(response => response.json())
            .then(result => {
                if (result.code === 2001 && Array.isArray(result.data)) {
                    if(result.data.length > 0) {
                        this.renderTrees(result.data);
                        this.initSortable();
                    }else{
                        this.button('toggleConfig').classList.add('d-none');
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

                if(!deepEqual(this.flatten(this.tree('cached')), this.flatten(this.tree('db'))))
                    this.element.querySelector('[data-menu-diff]').classList.remove('d-none');
            })
            .catch(error => {
                if(!this.isDestroyed) console.error('API 호출 중 오류 발생:', error);
            });
    }

    /** 캐시와 DB 를 견줄 모양 */
    flatten(container) {
        return Array.from(container.querySelectorAll('.menu-item'))
            .map(el => ({
                depth:    parseInt(el.dataset.depth, 10),
                sort:     parseInt(el.dataset.srt, 10),
                title:    el.querySelector('.menu-title').textContent.trim(),
                icon:     (() => {
                    const i = el.querySelector('.menu-title i');
                    return i ? Array.from(i.classList).sort().join(' ') : null;
                })(),
                parentId: parseInt(el.dataset.depth, 10)===1?0:getIndexInParent(el.parentElement.closest('.menu-item')),
            })).sort((a, b) => a.sort - b.sort);
    }

    renderTrees(menuItems) {
        this.tree('edit').replaceChildren(...menuItems.map(item => this.createItem(item, true)));
        this.tree('db').replaceChildren(...menuItems.map(item => this.createItem(item, false)));
    }

    createItem(item, isButtons = true, isSubMenu = false) {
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

        if (item.icon) {
            const icon = document.createElement('i');
            icon.className = `icon-base ${item.icon} me-2`;
            title.appendChild(icon);
        }

        title.appendChild(document.createTextNode(item.title));
        header.appendChild(title);

        if(isButtons) {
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

            if(!isSubMenu) actions.appendChild(this.createButton('addSub', 'btn-outline-primary add-submenu', 'Add New SubMenu'));
            actions.appendChild(this.createButton('edit', 'btn-outline-secondary edit-menu', 'Edit'));
            actions.appendChild(this.createButton('delete', 'btn-outline-danger delete-menu', 'Delete'));

            header.appendChild(actions);
        }

        menuItem.appendChild(header);

        const submenuContainer = document.createElement('div');
        submenuContainer.classList.add('menu-container', 'submenu-container');

        // 하위메뉴가 있는 경우 재귀적으로 추가
        if (item.sub_menu && item.sub_menu !== 'a:0:{}') {
            const subMenus = typeof item.sub_menu === 'string' ?
                JSON.parse(item.sub_menu.replace(/a:\d+:\{/g, '[').replace(/\}/g, ']')) :
                item.sub_menu;

            if (Array.isArray(subMenus)) {
                subMenus.forEach(subItem => {
                    submenuContainer.appendChild(this.createItem(subItem, isButtons, true));
                });
            }
        }

        menuItem.appendChild(submenuContainer);
        return menuItem;
    }

    createButton(action, classes, label) {
        const button = document.createElement('button');
        button.className = `btn btn-sm ${classes}`;
        button.dataset.menuAction = action;
        button.textContent = getLocale(label, common.LOCALE);
        return button;
    }

    /* 끌어서 순서 바꾸기 */

    /** 트리 요소는 다시 조회해도 그대로라 한 번만 건다 */
    initSortable() {
        if(this.sortables.length) return;
        this.sortables = Array.from(this.element.querySelectorAll('.menu-container[data-sortable="1"]')).map(container => new Sortable(container, {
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
            onStart: (evt) => {
                const item = evt.item;
                item.removeAttribute('data-depth');

                if(!item.querySelectorAll('.menu-item').length) {
                    // 드래그 시작 시 depth 1인 메뉴 아이템의 submenu-container만 보이게 설정
                    this.element.querySelectorAll('[data-depth="1"]>.submenu-container').forEach(container => {
                        container.style.display = 'block';
                        container.style.minHeight = '2rem';
                    });
                }
            },
            onEnd: (evt) => {
                const item = evt.item;
                const parentItem = evt.to.closest('.menu-item');

                // 메뉴 아이템의 깊이 업데이트 (최대 depth 2)
                const newDepth = Math.min(parseInt(parentItem?.dataset.depth || 0) + 1, 2);
                item.dataset.depth = newDepth;
                item.dataset.parentId = parentItem?.dataset.menuId || '0';
                item.classList.remove('depth-1', 'depth-2', 'depth-3');
                item.classList.add(`depth-${newDepth}`);

                // 하위메뉴가 있는 경우에만 컨테이너 표시
                this.element.querySelectorAll('.menu-item').forEach(menuItem => {
                    const submenuContainer = menuItem.querySelector('.submenu-container');
                    if (submenuContainer) {
                        submenuContainer.style.display =
                            submenuContainer.querySelector('.menu-item') ? 'block' : 'none';
                        if (!submenuContainer.querySelector('.menu-item')) {
                            submenuContainer.style.minHeight = '';
                        }
                    }
                });

                this.saveOrder();
            }
        }));
    }

    saveOrder() {
        const menuOrder = Array.from(this.tree('edit').querySelectorAll('.menu-item')).map(item => ({
            menu_id: item.dataset.menuId,
            parent_id: item.dataset.parentId,
            depth: item.dataset.depth,
            srt: Array.from(item.parentElement.children).indexOf(item) + 1,
        }));

        this.request('saveAll', 'post', { data: JSON.stringify(menuOrder), dataType: 'json' });
    }

    /* 버튼 */

    /** API 를 부르고 문구를 보인 뒤 화면을 새로 연다 (옆 메뉴도 바뀌므로 화면 전체) */
    request(path, method, options = {}) {
        executeAjax({
            url: this.context.API_URI + '/' + path,
            method: method,
            ...options,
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

    /** 바뀐 것을 줄마다 보여 준다. 메뉴 이름은 텍스트 노드로 넣는다 (html 로 해석되지 않게) */
    showLines(lines, callback) {
        const box = document.createElement('div');
        if(lines.length) {
            lines.forEach((text) => {
                const line = document.createElement('div');
                line.textContent = text;
                box.appendChild(line);
            });
        }else{
            box.textContent = getLocale('No changes', common.LOCALE);
        }
        showAlert({
            type: 'success',
            title: 'Complete',
            html: box.innerHTML,
            ...callback,
        });
    }

    /** nav 설정에 있는데 DB 에 없는 메뉴를 가져옴 (있는 메뉴는 그대로) */
    syncFromConfig() {
        executeAjax({
            url: this.context.API_URI + '/syncFromConfig',
            method: 'post',
            success: (response) => {
                const added = Array.isArray(response.data) ? response.data : [];
                this.showLines(added.map(String), { callback: added.length ? reload : null });
            },
        });
    }

    /** 메뉴 기본 권한을 지금 설정으로 다시 계산 (바뀐 메뉴와 전후 값을 보여 줌) */
    recalcBaseAuth() {
        executeAjax({
            url: this.context.API_URI + '/recalcBaseAuth',
            method: 'post',
            success: (response) => {
                const changed = Array.isArray(response.data) ? response.data : [];
                this.showLines(changed.map((item) => `${item.title} : ${item.before} → ${item.after}`));
            },
        });
    }

    /** 설정 트리를 보이거나 숨긴다 */
    toggleConfig() {
        const wrap = this.element.querySelectorAll('.menu-check-wrapper [class^="col-md-"]');
        const isShown = this.element.querySelectorAll('.menu-check-wrapper .col-md-4').length > 0;
        this.button('toggleConfig').textContent = getLocale(isShown ? 'Show Config' : 'Hide Config', common.LOCALE);
        wrap.forEach((el) => {
            if(isShown) {
                if(el.contains(this.tree('config'))) el.classList.add('d-none');
                el.classList.replace('col-md-4', 'col-md-6');
            }else{
                el.classList.remove('d-none');
                el.classList.replace('col-md-6', 'col-md-4');
            }
        });
    }

    /* 옆 폼 */

    prepareForm() {
        const element = this.element.querySelector(`[data-widget="${this.config.form}"]`);
        if(element === null) throw new Error(`${this.config.form} is not exist`);

        const form = this.form = BuilderWidgets.mountElement(element);
        form.prepare();
        form.bindOffcanvas();

        // 하위 메뉴가 있는 메뉴는 주소(class·method)를 갖지 않는다
        form.form.addEventListener('refreshPlugins', (event) => {
            const isParent = parseInt(event.detail.record?.is_sub_menu) > 0;
            ['class', 'method'].forEach((field) => this.field(field).classList.toggle('readonly', isParent));
        }, { signal: this.listeners.signal });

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
                        callback: () => this.load(),
                    });
                    updateFormLifeCycle('transFrmValues', form.form);
                },
                error: (jqXHR) => form.markServerErrors(jqXHR),
            }),
        });
    }

    field(name) {
        return this.form.form.querySelector(`[name="${name}"]`);
    }

    addMenu() {
        this.field('depth').value = 1;
        this.field('srt').value = this.tree('edit').querySelectorAll('.menu-item[data-depth="1"]').length+1;

        // 위에서 넣은 단계·순서를 칸 기본값으로 덮어쓰지 않도록 칸 설정을 넘기지 않는다
        this.form.ready('create', []);
    }

    addSubMenu(menuItem) {
        const subItems = menuItem.querySelectorAll('.submenu-container .menu-item').length;
        $(this.field('parent_id')).val(menuItem.dataset.menuId).trigger('change');
        this.field('depth').value = 2;
        this.field('is_sub_menu').value = subItems>0;
        this.field('srt').value = subItems+1;

        this.form.ready('create', []);
    }

    editMenu(menuItem) {
        this.form.ready('update');
        this.form.fetch({
            'menu_id' : menuItem.dataset.menuId
        });
    }

    deleteMenu(menuItem) {
        if (confirm('정말로 이 메뉴를 삭제하시겠습니까?')) {
            deleteData({
                menu_id: menuItem.dataset.menuId
            }, {}, this.context);
        }
    }
}

BuilderWidgets.register('block.menu-list', (element, id, config) => new BuilderMenuList(element, id, config));

/**
 * 다른 화면의 블록을 받아 끼우고 떼는 일 (서버 BuilderWebFragmentTrait, docs/builder/components.md 7-2).
 *
 *   const data = await BuilderFragment.load('companies/list', { layout: 'modal', mode: 'pick', number: 1 });
 *   const root = BuilderFragment.insert(document.body, data);   // HTML·설정을 넣는다
 *   BuilderFragment.mount(root);                                // 인스턴스를 만들고 폼·상세를 연다
 *   BuilderFragment.remove(root);                               // 인스턴스·이벤트·설정·요소를 지운다
 *
 * 응답 HTML 은 template 으로 넣어 스크립트가 실행되지 않는다. 필요한 js·css 는 이 사이트의 public/assets 아래 파일만 싣는다.
 */
const BuilderFragment = {
    /** 싣는 중이거나 실은 자원 {경로: Promise} */
    assets: new Map(),

    /** source 는 '{class}/{method}' 또는 '{class}/{method}/{widget id}'. 틀리면 null */
    getUrl(source) {
        if(typeof source !== 'string' || !/^[A-Za-z][A-Za-z0-9_]*\/[A-Za-z][A-Za-z0-9_]*(\/[a-z0-9][a-z0-9-]*)?$/.test(source)) return null;
        const [name, method, widget] = source.split('/');
        return [common.BASE_URI.replace(/\/+$/, ''), name, 'fragment', method, ...(widget ? [widget] : [])].join('/');
    },

    /** 블록을 받고 필요한 자원까지 싣는다. 실패하면 문구가 든 Error */
    async load(source, { layout = 'fragment', mode = '', key = '', number = 0 } = {}) {
        const url = this.getUrl(source);
        if(!url) throw new Error(`BuilderFragment : invalid source '${source}'`);

        let data;
        try {
            data = await $.ajax({
                url,
                dataType: 'json',
                data: { layout, ...(mode && { mode }), ...(key !== '' && key !== null && { key }), ...(number && { m: number }) },
            });
        } catch (jqXHR) {
            // 로그인 화면으로 옮겨진 응답 등 JSON 이 아닌 것도 여기로 온다
            throw new Error(getAjaxErrorMessage(jqXHR));
        }
        await this.loadAssets(data.assets);
        return data;
    },

    /** 이 사이트의 public/assets 아래 .js·.css 면 경로, 아니면 null */
    getAssetPath(url) {
        let parsed, base;
        try {
            base = new URL('public/assets/', common.HOST_URI);
            parsed = new URL(url, base);
        } catch (error) {
            return null;
        }
        // URL 이 ../ 를 푼 뒤에 본다. %2e·%2f 처럼 서버가 다시 풀 글자는 받지 않는다
        const path = parsed.pathname.replace(/\/{2,}/g, '/');
        if(parsed.origin !== location.origin || base.origin !== location.origin || path.includes('%') || path.includes('\\')) return null;
        return path.startsWith(base.pathname) && /\.(js|css)$/.test(path) ? path : null;
    },

    /** 아직 없는 자원만 싣는다. 함께 요청하되 스크립트는 적힌 차례로 실행된다 (async = false) */
    async loadAssets(urls) {
        const paths = (urls ?? []).map((url) => {
            const path = this.getAssetPath(url);
            if(!path) throw new Error(`BuilderFragment : asset is not allowed '${url}'`);
            return path;
        });
        await Promise.all(paths.map((path) => {
            if(!this.assets.has(path)) this.assets.set(path, this.isLoaded(path) ? Promise.resolve() : this.loadAsset(path));
            return this.assets.get(path).catch((error) => {
                // 다음에 다시 싣는다
                this.assets.delete(path);
                throw error;
            });
        }));
    },

    isLoaded(path) {
        return [...document.querySelectorAll('script[src], link[rel="stylesheet"][href]')].some((node) => {
            const url = new URL(node.src || node.href, location.href);
            return url.origin === location.origin && url.pathname.replace(/\/{2,}/g, '/') === path;
        });
    },

    loadAsset(path) {
        return new Promise((resolve, reject) => {
            const isScript = path.endsWith('.js');
            const node = document.createElement(isScript ? 'script' : 'link');
            if(isScript) {
                node.async = false;
                node.src = path;
            }else{
                node.rel = 'stylesheet';
                node.href = path;
            }
            node.onload = () => resolve();
            node.onerror = () => {
                node.remove();
                reject(new Error(getLocale('Request Failed', common.LOCALE)));
            };
            document.head.append(node);
        });
    },

    /** 설정과 HTML 을 넣고 넣은 요소를 돌려준다. 아직 인스턴스는 없다 */
    insert(parent, data) {
        const taken = Object.keys(data.widgets).find((id) => Object.hasOwn(common.WIDGETS ?? {}, id));
        if(taken) throw new Error(`BuilderFragment : widget '${taken}' is already on the screen`);
        // PHP 의 빈 배열
        if(!common.WIDGETS || Array.isArray(common.WIDGETS)) common.WIDGETS = {};
        Object.assign(common.WIDGETS, data.widgets);

        const template = document.createElement('template');
        template.innerHTML = data.html;
        template.content.querySelectorAll('script').forEach((node) => node.remove());
        let root = template.content.firstElementChild;
        if(template.content.childElementCount !== 1) {
            root = document.createElement('div');
            root.append(template.content);
        }
        root.fragmentWidgets = Object.keys(data.widgets);
        parent.append(root);
        return root;
    },

    /** 넣은 요소의 블록을 만들고 연다. 표의 폭을 재므로 요소가 보이는 상태에서 부른다 */
    mount(root) {
        bindFormEvents(root);
        const failed = BuilderWidgets.mount(root);
        BuilderWidgets.elements(root).forEach((element) => BuilderWidgets.open(element.dataset.widget));
        // 여는 쪽이 알리고 닫는다 (BuilderModal.show)
        if(failed.length) throw new Error(`BuilderFragment : failed to mount ${failed.join(', ')}`);
    },

    remove(root) {
        BuilderWidgets.unmount(root);
        (root.fragmentWidgets ?? []).forEach((id) => {
            BuilderWidgets.contexts.delete(id);
            delete common.WIDGETS[id];
        });
        root.remove();
    },
};

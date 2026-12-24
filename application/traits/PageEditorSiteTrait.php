<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once APPPATH.'libraries/Site_draft.php';

/**
 * 사이트 공통 모양의 편집 화면 /admin/pageEditor?class=_site (controllers/admin/PageEditor.php, docs/builder/v6-visual-builder.md 9장 V7b).
 * 틀과 스크립트는 화면 편집과 같고, 초안은 /api/siteDrafts, 다른 부분은 js/editor/EditorSite.js 에 있다
 */
trait PageEditorSiteTrait
{
    /**
     * 메뉴와 바닥글 칸의 입력. 정의(block.site-menu·block.footer)의 controls 에 적으면 화면에 넣는 블록이 되므로 여기에 둔다.
     * 모양은 controls 와 같다 (config/extra/builder/schemas/controls.php)
     */
    private static array $siteControls = ['menu' => [], 'footer' => ['inputs' => ['html' => 'rich_text']]];

    private function viewSite(): void
    {
        $text = $this->lang->line('editor');
        $pages = $this->getPreviewPages();
        $this->viewEditorFrame([
            'api' => base_url('api/siteDrafts'),
            'pages' => $pages,
            'fields' => ['theme' => THEME_TOKENS, 'nav' => $this->getSiteFields()],
        ] + $pages[0], ['EditorSite'], ['screenTitle' => $text['site']['title'], 'screenPath' => '', 'previewPages' => $pages]);
    }

    /** 미리보기로 볼 수 있는 화면 ['class/method']. 번호가 있어야 열리는 화면은 뺀다. 첫 페이지가 맨 앞이다 */
    private function findPreviewScreens(): array
    {
        $names = array_values(array_filter(array_keys($this->screens), function (string $screen): bool { return !$this->needsKey(...array_merge(explode('/', $screen), [$this->screens[$screen]])); }));
        return array_values(array_unique(array_merge(array_intersect(['home/index'], $names), $names)));
    }

    /** 미리보기로 볼 페이지 [{class, method, isPublic, title}]. 제목에 편집기의 문구를 쓰므로 언어 파일을 읽은 뒤에 부른다 */
    private function getPreviewPages(): array
    {
        return array_map(function (string $screen): array {
            [$class, $method] = explode('/', $screen);
            return ['class' => $class, 'method' => $method, 'isPublic' => ($this->screens[$screen]['access'] ?? null) === 'public', 'title' => $this->getScreenTitle($screen).' ('.$this->getScreenPath($screen).')'];
        }, $this->findPreviewScreens());
    }

    /** 메뉴와 바닥글의 칸 ['menu' => {props, labels, controls}, 'footer' => …]. 목록 항목은 이름(site_link) 대신 그 정의를 넣는다 */
    private function getSiteFields(): array
    {
        $files = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs(self::PLATFORM));
        $labels = $this->getBlockLabels();
        $definitions = array_merge(...array_column($files, 'definitions'));
        $fields = [];
        foreach (SITE_BLOCKS as $id => $name) {
            $props = array_map(function (array $schema) use ($definitions): array {
                if(is_string($schema['items'] ?? null)) $schema['items'] = $definitions[$schema['items']] ?? [];
                return $schema;
            }, $files[$name]['props'] ?? []);
            $fields[$id] = ['props' => $props, 'labels' => (object)($labels[$name]['props'] ?? []), 'controls' => (object)self::$siteControls[$id]];
        }
        return $fields;
    }
}

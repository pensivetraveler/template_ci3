<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Page_draft.php';
require_once APPPATH.'libraries/Page_publish.php';
require_once APPPATH.'libraries/Site_draft.php';

/**
 * ?draft={번호}: 화면과 fragment 를 저장한 초안으로 그린다 (controllers/web/Common.php, docs/builder/v6-visual-builder.md 3-3).
 *
 * - 초안은 믿지 않는 자료다. route 설정을 읽은 직후 seo·sections·widgets 만 바꿔 끼우고, 그 뒤는 파일 화면과 같은 코드가 그린다
 * - 볼 수 없는 까닭(권한·닫힌 편집기·없는 번호·다른 화면)은 모두 같은 404. 파일 값으로 대신 그리지 않는다
 * - 편집자가 아니라 그 화면의 방문자가 볼 것만 그린다. 그릴 수 없는 블록은 빼지 않고 자리 표시(data-draft-notice)를 낸다
 * - ?site_draft={번호} 는 파일의 화면을 사이트 공통 모양의 초안(Site_draft: 토큰, 위 메뉴·바닥글)으로 그린다. 규칙은 같고, 둘을 함께 적으면 404.
 *   두 초안은 표의 자리(class)가 달라 번호를 바꿔 열 수 없다. 초안의 토큰·메뉴는 이 요청의 설정에만 들어가고 파일이나 캐시에 남지 않는다
 * - draft 가 없는 요청은 초안 표를 읽지 않는다. 고객사 단계(PAGE_EDITOR=publish)면 게시 표에서 연 화면의 마지막 행 하나만 읽어 파일 값 위에 덮는다
 *   (applyPublished). 그 밖에는 이 trait 의 함수가 모두 바탕 함수를 부르기만 한다
 */
trait BuilderWebDraftTrait
{
    /** 지금 그리는 초안의 번호. 초안이 아니면 null */
    private ?int $draftId = null;

    /** 사이트 공통 모양의 초안으로 그리는지 */
    private bool $isSiteDraft = false;

    /** 블록을 뺀 까닭 (skipBlock) */
    private string $skipReason = '';

    protected function setRouteConfig(): void
    {
        parent::setRouteConfig();
        // 첫 주소(/)는 쿼리를 그대로 붙여 첫 화면으로 옮긴다
        $ids = array_filter(['draft' => $this->input->get('draft'), 'site_draft' => $this->input->get('site_draft')], function ($id): bool { return $id !== null; });
        if($this->router->class === 'common') return;
        if(count($ids)) $this->applyDraft($ids);
        elseif(page_editor_mode() === 'publish') $this->applyPublished();
    }

    /**
     * 고객사가 게시한 값을 이 요청의 설정에 덮는다 (libraries/Page_publish.php, docs/builder/resources.md 8장). 화면과 fragment 가 함께 지난다.
     * 표가 없거나(migration 전) 읽을 수 없으면 파일 값으로 그린다. 값마다의 검사는 층(Resource_loader::applyOverrides)이 한다
     */
    private function applyPublished(): void
    {
        if(empty($this->routeConfig)) return;
        $class = $this->resourceLoader->routeKey($this->router->class);
        $method = $this->blockScreenMethod();
        if(!is_array($this->routeConfig['methods'][$method]['widgets'] ?? null)) return;

        $this->load->model('Model_Page_Publish');
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        try {
            $row = $this->Model_Page_Publish->findLatest(['platform' => 'web', 'class' => $class, 'method' => $method]);
        } catch (RuntimeException $e) {
            // 까닭은 CI 가 쿼리와 함께 로그에 적었다
            $row = null;
        } finally {
            $this->db->db_debug = $debug;
        }
        $overrides = $row ? Page_publish::decode($row->doc) : [];
        if($overrides === null) log_message('error', "published row {$row->publish_id} of '{$class}/{$method}' cannot be read - the file is shown");
        if(!$overrides) return;

        // lock 처럼 뜻한 것도 버린 값이고 방문자 요청마다 지난다. 알리는 것은 편집기와 module/cli page_overrides 다
        $this->resourceLoader->applyOverrides('web', new Page_publish($class, $method, $overrides), 'debug');
        $this->routeConfig['methods'][$method]['widgets'] = $this->config->item('route_config')[$class]['methods'][$method]['widgets'];
    }

    /** @param array $ids 요청 값 ['draft' | 'site_draft' => 번호] */
    private function applyDraft(array $ids): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');

        // 거부하는 순서와 상관없이 답이 같다. 권한을 먼저 보아 나머지는 편집자에게만 조회한다
        if(empty($this->routeConfig)) $this->denyUnknownScreen();
        $class = $this->resourceLoader->routeKey($this->router->class);
        $method = $this->blockScreenMethod();
        $this->isSiteDraft = isset($ids['site_draft']);
        if(!($this->isSiteDraft ? $this->canEditSite() : $this->canEditPage('web', $class, $method)) || count($ids) > 1) $this->denyUnknownScreen();
        $id = current($ids);
        // 편집기로 열 수 있는 화면만 (초안 API 와 같음)
        $config = $this->routeConfig['methods'][$method] ?? null;
        if(!is_array($config) || !is_array($config['widgets'] ?? null) || !$this->canEditScreen($config)) $this->denyUnknownScreen();
        if(!is_string($id) || !preg_match('/^[1-9][0-9]{0,9}$/D', $id)) $this->denyUnknownScreen();

        $this->load->model('Model_Page_Draft');
        if($this->isSiteDraft) {
            $screen = $this->applySiteDraft((int)$id) ? Page_draft::fromMethod($config) : null;
        }else{
            $row = $this->Model_Page_Draft->findDraft((int)$id, 'web', $class, $method);
            $screen = $row ? $this->readPageDraft($row, $config) : null;
        }
        if($screen === null) $this->denyUnknownScreen();

        $this->draftId = (int)$id;
        $screen['widgets'] = array_values(array_filter($screen['widgets'], 'is_array'));
        $issues = Page_draft::check($screen, $this->config->config, 'web', $class, $method);

        // 개발 환경의 설정 검사 표시도 초안을 본다. 이 요청 안에서만 바뀐다
        $routes = $this->config->item('route_config');
        $routes[$class]['methods'][$method] = array_merge($routes[$class]['methods'][$method], $screen);
        $this->config->set_item('route_config', $routes);

        $screen['widgets'] = $this->markDraftWidgets($screen, $issues);
        $this->routeConfig['methods'][$method] = array_merge($config, $screen);
        // 클래스 주소를 기준 메서드로 옮기면 draft 가 떨어져 파일 화면이 나온다 → 그 자리에서 그린다
        $this->routeConfig['properties']['noIndex'] = false;
    }

    /** 저장된 초안의 화면. 고객사 단계에서는 저장한 뒤에 배포된 파일이 보이도록 고친 값만 꺼내 지금 파일에 덮는다. 읽을 수 없으면 null */
    private function readPageDraft(object $row, array $config): ?array
    {
        if(page_editor_mode() !== 'publish') return Page_draft::decode($row->doc);
        $overrides = Page_publish::decodeDraft($row->doc);
        return $overrides === null ? null : Page_publish::merge(Page_draft::fromMethod($config), $overrides, new Resource_checker(null, null, 'web'));
    }

    /** 사이트 초안을 이 요청의 설정에 넣는다. 그 뒤는 파일의 값과 같은 코드가 다시 확인하며 그린다. 없는 번호면 false */
    private function applySiteDraft(int $id): bool
    {
        $row = $this->Model_Page_Draft->findDraft($id, ...array_values(Site_draft::PLACE));
        $file = Site_draft::fromParts(Site_draft::readParts($this->resourceLoader, $this->config->config));
        $site = $row ? Site_draft::decode($row->doc, $file) : null;
        if($site === null) return false;
        foreach ($site as $key => $value) $this->config->set_item("web_{$key}_config", $value);
        return true;
    }

    /** 그대로 그릴 수 없는 블록에 까닭(notice)을 적는다. 자리(구역·폭)는 남긴다 */
    private function markDraftWidgets(array $screen, array $issues): array
    {
        $errors = [];
        foreach ($issues as $issue) {
            if($issue['level'] !== 'error' || !preg_match('/^widgets\[(\d+)\]\.?(.*)$/sD', $issue['path'], $m)) continue;
            $errors[(int)$m[1]] = $errors[(int)$m[1]] ?? ltrim("{$m[2]}: {$issue['message']}", ': ');
        }

        $sections = get_widget_sections($screen['sections']);
        $used = [];
        foreach ($screen['widgets'] as $index => $widget) {
            unset($widget['notice']);
            $notice = null;
            if(isset($errors[$index])) $notice = ['error', $errors[$index]];
            // 목록·폼·달력 등은 브라우저가 편집자의 로그인으로 자료를 읽는다. 방문자가 볼 것과 다르므로 그리지 않는다
            elseif(!in_array($this->getBlockDefinition($widget['component'] ?? '')['kind'] ?? '', ['static', 'trigger'], true)) $notice = ['data', ''];

            $id = $widget['id'] ?? '';
            if(!$this->isWidgetId($id) || isset($used[$id])) {
                $id = "unusable-{$index}";
                $notice = $notice ?? ['error', 'id'];
            }
            $used[$id] = true;
            if(get_widget_section_id($widget, $sections) === null) {
                unset($widget['section']);
                $notice = $notice ?? ['error', 'section'];
            }
            if($notice !== null) $widget = ['id' => $id, 'component' => '', 'notice' => $notice] + array_intersect_key($widget, ['section' => 1, 'colspan' => 1, 'hide' => 1]);
            $screen['widgets'][$index] = $widget;
        }
        return $screen['widgets'];
    }

    /** 블록이 없는 초안도 빈 화면이다. 파일의 화면은 블록이 없으면 widgets 를 쓰지 않는 화면으로 본다 */
    protected function hasWidgets(): bool
    {
        return $this->draftId !== null || parent::hasWidgets();
    }

    protected function skipBlock(string $reason): ?array
    {
        $this->skipReason = $reason;
        return parent::skipBlock($reason);
    }

    protected function resolveBlock(array $widget): ?array
    {
        if($this->draftId === null) return parent::resolveBlock($widget);

        $notice = $widget['notice'] ?? null;
        if($notice === null) {
            $this->skipReason = '';
            $block = $this->runDraftBlock(function () use ($widget): ?array { return parent::resolveBlock($widget); });
            if($block !== null) return $block;
            $notice = $this->skipReason === '' ? ['hidden', ''] : ['error', $this->skipReason];
        }
        return ['notice' => $notice, 'data' => []] + $this->makeScreenBlock($widget['id'], '', 'static', []);
    }

    protected function renderBlock(array $block): string
    {
        if($this->draftId === null) return parent::renderBlock($block);

        if(isset($block['notice'])) return $this->renderDraftNotice(...$block['notice']);
        $this->skipReason = '';
        $html = $this->runDraftBlock(function () use ($block): string { return parent::renderBlock($block); });
        if($html === null) return $this->renderDraftNotice('error', $this->skipReason);
        // 보이는 것이 없으면 편집 화면에서 고를 자리도 없다
        return trim(strip_tags($html, '<img><hr><input><iframe><video>')) === '' ? $this->renderDraftNotice('empty', '') : $html;
    }

    /** 자리 표시. $type: error 틀린 블록 | data 방문자의 권한으로 읽는 블록 | hidden 방문자 모두에게 보이지는 않는 블록 | empty 보일 것이 없는 블록 */
    private function renderDraftNotice(string $type, string $detail): string
    {
        $text = lang("Draft block {$type}").($detail === '' ? '' : " ({$detail})");
        return '<div class="card"><div class="card-body text-center text-body-secondary" data-draft-notice="'.$type.'">'.html_escape($text).'</div></div>';
    }

    /** 블록 하나의 오류(예외·PHP 경고·DB 오류)가 화면 전체를 멈추지 않게 한다. 실패하면 null 이고 내용은 로그에만 남긴다 */
    private function runDraftBlock(callable $run)
    {
        $level = ob_get_level();
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        set_error_handler(function ($severity, $message, $file, $line) {
            if(!($severity & error_reporting() & ~(E_DEPRECATED | E_USER_DEPRECATED))) return true;
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            return $run();
        } catch (Throwable $e) {
            while (ob_get_level() > $level) ob_end_clean();
            $this->load->clear_vars();
            $this->skipReason = 'failed to draw - see the log';
            log_message('error', "draft {$this->draftId} of '{$this->router->class}/{$this->router->method}' : ".$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
            return null;
        } finally {
            restore_error_handler();
            $this->db->db_debug = $debug;
        }
    }

    /**
     * 이 화면을 여는 방문자의 등급. 초안에 놓은 버튼·링크가 이들 모두에게 열리는 화면을 가리킬 때만 그린다.
     * 비로그인은 null, 회원 화면은 등급을 정할 수 없어 ''(회원이면 여는 것만)
     */
    private function getDraftViewers(): array
    {
        if(is_array($this->access)) return $this->access ?: [''];
        return [$this->access === 'member' ? '' : null];
    }
}

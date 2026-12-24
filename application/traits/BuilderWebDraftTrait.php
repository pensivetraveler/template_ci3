<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Page_draft.php';

/**
 * ?draft={번호}: 화면과 fragment 를 저장한 초안으로 그린다 (controllers/web/Common.php, docs/builder/v6-visual-builder.md 3-3).
 *
 * - 초안은 믿지 않는 자료다. route 설정을 읽은 직후 seo·sections·widgets 만 바꿔 끼우고, 그 뒤는 파일 화면과 같은 코드가 그린다
 * - 볼 수 없는 까닭(권한·닫힌 편집기·없는 번호·다른 화면)은 모두 같은 404. 파일 값으로 대신 그리지 않는다
 * - 편집자가 아니라 그 화면의 방문자가 볼 것만 그린다. 그릴 수 없는 블록은 빼지 않고 자리 표시(data-draft-notice)를 낸다
 * - draft 가 없는 요청은 초안 표를 읽지 않고 이 trait 의 함수는 모두 바탕 함수를 부르기만 한다
 */
trait BuilderWebDraftTrait
{
    /** 지금 그리는 초안의 번호. 초안이 아니면 null */
    private ?int $draftId = null;

    /** 블록을 뺀 까닭 (skipBlock) */
    private string $skipReason = '';

    protected function setRouteConfig(): void
    {
        parent::setRouteConfig();
        // 첫 주소(/)는 쿼리를 그대로 붙여 첫 화면으로 옮긴다
        if($this->input->get('draft') !== null && $this->router->class !== 'common') $this->applyDraft($this->input->get('draft'));
    }

    /** @param mixed $id 요청 값 */
    private function applyDraft($id): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');

        // 거부하는 순서와 상관없이 답이 같다. 권한을 먼저 보아 나머지는 편집자에게만 조회한다
        if(empty($this->routeConfig)) $this->denyUnknownScreen();
        $class = $this->resourceLoader->routeKey($this->router->class);
        $method = $this->blockScreenMethod();
        if(!$this->canEditPage('web', $class, $method)) $this->denyUnknownScreen();
        // 편집기로 열 수 있는 화면만 (초안 API 와 같음)
        $config = $this->routeConfig['methods'][$method] ?? null;
        if(!is_array($config) || !is_array($config['widgets'] ?? null)) $this->denyUnknownScreen();
        if(!is_string($id) || !preg_match('/^[1-9][0-9]{0,9}$/D', $id)) $this->denyUnknownScreen();

        $this->load->model('Model_Page_Draft');
        $row = $this->Model_Page_Draft->findDraft((int)$id, 'web', $class, $method);
        $screen = $row ? Page_draft::decode($row->doc) : null;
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

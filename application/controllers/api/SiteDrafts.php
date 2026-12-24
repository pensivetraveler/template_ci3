<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/PageDrafts.php';
require_once APPPATH.'libraries/Site_draft.php';

/**
 * 사이트 공통 모양(토큰, 위 메뉴·바닥글)의 초안. 하나뿐이라 주소에 화면을 적지 않는다 (빌더-232, docs/builder/v6-visual-builder.md 9장 V7b).
 * 요청과 답은 화면 초안(PageDrafts)과 같고 screen 이 {theme, nav} 다. 값으로 적히지 않아 고칠 수 없는 설정은 screen 에 없고
 * readonly 에 {problems: 까닭, value: 지금 값} 으로 온다
 */
class SiteDrafts extends PageDrafts
{
    protected const APPLY_TYPE = 'site';

    /** 설정이 적힌 자리 (Site_draft::readParts) */
    private array $parts = [];

    protected function canEditRequest(): bool
    {
        return $this->canEditSite();
    }

    protected function screenKey(): array
    {
        return Site_draft::PLACE;
    }

    /** 고칠 수 있는 설정의 파일 값 */
    protected function getScreenConfig(array $key): array
    {
        $this->parts = Site_draft::readParts($this->resourceLoader, $this->config->config);
        return Site_draft::fromParts($this->parts);
    }

    protected function readScreen(array $screen, array $key, array $config): array
    {
        $errors = Site_draft::refuse($screen, $config);
        if(count($errors)) $this->refuse($errors);
        $screen = Site_draft::clean($screen);
        return [$screen, Site_draft::check($screen, $config, $this->config->config)];
    }

    protected function encodeScreen(array $screen): string
    {
        return Site_draft::encode($screen);
    }

    protected function getFileHash(array $config): string
    {
        return Page_draft::hashValue($config);
    }

    protected function readFile(array $config): array
    {
        return $config;
    }

    protected function readDraft(array $config, object $row): ?array
    {
        return Site_draft::decode($row->doc, $config);
    }

    /** 대비 경고는 고치기 전에도 알 수 있게 열 때부터 보낸다 */
    protected function describeScreen(array $config, ?object $row, array $warnings): ?array
    {
        $screen = $row ? $this->readDraft($config, $row) : $this->readFile($config);
        if($screen === null) return null;
        $readonly = array_filter($this->parts, function (array $part): bool { return count($part['problems']) > 0; });
        return [
            'screen' => (object)Site_draft::keepObjects($screen),
            'readonly' => (object)array_map(function (array $part): array { return ['problems' => $part['problems'], 'value' => $part['value']]; }, $readonly),
            'warnings' => $this->pickIssues(Site_draft::check($screen, $config, $this->config->config), 'warning'),
        ];
    }
}

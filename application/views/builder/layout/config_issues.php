<?php
/**
 * 개발 환경 화면 설정 검사 결과 (MY_Builder_WEB::checkScreenConfig, Resource_checker). 운영에서는 그리지 않는다.
 * 값은 설정에서 온 문자열이므로 모두 html_escape. 전체 검사: php index.php module/cli resource_check {flag}
 */
if(ENVIRONMENT !== 'development' || empty($configIssues)) return;
$errorCount = count(array_filter($configIssues, function ($issue) { return $issue['level'] === 'error'; }));
$shown = array_slice($configIssues, 0, 20);
?>
<div class="alert <?=$errorCount ? 'alert-danger' : 'alert-warning'?> mb-6" role="alert" data-config-issues="<?=count($configIssues)?>">
    <h6 class="alert-heading mb-2">Builder config check: <?=$errorCount?> errors, <?=count($configIssues) - $errorCount?> warnings (development only)</h6>
    <ul class="mb-0 small">
        <?php foreach ($shown as $issue): ?>
        <li><strong><?=html_escape($issue['level'])?></strong> <code><?=html_escape($issue['config'].($issue['path'] !== '' ? ' '.$issue['path'] : ''))?></code> <?=html_escape($issue['message'])?></li>
        <?php endforeach; ?>
        <?php if(count($configIssues) > count($shown)): ?>
        <li>… <?=count($configIssues) - count($shown)?> more — <code>php index.php module/cli resource_check <?=html_escape($this->flag ?? '')?></code></li>
        <?php endif; ?>
    </ul>
</div>

<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** PHP 오류. CI 가 display_errors 를 켠 환경(개발)에서만 부른다. 이 틀에는 관리자의 오류 창이 없어 그 자리에 바로 적는다 */
if(ENVIRONMENT !== 'development') return;
?>
<pre class="alert alert-danger"><?=html_escape("{$severity}: {$message}\n{$filepath}:{$line}")?></pre>

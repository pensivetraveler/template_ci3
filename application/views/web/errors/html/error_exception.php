<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 잡지 않은 예외. error_php.php 와 같다 */
if(ENVIRONMENT !== 'development') return;
?>
<pre class="alert alert-danger"><?=html_escape(get_class($exception).": {$message}\n".$exception->getFile().':'.$exception->getLine()."\n".$exception->getTraceAsString())?></pre>

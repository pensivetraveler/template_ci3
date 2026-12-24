<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 다른 인증 화면으로 가는 링크. $links: [문구 이름(member.*) => 주소] */
if(empty($links)) return;
$items = [];
foreach ($links as $name => $url) $items[] = '<a href="'.html_escape($url).'">'.lang("member.{$name}").'</a>';
?>
	<p class="mt-6 mb-0 text-center"><?=implode(' · ', $items)?></p>

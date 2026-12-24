<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="row g-6 mb-6">
	<nav aria-label="breadcrumb">
		<ol class="breadcrumb breadcrumb-custom-icon"><?=get_breadcrumbs($titleList)?></ol>
	</nav>
</div>
<div class="card">
	<div class="card-body">
		<p class="mb-2"><?=html_escape(lang('order.no_tables'))?></p>
		<p class="mb-0"><code>docs/migrations/2026-12-25-order-tables.sql</code></p>
	</div>
</div>

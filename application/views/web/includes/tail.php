<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** 사용자 페이지의 끝. 화면 스크립트는 그것을 쓰는 블록이 있을 때만 붙는다 (Common::needsBuilderScripts) */
$assets = base_url('public/assets/');
?>
<?php if($hasBuilderScripts ?? false): ?>
<?php builder_view('builder/includes/modal_append'); ?>
<?php foreach ([
	'vendor/libs/perfect-scrollbar/perfect-scrollbar', 'vendor/libs/cleavejs/cleave', 'vendor/libs/cleavejs/cleave-phone', 'vendor/libs/cleavejs/cleave-phone.kr',
	'vendor/libs/flatpickr/flatpickr', 'vendor/libs/flatpickr-month-select/index', 'vendor/libs/bootstrap-select/bootstrap-select', 'vendor/libs/moment/moment',
	'vendor/libs/sweetalert2/sweetalert2', 'vendor/libs/sortablejs/sortable',
	'js/app-page-ajax', 'js/app-page-form', 'js/app-page-form-event', 'js/app-page-validators', 'js/app-page-event', 'js/app-page-common',
	'js/class/BuilderWidgets', 'js/class/BuilderForm', 'js/class/BuilderList', 'js/class/BuilderView', 'js/class/BuilderFragment', 'js/class/BuilderModal',
] as $path): ?>
<script src="<?=$assets?>builder/<?=$path?>.js"></script>
<?php endforeach; ?>
<?php endif; ?>
<?php if(!empty($addJS['tail'])) add_javascript($addJS['tail']); ?>
<?php if($hasBuilderScripts ?? false): ?>
<script src="<?=$assets?>builder/js/app-page-onload.js"></script>
<?php endif; ?>
</body>
</html>

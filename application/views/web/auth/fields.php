<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 인증 폼의 칸. API 가 검사하는 설정(web_form_config 의 form_*_config)을 그대로 그린다 → 설정에 칸을 더하면 화면과 검사에 함께 생긴다.
 * $values 를 주면 칸을 그 값으로 채운다(내 정보). 비밀번호 칸은 채우지 않는다.
 * 여기서 그리는 종류: text·email·tel·password·date·number·checkbox. 오류 문구는 auth.js 가 {id}-error 에 넣는다
 */
foreach ($fields as $item):
	$field = $item['field'];
	$id = 'auth-'.$field;
	$subtype = $item['form_attributes']['text_type'] ?? '';
	$type = $subtype === 'email' ? 'email' : ($item['type'] ?? 'text');
	if(!in_array($type, ['text', 'email', 'tel', 'password', 'date', 'number', 'checkbox'], true)) $type = 'text';
	$hint = (string)($item['form_text'] ?? '');
	// form_text 묶음에 없는 문구는 적은 그대로 (lang() 은 못 찾으면 찾던 이름을 돌려준다)
	if($hint !== '' && lang('form_text.'.$hint) !== 'form_text.'.$hint) $hint = lang('form_text.'.$hint);
	$attributes = array_filter([
		'type' => $type, 'name' => $field, 'id' => $id,
		'autocomplete' => $item['attributes']['autocomplete'] ?? '',
		'autocapitalize' => $item['attributes']['autocapitalize'] ?? '',
		'aria-describedby' => trim(($hint === '' ? '' : $id.'-hint ').$id.'-error'),
	], 'strlen');
	if(in_array('required', explode('|', $item['rules'] ?? ''), true)) $attributes['required'] = 'required';
	$isCheckbox = $type === 'checkbox';
	if(!$isCheckbox && $type !== 'password' && isset($values[$field])) $attributes['value'] = html_escape((string)$values[$field]);
	if($isCheckbox) $attributes['value'] = 'Y';
	$input = '<input class="'.($isCheckbox ? 'form-check-input' : 'form-control').'"'._stringify_attributes($attributes).'>';
	$label = html_escape(lang($item['label'] ?? $field));
?>
	<div class="mb-4<?=$isCheckbox ? ' form-check' : ''?>">
<?php if($isCheckbox): ?>
		<?=$input?>
		<label class="form-check-label" for="<?=$id?>"><?=$label?></label>
<?php else: ?>
		<label class="form-label" for="<?=$id?>"><?=$label?></label>
		<?=$input?>
<?php endif; ?>
<?php if($hint !== ''): ?>
		<div class="form-text" id="<?=$id?>-hint"><?=html_escape($hint)?></div>
<?php endif; ?>
		<div class="invalid-feedback" id="<?=$id?>-error"></div>
	</div>
<?php endforeach; ?>

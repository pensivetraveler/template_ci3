<?php
$config['web_form_config_loaded'] = true;

$config['form_login_config'] = [
	[
		'field' => 'id',
		'label' => 'lang:user.id',
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'text',
		'icon' => 'ri-user-line',
		'attributes' => [
			'autocapitalize' => 'none',
			'autocomplete' => 'username',
			'placeholder' => 'Enter The User ID',
		],
	],
	[
		'field' => 'password',
		'label' => 'lang:user.password',
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'password',
		'attributes' => [
			'autocomplete' => 'current-password',
			'placeholder' => 'Password Dots',
		],
	],
];

// 아이디·비밀번호 찾기(views/web/auth/find.php, /api/auth/findId·findPassword). 결과가 이메일로만 가므로 이메일 칸은 꼭 있어야 한다.
// 여기 적은 id·email·name·tel 이 모두 맞는 회원에게만 보낸다. 다른 이름의 칸은 견주지 않는다 (docs/builder/api-hooks.md 8-6)
$config['form_find_id_config'] = [
	[
		'field' => 'email',
		'label' => 'lang:user.email',
		'rules' => 'trim|required|valid_email',
		'category' => 'base',
		'type' => 'email',
		'icon' => 'ri-font-family',
		'attributes' => [
			'autocapitalize' => 'none',
			'autocomplete' => 'email',
			'placeholder' => 'Enter The User Email',
		],
	],
	[
		'field' => 'tel',
		'label' => 'lang:user.tel',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'category' => 'base',
		'type' => 'tel',
		'subtype' => 'cleave-hp',
		'icon' => null,
		'form_text' => '',
		'attributes' => ['autocomplete' => 'tel'],
		'default' => '',
		'list' => true,
		'list_attributes' => [],
	],
	[
		'field' => 'name',
		'label' => 'lang:user.name',
		'rules' => 'trim|required',
		'category' => 'base',
		'type' => 'text',
		'icon' => 'ri-user-line',
		'attributes' => [
			'autocomplete' => 'name',
		],
	],
];

// 비밀번호에는 trim 을 쓰지 않는다: 검사만 다듬은 값으로 하고 저장은 보낸 그대로라, 앞뒤 공백이 든 비밀번호가 저장된다. 공백은 strong_password 가 거부한다
$config['form_reset_password_config'] = [
	[
		'field' => 'password',
		'label' => 'lang:member.new_password',
		'rules' => 'required|min_length[4]|max_length[15]|strong_password',
		'category' => 'base',
		'type' => 'password',
		'icon' => 'ri-lock-password-line',
		'form_text' => 'Please enter 4 to 15 characters, including letters and numbers',
		'attributes' => [
			'autocomplete' => 'new-password',
			'placeholder' => 'Password Dots',
		],
	],
	[
		'field' => 'password_confirm',
		'label' => 'lang:user.password_confirm',
		'rules' => 'required|password_matches[password]',
		'category' => 'base',
		'type' => 'password',
		'icon' => 'ri-lock-password-fill',
		'attributes' => [
			'autocomplete' => 'new-password',
			'placeholder' => 'Password Dots',
		],
	],
];

$config['form_find_password_config'] = [
	[
		'field' => 'id',
		'label' => 'lang:user.id',
		'rules' => 'trim|required',
		'category' => 'base',
		'icon' => 'ri-font-family',
		'attributes' => [
			'autocapitalize' => 'none',
			'autocomplete' => 'username',
			'placeholder' => 'Enter The User ID',
		],
	],
	[
		'field' => 'email',
		'label' => 'lang:user.email',
		'rules' => 'trim|required|valid_email',
		'category' => 'base',
		'type' => 'email',
		'icon' => 'ri-font-family',
		'attributes' => [
			'autocapitalize' => 'none',
			'autocomplete' => 'email',
			'placeholder' => 'Enter The User Email',
		],
	],
	[
		'field' => 'tel',
		'label' => 'lang:user.tel',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'category' => 'base',
		'type' => 'tel',
		'subtype' => 'cleave-hp',
		'icon' => null,
		'form_text' => '',
		'attributes' => ['autocomplete' => 'tel'],
		'default' => '',
		'list' => true,
		'list_attributes' => [],
	],
];

$config['form_password_check_config'] = [
	[
		'field' => 'password',
		'label' => 'lang:user.password',
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'password',
		'attributes' => [
			'autocomplete' => 'new-password',
			'placeholder' => 'Password Dots',
		],
	],
];

// 가입 화면(views/web/auth/signup.php)과 /api/auth/signup 의 검사가 함께 쓴다. 칸을 더하는 법: docs/builder/api-hooks.md 8-4
// max_length 는 표의 칸 길이다. 없으면 넘친 글자가 잘려 저장되어 가입한 아이디로 로그인할 수 없다
$config['form_signup_config'] = [
	[
		'field' => 'id',
		'label' => 'lang:user.id',
		'rules' => 'trim|required|min_length[4]|max_length[20]|is_unique[user.id.user_id]',
		'form' => true,
		'errors' => [],
		'category' => 'custom',
		'type' => 'text',
		'subtype' => 'unique',
		'icon' => 'ri-user-line',
		'form_text' => 'Please enter at least 4 characters',
		'attributes' => [
			'autocapitalize' => 'none',
			'autocomplete' => 'username',
			'placeholder' => 'Enter The User ID',
		],
		'form_attributes' => [
			'editable' => false,
			'with_btn' => true,
			'btn_type' => 'dup_check',
			'btn_params' => '{"key":"id", "title":"아이디"}',
			'text_type' => 'eng|num',
		],
		'list' => true,
	],
	[
		'field' => 'password',
		'label' => 'lang:user.password',
		'rules' => 'required|min_length[4]|max_length[15]|strong_password',
		'form' => true,
		'errors' => [],
		'category' => 'group',
		'type' => 'password',
		'icon' => 'svg:ri-lock-password-line',
		'form_text' => 'Please enter 4 to 15 characters, including letters and numbers',
		'attributes' => [
			'autocomplete' => 'new-password',
			'placeholder' => 'Password Dots',
		],
		'form_attributes' => [
			'detect_changed' => true,
		],
		'group' => 'user_password',
		'group_attributes' => [
			'envelope_name' => false,
			'label' => 'lang:user.password',
			'form_text' => '',
			'type' => 'new_password',
			'key' => 'password',
		],
		'list' => false,
	],
	[
		'field' => 'password_confirm',
		'label' => 'lang:user.password_confirm',
		'rules' => 'required|password_matches[password]',
		'form' => true,
		'errors' => [],
		'category' => 'group',
		'type' => 'password',
		'subtype' => 'password_confirm',
		'icon' => 'svg:ri-lock-password-fill',
		'form_text' => 'Please Repeat The Password',
		'attributes' => [
			'autocomplete' => 'new-password',
			'placeholder' => 'Password Dots',
		],
		'form_attributes' => [
			'detect_changed' => true,
		],
		'group' => 'user_password',
		'group_attributes' => [
			'key' => 'password_confirm',
		],
		'list' => false,
	],
	[
		'field' => 'name',
		'label' => 'lang:user.name',
		'rules' => 'trim|required|max_length[30]',
		'form' => true,
		'attributes' => ['autocomplete' => 'name'],
		'list' => true,
	],
	[
		'field' => 'email',
		'label' => 'lang:user.email',
		'rules' => 'trim|required|max_length[100]|valid_email|is_unique[user.email.user_id]',
		'form' => true,
		'category' => 'custom',
		'type' => 'text',
		'subtype' => 'unique',
		'icon' => 'ri-font-family',
		'attributes' => [
			'autocomplete' => 'email',
			'placeholder' => 'Enter The User Email',
		],
		'form_attributes' => [
			'editable' => false,
			'with_btn' => true,
			'btn_type' => 'dup_check',
			'btn_params' => '{"key":"email", "title":"이메일"}',
			'text_type' => 'email',
		],
		'list' => true,
	],
	[
		'field' => 'tel',
		'label' => 'lang:user.tel',
		'form' => true,
		'rules' => 'trim|required|max_length[20]',
		'errors' => [],
		'type' => 'tel',
		'subtype' => 'cleave-hp',
		'icon' => null,
		'form_text' => '',
		'attributes' => ['autocomplete' => 'tel'],
		'default' => '',
		'list' => true,
		'list_attributes' => [],
	],
];

$config['form_works_config'] = [
	[
		'field' => 'article_id',
		'label' => 'lang:article.article_id',
		'form' => true,
		'rules' => 'trim|required_mod[update]',
		'type' => 'hidden',
		'subtype' => 'identifier',
		'list' => false,
	],
	[
		'field' => 'board_id',
		'label' => 'lang:board.board_id',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'hidden',
		'default' => 3,
		'list' => false,
	],
	[
		'field' => 'open_yn',
		'label' => 'lang:article.open_yn',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'hidden',
		'default' => 'N',
		'list' => false,
	],
	[
		'field' => 'subject',
		'label' => 'lang:article.subject',
		'form' => true,
		'rules' => 'trim|required|max_length[300]',
		'errors' => [],
		'type' => 'text',
		'attributes' => [],
		'list' => true,
	],
	[
		'field' => 'content',
		'label' => 'lang:article.content',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'textarea',
		'attributes' => [],
		'list' => false,
	],
	[
		'field' => 'thumbnail',
		'label' => 'lang:epmagazine.thumbnail',
		'form' => true,
		'rules' => 'trim|dropzone_required',
		'errors' => [],
		'category' => 'custom',
		'type' => 'file',
		'subtype' => 'dropzone-full',
		'icon' => 'ri-file-image-line',
		'form_text' => [
			'line' => 'Drop files here or click to upload',
			'replace' => 'IMG',
			'icon' => 'ri-file-image-fill',
			'icon_size' => 16,
		],
		'attributes' => [
			'max' => 1,
			'accept' => 'image/jpeg,image/png',
			'multiple' => 'false',
		],
		'form_attributes' => [
			'with_list' => true,
			'list_delete' => 'thumbnail',
		],
		'list' => true,
		'list_attributes' => [
		]
	],
];

$config['form_notices_config'] = [
	[
		'field' => 'article_id',
		'label' => 'lang:article.article_id',
		'form' => true,
		'rules' => 'trim|required_mod[update]',
		'type' => 'hidden',
		'subtype' => 'identifier',
		'list' => false,
	],
	[
		'field' => 'board_id',
		'label' => 'lang:board.board_id',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'hidden',
		'default' => 3,
		'list' => false,
	],
	[
		'field' => 'open_yn',
		'label' => 'lang:article.open_yn',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'hidden',
		'default' => 'Y',
		'list' => false,
	],
	[
		'field' => 'subject',
		'label' => 'lang:article.subject',
		'form' => true,
		'rules' => 'trim|required|max_length[300]',
		'errors' => [],
		'type' => 'text',
		'attributes' => [],
		'list' => true,
	],
	[
		'field' => 'content',
		'label' => 'lang:article.content',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'textarea',
		'attributes' => [],
		'list' => false,
	],
	[
		'field' => 'uploads',
		'label' => 'lang:article.uploads',
		'form' => true,
		'rules' => 'trim',
		'errors' => [],
		'category' => 'base',
		'type' => 'file',
		'icon' => 'ri-file-image-line',
		'attributes' => [
			'accept' => 'image/jpeg,image/png',
		],
		'form_text' => [
			'line' => 'Upload File Only',
			'replace' => 'IMG',
			'icon' => 'ri-file-image-fill',
			'icon_size' => 16,
		],
		'form_attributes' => [
			'with_list' => true,
			'list_sorter' => true,
			'list_delete' => 'attachment',
		],
		'list' => false,
	],
];

$config['form_inquiries_config'] = [
	[
		'field' => 'article_id',
		'label' => 'lang:article.article_id',
		'form' => true,
		'rules' => 'trim|required_mod[update]',
		'type' => 'hidden',
		'subtype' => 'identifier',
		'list' => false,
	],
	[
		'field' => 'board_id',
		'label' => 'lang:board.board_id',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'hidden',
		'default' => 2,
		'list' => false,
	],
	[
		'field' => 'open_yn',
		'label' => 'lang:article.open_yn',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'hidden',
		'default' => 'Y',
		'list' => false,
	],
	[
		'field' => 'subject',
		'label' => 'lang:article.subject',
		'form' => true,
		'rules' => 'trim|required|max_length[300]',
		'errors' => [],
		'type' => 'text',
		'attributes' => [],
		'list' => true,
	],
	[
		'field' => 'content',
		'label' => 'lang:article.content',
		'form' => true,
		'rules' => 'trim|required',
		'errors' => [],
		'type' => 'textarea',
		'attributes' => [],
		'list' => false,
	],
];

// 내 정보 화면(views/web/myinfo/index.php)에서 회원이 고칠 수 있는 칸. 화면과 /api/auth/profile 이 함께 쓰고, 여기 없는 칸은 보내도 저장하지 않는다.
// 등급·아이디·이메일·비밀번호·승인 같은 칸은 적어도 빠진다(filter_auth_form). 칸을 더하는 법: docs/builder/api-hooks.md 8-5
$config['form_myinfo_config'] = [
	[
		'field' => 'name',
		'label' => 'lang:user.name',
		'rules' => 'trim|required|max_length[30]',
		'form' => true,
		'attributes' => ['autocomplete' => 'name'],
	],
	[
		'field' => 'tel',
		'label' => 'lang:user.tel',
		'rules' => 'trim|required|max_length[20]',
		'form' => true,
		'type' => 'tel',
		'attributes' => ['autocomplete' => 'tel'],
	],
];

// 탈퇴 (/api/auth/withdraw)
$config['form_withdraw_config'] = [
	[
		'field' => 'current_password',
		'label' => 'lang:member.current_password',
		'rules' => 'required',
		'type' => 'password',
		'attributes' => ['autocomplete' => 'current-password'],
	],
];

// 비밀번호 변경 (/api/auth/changePassword). 새 비밀번호의 규칙은 재설정과 같은 것을 쓴다
$config['form_change_password_config'] = array_merge($config['form_withdraw_config'], $config['form_reset_password_config']);

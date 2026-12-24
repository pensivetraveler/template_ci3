<?php
// 로그인·가입·로그아웃 화면 (views/web/auth, views/web/myinfo)
$lang['member'] = [
    'login' => '로그인',
    'signup' => '회원가입',
    'signup_submit' => '가입하기',
    'logout' => '로그아웃',
    'no_account' => '아직 회원이 아니신가요?',
    'has_account' => '이미 회원이신가요?',
    'signup_done' => '가입했습니다. 로그인해 주세요.',
    'logout_confirm' => '로그아웃할까요?',
    'myinfo' => '내 정보',
    'save' => '저장',
    'saved' => '저장했습니다.',
    'change_password' => '비밀번호 변경',
    'change_password_note' => '비밀번호를 바꾸면 다른 기기에서는 로그아웃됩니다.',
    'password_changed' => '비밀번호를 바꿨습니다. 다른 기기에서는 새 비밀번호로 다시 로그인해 주세요.',
    'current_password' => '현재 비밀번호',
    'new_password' => '새 비밀번호',
    'wrong_password' => '현재 비밀번호가 맞지 않습니다.',
    'withdraw' => '회원 탈퇴',
    'withdraw_confirm' => '탈퇴하면 이 계정으로 다시 로그인할 수 없습니다. 계속하려면 비밀번호를 입력해 주세요.',
    'withdraw_done' => '탈퇴했습니다. 이용해 주셔서 감사합니다.',
    'admin_withdraw' => '관리자 계정은 여기서 탈퇴할 수 없습니다.',
    'home' => '첫 화면으로',
    'too_many' => '요청이 너무 많습니다. 잠시 뒤에 다시 시도해 주세요.',
    'failed' => '처리하지 못했습니다. 잠시 뒤에 다시 시도해 주세요.',
    'needs_script' => '이 화면을 쓰려면 브라우저의 자바스크립트를 켜 주세요.',
];

// 칸 아래 안내 (web_form_config 의 form_text)
$lang['form_text'] = [
    'Please Repeat The Password' => '비밀번호를 한 번 더 입력해 주세요.',
    'Please enter at least 4 characters' => '4글자 이상 입력해 주세요.',
    'Please enter 4 to 15 characters, including letters and numbers' => '영문과 숫자를 포함해 4~15글자로 입력해 주세요.',
];

// 회원 화면을 거부할 때 (web/Common)
$lang['Login Needed'] = '로그인이 필요합니다.';
$lang['Not Authorized'] = '이 화면을 볼 권한이 없습니다.';

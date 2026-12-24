<?php
// 로그인·가입·로그아웃·찾기·재설정 화면과 메일 (views/web/auth, views/web/myinfo, views/email/find_id.php)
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
    'find_id' => '아이디 찾기',
    'find_id_note' => '가입할 때 적은 정보를 입력하면 아이디를 이메일로 보내 드립니다.',
    'find_password' => '비밀번호 찾기',
    'find_password_note' => '가입할 때 적은 정보를 입력하면 비밀번호를 새로 정하는 링크를 이메일로 보내 드립니다.',
    'send_mail' => '메일 받기',
    'find_sent' => '입력한 정보와 맞는 회원이 있으면 가입한 이메일로 안내를 보냈습니다. 메일이 오지 않으면 스팸함과 입력한 정보를 확인하고 잠시 뒤에 다시 시도해 주세요.',
    'reset_password' => '비밀번호 재설정',
    'reset_done' => '비밀번호를 바꿨습니다. 새 비밀번호로 로그인해 주세요.',
    'reset_invalid' => '링크가 만료되었거나 이미 사용되었습니다. 비밀번호 찾기를 다시 해 주세요.',
    'mail_find_id' => '아이디 안내',
    'mail_find_id_intro' => '아이디 찾기를 요청하셨습니다. 회원님의 아이디는 다음과 같습니다.',
    'mail_find_id_ignore' => '요청하지 않으셨다면 이 메일을 무시해 주세요.',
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

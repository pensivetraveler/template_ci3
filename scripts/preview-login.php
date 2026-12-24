<?php
/**
 * 미리보기 서버(scripts/preview.sh)에 비밀번호 없이 로그인: http://127.0.0.1:8090/preview-login
 * preview.sh 가 그 컨테이너의 Apache 에만 이 주소를 연결한다. 앱에는 로그인을 건너뛰는 코드가 없다.
 * 앱의 자동 로그인(config/extra/autologin_config.php)에 쓰는 키를 복사본 DB 에 만들어 쿠키로 준다.
 * 복사본 DB(template_preview)와 127.0.0.1:8090 이 아니면 404(PREVIEW_PORT=8091 이면 template_preview_8091 과 127.0.0.1:8091). 다른 사이트가 이 주소로 보낸 것도 404(주소창에 직접 연 것만).
 */
$env = [];
if (is_file('/.env.development') && is_file('/vendor/autoload.php')) {
    require '/vendor/autoload.php';
    $env = (new Symfony\Component\Dotenv\Dotenv())->parse(file_get_contents('/.env.development'));
}
$port = preg_match('/^template_preview(?:_(809[1-9]))?$/D', $env['DB_DATABASE'] ?? '', $match) ? ($match[1] ?? '8090') : '';
if ($port === '' || ($_SERVER['HTTP_HOST'] ?? '') !== "127.0.0.1:{$port}"
    || !in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['none', 'same-origin'], true)) {
    http_response_code(404);
    exit('Not Found');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($env['DB_HOST'], $env['DB_USERNAME'], $env['DB_PASSWORD'], $env['DB_DATABASE'], (int)($env['DB_PORT'] ?? 3306));
$user = $db->query("SELECT user_id FROM tbl_user WHERE user_cd = 'USR000' AND del_yn = 'N' AND IFNULL(withdraw_yn, 'N') = 'N' ORDER BY user_id LIMIT 1")->fetch_assoc();
if (!$user) exit('시스템 관리자(USR000) 계정이 없습니다');

$key = bin2hex(random_bytes(32));
$hash = hash('sha256', $key);
$now = (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d H:i:s');
$insert = $db->prepare('INSERT INTO tbl_user_autologin (user_id, aul_key, aul_ip, aul_datetime) VALUES (?, ?, ?, ?)');
$insert->bind_param('isss', $user['user_id'], $hash, $_SERVER['REMOTE_ADDR'], $now);
$insert->execute();

setcookie('ci_session', '', 1, '/');
setcookie('autologin', $key, ['expires' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
header('Cache-Control: no-store');
header('Location: /admin/dashboard');

<?php
/**
 * 첫 시스템 관리자(USR000) 만들기 — 운영 서버용.
 *
 * v3.0 부터 설치 화면·설치 API 는 개발 환경(CI_ENV=development)에서만 열린다. 운영 DB 의 첫 관리자는 이 스크립트로 만든다.
 *
 *   php scripts/create-admin.php [환경]            # 기본 환경 production → .env.production 을 읽는다
 *   docker exec -it <웹 컨테이너> php scripts/create-admin.php
 *
 * - 터미널에서 실행하면 아이디·이름·메일·비밀번호를 묻는다(비밀번호는 화면에 보이지 않음).
 * - 터미널이 아니면 표준 입력에서 JSON 한 줄 {"id":…,"name":…,"email":…,"password":…} 을 읽는다(자동화용).
 *   비밀번호는 명령 인자·환경 변수로 받지 않는다(프로세스 목록·셸 기록에 남음).
 * - 시스템 관리자가 이미 있으면 만들지 않는다(종료 코드 3).
 * - PASSWORD_DECRYPTABLE=true 설치는 CI 암호화 키로 암호화해야 해서 지원하지 않는다(개발에서 만든 DB 를 옮기거나 설치 화면을 쓴다).
 *
 * 종료 코드: 0 만듦, 1 DB 오류, 2 입력·설정 오류, 3 이미 있음.
 * 웹으로는 열리지 않는다(.htaccess 가 scripts/ 를 막고, 웹으로 불려도 CLI 가 아니면 바로 끝남).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * 입력 검사. 문제가 없으면 빈 배열, 있으면 문구 목록.
 * 아이디는 회원 표 id 칸(varchar 20), 비밀번호는 로그인이 trim 하므로 공백 없이·영문과 숫자 포함·8~72자(bcrypt 한도)
 */
function create_admin_validate(array $in): array
{
    $errors = [];
    $id = (string)($in['id'] ?? '');
    $name = trim((string)($in['name'] ?? ''));
    $email = trim((string)($in['email'] ?? ''));
    $password = (string)($in['password'] ?? '');

    if (!preg_match('/^[A-Za-z0-9_]{4,20}$/', $id)) $errors[] = '아이디는 영문·숫자·_ 4~20자';
    if ($name === '' || mb_strlen($name) > 30) $errors[] = '이름은 1~30자';
    if ($email !== '' && (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL))) $errors[] = '메일 형식이 올바르지 않음';
    if (strlen($password) < 8 || strlen($password) > 72) $errors[] = '비밀번호는 8~72자';
    if (preg_match('/\s/u', $password)) $errors[] = '비밀번호에 공백을 넣지 않는다';
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) $errors[] = '비밀번호는 영문과 숫자를 모두 넣는다';

    return $errors;
}

/**
 * 시스템 관리자 한 명을 만든다. 이미 있으면 'exists', 만들면 'created'. DB 오류는 RuntimeException.
 * 이미 있는지 확인과 넣기를 한 트랜잭션·잠금 안에서 해 동시에 두 번 실행해도 하나만 생긴다
 */
function create_admin_insert(mysqli $db, string $prefix, array $in): string
{
    $table = '`'.str_replace('`', '', $prefix).'user`';
    $db->begin_transaction();
    try {
        $row = $db->query("SELECT COUNT(*) FROM {$table} WHERE user_cd = 'USR000' FOR UPDATE");
        if ($row === false) throw new RuntimeException('회원 표를 읽지 못함: '.$db->error);
        if ((int)$row->fetch_row()[0] > 0) {
            $db->rollback();
            return 'exists';
        }

        $email = trim((string)($in['email'] ?? ''));
        $email = $email === '' ? null : $email;
        $name = trim((string)$in['name']);
        $hash = password_hash((string)$in['password'], PASSWORD_DEFAULT);
        $st = $db->prepare("INSERT INTO {$table} (user_cd, id, password, name, email, withdraw_yn, del_yn, created_id) VALUES ('USR000', ?, ?, ?, ?, 'N', 'N', 0)");
        if ($st === false) throw new RuntimeException('넣기 준비 실패: '.$db->error);
        $st->bind_param('ssss', $in['id'], $hash, $name, $email);
        if (!$st->execute()) throw new RuntimeException('넣기 실패: '.$st->error);

        $db->commit();
        return 'created';
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function create_admin_prompt(string $label, bool $hidden = false): string
{
    fwrite(STDOUT, $label);
    if ($hidden) shell_exec('stty -echo 2>/dev/null');
    $line = fgets(STDIN);
    if ($hidden) {
        shell_exec('stty echo 2>/dev/null');
        fwrite(STDOUT, "\n");
    }
    return rtrim((string)$line, "\r\n");
}

function create_admin_main(array $argv): int
{
    $root = dirname(__DIR__);
    $env = $argv[1] ?? (getenv('CI_ENV') ?: 'production');
    if (!preg_match('/^[a-z]+$/', $env)) {
        fwrite(STDERR, "환경 이름이 올바르지 않음\n");
        return 2;
    }
    $envFile = $root.'/.env.'.$env;
    if (!is_readable($envFile)) {
        fwrite(STDERR, ".env.{$env} 을 읽을 수 없음\n");
        return 2;
    }

    require_once $root.'/vendor/autoload.php';
    try {
        $config = (new Symfony\Component\Dotenv\Dotenv())->parse(file_get_contents($envFile), $envFile);
    } catch (Throwable $e) {
        fwrite(STDERR, ".env.{$env} 문법 오류: ".$e->getMessage()."\n");
        return 2;
    }
    if (filter_var($config['PASSWORD_DECRYPTABLE'] ?? '', FILTER_VALIDATE_BOOLEAN)) {
        fwrite(STDERR, "PASSWORD_DECRYPTABLE=true 설치는 이 스크립트를 쓰지 않는다 (개발에서 만든 DB 를 옮기거나 개발 환경 설치 화면)\n");
        return 2;
    }

    if (function_exists('posix_isatty') ? posix_isatty(STDIN) : stream_isatty(STDIN)) {
        $in = ['id' => create_admin_prompt('관리자 아이디(영문·숫자·_ 4~20자): ')];
        $in['name'] = create_admin_prompt('이름: ');
        $in['email'] = create_admin_prompt('메일(없으면 비움): ');
        $in['password'] = create_admin_prompt('비밀번호(8자 이상, 영문·숫자 포함): ', true);
        if (create_admin_prompt('비밀번호 다시: ', true) !== $in['password']) {
            fwrite(STDERR, "두 비밀번호가 다름\n");
            return 2;
        }
    } else {
        $in = json_decode((string)stream_get_contents(STDIN), true);
        if (!is_array($in)) {
            fwrite(STDERR, "표준 입력이 JSON 이 아님\n");
            return 2;
        }
    }

    $errors = create_admin_validate($in);
    if ($errors) {
        fwrite(STDERR, implode("\n", $errors)."\n");
        return 2;
    }

    mysqli_report(MYSQLI_REPORT_OFF);
    $db = @new mysqli($config['DB_HOST'] ?? 'localhost', $config['DB_USERNAME'] ?? '', $config['DB_PASSWORD'] ?? '', $config['DB_DATABASE'] ?? '', (int)(($config['DB_PORT'] ?? '') ?: 3306));
    if ($db->connect_errno) {
        fwrite(STDERR, "DB 연결 실패\n");
        return 1;
    }
    $db->set_charset('utf8mb4');

    try {
        $result = create_admin_insert($db, (string)($config['DB_PREFIX'] ?? ''), $in);
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage()."\n");
        return 1;
    }
    if ($result === 'exists') {
        fwrite(STDERR, "시스템 관리자가 이미 있음 — 만들지 않음\n");
        return 3;
    }
    fwrite(STDOUT, "시스템 관리자 만듦: {$in['id']}\n");
    return 0;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    exit(create_admin_main($argv));
}

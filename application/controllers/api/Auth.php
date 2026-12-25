<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

class Auth extends Common
{
    // index 차단 여부는 MY_Builder_API::__construct() 안에서 검사하므로 생성자 이후 대입이 아니라 기본값으로 선언
    protected bool $noIndexMethod = true;

    /** 재설정 링크를 쓸 수 있는 시간(분) */
    private const RESET_MINUTES = 30;

    function __construct()
    {
        parent::__construct();

        $this->load->model('Model_User', 'Model');

        $this->setProperties($this->Model, false);

        // 폼 라벨(lang:user.*)은 관리자 언어 파일에 있다. /api 경로에서도 오류 문구에 라벨이 나오게 한다
        $this->lang->load('admin/form', $this->config->item('language'));
        if(!$this->isAdminRequest()) $this->lang->load('web/member', $this->config->item('language'));

        // 자동 로그인 쿠키 이름·기간·사용자당 개수 (WEB 의 loginWithAutologinCookie 와 같은 설정)
        $this->config->load('extra/autologin_config', false);

        // 엔드포인트별 인증·키·로그 설정은 config/extra/api/api_method_config.php 의 'auth' 항목
    }

    /**
     * 사람이 보낸 요청인지 확인할 자리(CAPTCHA 등). 기본은 아무것도 하지 않는다. 막으려면 response() 로 끝낸다.
     * 로그인·가입·아이디 찾기·비밀번호 찾기가 값을 검사하기 전에 부른다. 관리자 로그인도 지나므로 $this->flag 값(web·admin)으로 나눈다.
     * 비밀번호 재설정은 사용자 페이지에서 보낸 것만 부른다
     * @param string $action login | signup | findId | findPassword | resetPassword
     */
    protected function checkHuman(string $action): void
    {
    }

    /** 관리자 주소(/admin/api/*)로 온 요청인지. 아니면 사용자 페이지의 규칙을 따른다 */
    private function isAdminRequest(): bool
    {
        return in_array($this->flag, $this->permissionFlags, true);
    }

    public function dupCheck_get()
    {
        $key = $this->input->get('key');
        $value = $this->input->get('value');
        if(!$key || !$value){
            $this->response([
                'code' => EMPTY_REQUIRED_DATA,
                'data' => $this->input->get(),
            ]);
        }else if(!is_string($key) || !is_string($value) || !in_array($key, $this->Model->uniqueKeyList, true)){
            // key 는 WHERE 의 칸 이름으로 들어가므로 회원 표의 고유 칸(id·email)만 받는다 (v3.0 감사)
            $this->response(['code' => BAD_REQUEST], RestController::HTTP_BAD_REQUEST);
        }else{
            $count = $this->Model->getCntWhere([$key => $value]);
            if($count) {
                $this->response([
                    'code' => DATA_ALREADY_EXIST,
                ]);
            }else{
                $this->response([
                    'code' => DATA_AVAILABLE,
                ]);
            }
        }
    }

    public function idCheck_get()
    {
        $id = $this->input->get('id');
        if(!$id){
            $this->response([
                'code' => EMPTY_REQUIRED_DATA,
            ]);
        }else{
            $count = $this->Model->getCntWhere(['id' => $id]);
            if($count) {
                $this->response([
                    'code' => ID_ALREADY_EXIST,
                ]);
            }else{
                $this->response([
                    'code' => ID_IS_AVAILABLE,
                ]);
            }
        }
    }

    public function emailCheck_get()
    {
        $email = $this->input->get('email');
        if(!$email){
            $this->response([
                'code' => EMPTY_REQUIRED_DATA,
            ]);
        }else{
            $count = $this->Model->getCntWhere(['email' => $email]);
            if($count) {
                $this->response([
                    'code' => EMAIL_ALREADY_EXIST,
                ]);
            }else{
                $this->response([
                    'code' => EMAIL_IS_AVAILABLE,
                ]);
            }
        }
    }

    public function login_post()
    {
        $this->checkHuman('login');
        $this->validateFormRules('form_login_config');

        $params = [
            'id' => $this->input->post('id'),
        ];
        if($this->input->post('user_cd')) $params['user_cd'] = $this->input->post('user_cd');

        $password = $this->input->post('password');

        // 없는 계정과 비밀번호 틀림을 같은 코드로 답한다 (계정 열거 방지, v3.0 감사 사용자 결정 2026-12-03).
        // 없는 계정도 비밀번호 검증을 한 번 해서 응답 시간 차를 줄이고, 탈퇴 안내는 비밀번호가 맞은 뒤에만 한다
        $userData = $this->Model->getCntWhere($params) ? $this->Model->getDataWhere([], $params) : null;
        if(!is_object($userData)) {
            // 해시 모드는 이 PHP 의 기본 비용으로 해시 한 번(검증과 같은 비용), 복호화 모드는 암호화 값 복호화로 실제 검증과 같은 일을 한다
            if(PASSWORD_DECRYPTABLE) custom_password_verify($password, $this->encryption->encrypt('login-dummy'), true);
            else password_hash((string)$password, PASSWORD_DEFAULT);
            $this->response(['code' => LOGIN_FAILED, 'data' => []]);
        }

        if(!custom_password_verify($password, $userData->password, PASSWORD_DECRYPTABLE))
            $this->response(['code' => LOGIN_FAILED, 'data' => []]);

        if($userData->withdraw_yn === 'Y') $this->response(['code' => WITHDRWAN_USER]);
        if(is_approval_pending($userData)) $this->response(['code' => USER_NOT_APPROVED]);

        // 해시 모드인데 암호화 값으로 남은 계정은 로그인할 때 해시로 바꿔 저장 (일괄 전환 없이 차례로 옮겨짐).
        // 바꾸지 못해도 로그인은 되도록 커밋한 뒤에 한다 — 요청 트랜잭션 안에서 실패하면 로그인 전체가 500 이 된다.
        // 그사이 다른 요청이 비밀번호를 바꿨으면 옛 비밀번호로 덮지 않게, 확인한 값이 그대로일 때만 바꾼다
        if(password_needs_upgrade($userData->password)) {
            $this->afterCommit(function () use ($password, $userData) {
                if($this->Model->modData(['password' => create_hash($password)], ['user_id' => $userData->user_id, 'password' => $userData->password]) === false) {
                    log_message('error', 'login password upgrade failed : user_id '.$userData->user_id);
                }
            });
        }

        // 이 브라우저의 이전 자동 로그인 행·만료 행 정리 (다시 로그인할 때마다 새 행만 쌓이던 문제)
        $cookieName = $this->config->item('autologin_cookie_name') ?: 'autologin';
        $lifetime = (int)($this->config->item('autologin_cookie_lifetime') ?: 86400 * 30);
        $this->clearBrowserAutologin($cookieName, !$this->input->post('autologin'));
        $this->purgeExpiredAutologin($lifetime);

        if ($this->input->post('autologin')) {
            $vericode = array('$', '/', '.');

            $hash = str_replace(
                $vericode,
                '',
                password_hash(
                    random_string('alnum', 10)
                    . element('user_id', (array) $userData)
                    . ctimestamp()
                    . element('id', (array) $userData),
                    PASSWORD_BCRYPT
                )
            );

            $this->Model_User_Autologin->addData([
                'user_id'      => element('user_id', (array) $userData),
                'aul_key'      => $this->autologinKeyHash($hash), // 쿠키에는 원문, DB 에는 해시
                'aul_ip'       => $this->input->ip_address(),
                'aul_datetime' => cdate('Y-m-d H:i:s'),
            ]);

            $cookie_value = $hash;

            $this->trimUserAutologin(element('user_id', (array) $userData));

            set_cookie($cookieName, $cookie_value, $lifetime);
        }

        $this->startUserSession($userData);

        $this->loggingUserlog();

        $this->response([
            'code' => DATA_AVAILABLE,
            'data' => [
                // 자동 로그인 키는 HttpOnly 쿠키로만 보낸다 (응답 본문에 담으면 JS·XSS 가 읽을 수 있음)
                'autologin' => isset($cookie_value),
            ],
        ]);
    }

    /**
     * 요청에 자동 로그인 쿠키가 있으면 그 행을 지운다. $deleteCookie 면 쿠키도 (자동 로그인을 끄고 로그인한 경우)
     */
    protected function clearBrowserAutologin(string $cookieName, bool $deleteCookie): void
    {
        $key = get_cookie($cookieName);
        if(!is_string($key) || $key === '') return;

        $this->Model_User_Autologin->delData(['aul_key' => $this->autologinKeyHash($key)]);
        if($deleteCookie) delete_cookie($cookieName);
    }

    /**
     * 기간(autologin_cookie_lifetime)이 지난 행을 모든 사용자에서 지운다. 쿠키로 다시 오지 않는 브라우저의 행이 남지 않도록
     */
    protected function purgeExpiredAutologin(int $lifetime): void
    {
        $this->db->group_start()
            ->where('aul_datetime <', date('Y-m-d H:i:s', ctimestamp() - $lifetime))
            ->or_where('aul_datetime IS NULL', null, false)
            ->group_end()
            ->delete($this->Model_User_Autologin->table);
    }

    /**
     * 사용자당 최신 autologin_max_per_user 개(기본 5)만 남긴다. 넘으면 가장 오래된 기기의 자동 로그인이 풀린다
     */
    protected function trimUserAutologin($userId): void
    {
        $max = (int)($this->config->item('autologin_max_per_user') ?: 5);
        $ids = array_column($this->db->select('aul_id')
            ->where('user_id', $userId)
            ->order_by('aul_datetime', 'DESC')
            ->order_by('aul_id', 'DESC')
            ->get($this->Model_User_Autologin->table)->result_array(), 'aul_id');

        $old = array_slice($ids, $max);
        if(count($old)) $this->db->where('user_id', $userId)->where_in('aul_id', $old)->delete($this->Model_User_Autologin->table);
    }

    public function signup_post()
    {
        // 설정한 프로젝트의 공개 경로에서만 받는다. 관리자 경로로는 가입하지 않는다
        $userCd = $this->config->item('signup_user_cd');
        if(!$userCd && getenv('SIGNUP_USER_CD')) log_message('error', 'SIGNUP_USER_CD is an administrator grade - signup is closed');
        if(!$userCd || $this->isAdminRequest()) show_404();

        $this->checkHuman('signup');
        $this->validateAuthForm('form_signup_config', 'signup');

        // user_id 는 AUTO_INCREMENT 라 기본값을 넣지 않는다
        // 등급도 모델 필수값이라 검증 전에 넣는다
        // 승인을 쓰지 않을 때 가입한 회원은 Y — 나중에 승인을 켜도 막히지 않는다
        $approveYn = signup_approval_enabled() ? 'N' : 'Y';
        $this->defaultList = [
            USER_CD_COLUMN_NAME => $userCd,
            'approve_yn' => $approveYn,
            'withdraw_yn' => 'N',
            'del_yn' => 'N',
        ];

        // beforePost() 는 [$key, $data] 를 돌려준다. 저장은 파이프라인(executeAdd)을 거쳐 비밀번호 해시·FK 채우기를 적용
        // (예전 코드는 정의되지 않은 Model_Child 를 사용해 회원가입이 동작하지 않았다)
        list(, $dto) = $this->beforePost(0);
        // 가입 폼에 없는 회원 칸(user_id·user_api_key·del_yn 등)과 등급·승인 여부는 요청 값을 쓰지 않는다. 이 컨트롤러는 formConfig 가 없어 beforePost 가 거르지 않는다
        $formFields = array_column($this->config->item('form_signup_config') ?: [], 'field');
        $dto = array_diff_key($dto, array_flip(array_diff(array_merge($this->Model->notNullList, $this->Model->nullList), $formFields)));
        $dto = array_merge($dto, $this->defaultList);
        $this->executeAdd($dto, false);

        $this->loggingUserlog();

        $this->response([
            'code' => DATA_CREATED,
            'data' => $approveYn === 'N'
                ? $this->idData + ['notice' => '가입 신청을 받았습니다. 관리자가 승인하면 로그인할 수 있습니다.']
                : $this->idData,
        ], RestController::HTTP_CREATED);
    }

    /**
     * 가입 필드 설정(환경값 SYS_USER 카테고리)에 맞춘 폼 항목으로 검증한다
     */
    private function validateAuthForm(string $configName, string $form): void
    {
        $this->config->set_item($configName, filter_auth_form($this->config->item($configName) ?: [], $form));
        $this->validateFormRules($configName);
    }

    /**
     * 사용자 페이지의 아이디·비밀번호 찾기. 관리자 쪽은 이 함수를 지나지 않는다.
     * 정책: 계정이 있는지 알려 주지 않는다. 있든 없든, 탈퇴·승인 대기·관리자 등급이든, 방금 보내서 다시 보내지 않든 응답이 같고
     * 결과는 가입한 이메일로만 간다. 계정은 응답을 내보낸 다음에 찾는다(걸린 시간으로 구별하지 못하게).
     * 추천안으로 진행한 것이고 사용자의 결정을 기다린다(대시보드 208). 바꾸려면 여기와 findMember 만 고치면 된다 — docs/builder/api-hooks.md 8-6
     */
    private function findByMail(string $action): void
    {
        if(!web_find_enabled()) show_404();

        $this->checkHuman($action);
        $form = $action === 'findId' ? 'find_id' : 'find_password';
        $data = array_map('trim', $this->getMemberForm("form_{$form}_config", $form));

        $this->sendResponseNow(['code' => DATA_PROCESSED, 'msg' => lang('member.find_sent')]);

        try {
            $user = $this->findMember($data);
            if($user !== null) $this->mailFindResult($action, $user);
        } catch (Throwable $e) {
            log_message('error', "{$action} mail failed - ".get_class($e).' '.basename($e->getFile()).':'.$e->getLine());
        }
        exit;
    }

    /**
     * 찾기 폼에 적은 값과 모두 맞는, 메일을 받을 회원. 견주는 칸은 이메일(꼭)·아이디·이름·전화번호이고 폼 설정에 있는 것만 본다.
     * 관리자 화면에 들어가는 계정은 빼고 관리자 화면의 찾기에 맡긴다 — 여기서 보내면 관리자 쪽에서 닫은 재설정을 돌아가는 길이 된다
     */
    private function findMember(array $data): ?object
    {
        if(($data['email'] ?? '') === '') return null;

        $user = $this->Model->getDataWhere([], array_intersect_key($data, ['email' => 1, 'id' => 1, 'name' => 1]) + ['withdraw_yn' => 'N']);
        if(!is_object($user) || is_admin_screen_grade((string)$user->user_cd)) return null;
        // 받는 사람을 여럿으로 읽히게 하거나 줄을 바꾸는 값이 저장되어 있으면 보내지 않는다
        if(!filter_var((string)$user->email, FILTER_VALIDATE_EMAIL)) return null;

        if(array_key_exists('tel', $data)) {
            // 틀려도 알려 주지 않으므로 줄표·공백 차이로 어긋나지 않게 숫자만 견준다
            $tel = preg_replace('/\D/', '', $data['tel']);
            if($tel === '' || $tel !== preg_replace('/\D/', '', (string)$user->tel)) return null;
        }
        return $user;
    }

    /** 찾은 결과를 메일로 보낸다. 같은 회원에게 같은 메일은 60초에 한 번. 겹친 요청도 한 번이게 회원 행을 잠그고 본다 */
    private function mailFindResult(string $action, object $user): void
    {
        $this->load->model('Model_Password_Reset');
        $token = '';

        $this->beginRequestTransaction();
        $this->db->query('SELECT user_id FROM '.$this->db->dbprefix($this->Model->table).' WHERE user_id = ? FOR UPDATE', [$user->user_id]);
        if($action === 'findId') {
            $isAllowed = $this->claimFindIdMail($user->user_id);
        }else{
            $isAllowed = !$this->isPasswordResetCoolingDown($user->user_id);
            if($isAllowed) $token = $this->createPasswordResetToken($user->user_id, self::RESET_MINUTES * 60);
        }
        // 토큰을 저장하지 못했으면 쓸 수 없는 링크를 보내지 않는다
        $isSaved = $this->db->trans_status() !== false;
        if(!$this->finishRequestTransaction($isSaved ? RestController::HTTP_OK : RestController::HTTP_INTERNAL_SERVER_ERROR) || !$isSaved || !$isAllowed) return;

        if($action !== 'findId') {
            $this->mailPasswordReset($user, $token);
            return;
        }
        $this->sendEmail([
            'to' => $user->email,
            'subject' => lang('member.mail_find_id'),
            'template' => 'find_id',
            'doc_id' => $user->user_id,
            'no_bcc' => true,
            'loginId' => $user->id,
            'link' => rtrim(getenv('APP_URL'), '/').'/auth/login',
        ]);
    }

    /** 아이디 안내를 보낸 때를 요청 제한 표에 적는다(표를 새로 만들지 않는다). 60초 안에 보냈으면 false */
    private function claimFindIdMail($userId): bool
    {
        $table = $this->config->item('rest_limits_table');
        $key = ['uri' => 'mail:find_id', 'api_key' => 'user:'.$userId];
        if($this->db->where($key)->where('hour_started >', time() - 60)->count_all_results($table) > 0) return false;

        $this->db->delete($table, $key);
        return $this->db->insert($table, $key + ['count' => 1, 'hour_started' => time()]) !== false;
    }

    public function findId_post()
    {
        if(!$this->isAdminRequest()) $this->findByMail('findId');

        if(!find_id_enabled()) show_404();

        $this->checkHuman('findId');
        $this->validateAuthForm('form_find_id_config', 'find_id');

        $params = [
            'tel' => $this->input->post('tel'),
        ];
        if(signup_field_enabled('email')) {
            $params['email'] = $this->input->post('email');
        }else{
            $params['name'] = $this->input->post('name');
        }
        if($this->input->post('user_cd')) $params['user_cd'] = $this->input->post('user_cd');

        $params = $this->withFindableGrade($params);

        $count = $this->Model->getCntWhere($params);

        if(!$count) {
            $this->response(['code' => USER_NOT_EXIST,]);
        }else{
            $id = $this->Model->getDataWhere(['id'], $params);

            $this->response([
                'code' => DATA_RETRIEVED,
                'data' => [
                    'result' => [
                        'id' => get_starred_id($id),
                    ],
                    'redirect_to' => '',
                ],
            ]);
        }
    }

    public function findPassword_post()
    {
        if(!$this->isAdminRequest()) $this->findByMail('findPassword');

        if(!find_password_enabled()) show_404();

        $this->checkHuman('findPassword');
        $this->validateAuthForm('form_find_password_config', 'find_password');

        $params = [
            'id' => $this->input->post('id'),
            'email' => $this->input->post('email'),
        ];
        if(signup_field_enabled('tel')) $params['tel'] = $this->input->post('tel');
        if($this->input->post('user_cd')) $params['user_cd'] = $this->input->post('user_cd');
        $params = $this->withFindableGrade($params);

        // 찾기 방식은 환경값 SYS_USER_PASSWORD_FIND_MODE 로 정한다. 정하지 않았으면 비밀번호 표시 또는 문의.
        // 재설정은 메일로만 한다. 메일 설정이 없으면 비밀번호 표시로 넘어간다(id 외 고유 칸이 없으면 find_password_enabled 가 닫음)
        if(user_cfg('PASSWORD_FIND_MODE') === 'reset' && password_reset_mail_ready()) $this->requestPasswordReset($params);

        if(!$this->Model->getCntWhere($params)) $this->response(['code' => USER_NOT_EXIST]);

        $stored = PASSWORD_DECRYPTABLE ? $this->Model->getDataWhere(['password'], $params) : '';
        $password = $stored && !is_password_hash($stored) ? $this->encryption->decrypt($stored) : false;
        if($password === false) $this->askAdministrator();

        $this->response([
            'code' => DATA_RETRIEVED,
            'data' => [
                'result' => [
                    'password' => get_starred_password($password),
                ],
                'redirect_to' => '',
            ],
        ]);
    }

    /**
     * 사용자 페이지의 로그인을 쓰면 관리자 쪽 찾기는 관리자 화면에 들어가는 등급만 찾는다.
     * 회원의 찾기는 계정이 있는지 알리지 않는데(findByMail), 여기서 회원에게 답하면 그것을 돌아가는 길이 된다
     */
    private function withFindableGrade(array $params): array
    {
        if(!web_auth_enabled()) return $params;
        $allowed = (array)$this->config->get('platform_config.allowedUserCds', ['USR000', 'USR001', 'USR002'], false);
        $params['user_cd'] = isset($params['user_cd']) ? array_values(array_intersect($allowed, (array)$params['user_cd'])) : $allowed;
        if(!count($params['user_cd'])) $this->response(['code' => USER_NOT_EXIST]);
        return $params;
    }

    private function askAdministrator(): void
    {
        $this->response([
            'code' => BAD_REQUEST,
            'msg' => '관리자에게 문의해주세요.',
        ]);
    }

    /**
     * 재설정 링크를 메일로 보낸다(계정 유무와 관계없이 같은 응답). 메일 설정이 있을 때만 부른다 —
     * 메일 없이 토큰을 응답으로 주면 아이디·이메일만 아는 사람이 계정을 바꿀 수 있었다 (v3.0 감사)
     */
    private function requestPasswordReset(array $params): void
    {
        if(!$this->db->table_exists('password_reset')) $this->askAdministrator();

        $this->load->model('Model_Password_Reset');
        $user = $this->Model->getDataWhere([], array_merge($params, ['withdraw_yn' => 'N']));

        if($user && !$this->isPasswordResetCoolingDown($user->user_id)) {
            $token = $this->createPasswordResetToken($user->user_id, self::RESET_MINUTES * 60);
            // 토큰을 저장한 뒤에 보낸다. 저장하지 못했으면 쓸 수 없는 링크를 보내지 않되, 계정이 있다는 것이 드러나지 않게 응답은 같다 (빌더-234 감사)
            $isSaved = $this->db->trans_status() !== false;
            if($this->finishRequestTransaction($isSaved ? RestController::HTTP_OK : RestController::HTTP_INTERNAL_SERVER_ERROR) && $isSaved) {
                $this->mailPasswordReset($user, $token);
            }else{
                log_message('error', 'password reset token was not saved - mail is not sent');
            }
        }
        $this->response([
            'code' => DATA_PROCESSED,
            'msg' => '입력하신 정보가 맞으면 재설정 링크를 메일로 보냈습니다.',
        ]);
    }

    /** 링크는 찾기를 부탁한 플랫폼의 화면을 연다 (password_reset_path). 문자열이면 어디서 부탁했든 그 화면이다 */
    private function mailPasswordReset(object $user, string $token): void
    {
        $path = $this->config->item('password_reset_path');
        if(is_array($path)) $path = $path[$this->flag] ?? $path['web'];

        $this->sendEmail([
            'to' => $user->email,
            'subject' => '비밀번호 재설정 안내',
            'template' => 'password_reset',
            'doc_id' => $user->user_id,
            'no_bcc' => true,
            'link' => rtrim(getenv('APP_URL'), '/').'/'.$path.'?token='.$token,
            'minutes' => self::RESET_MINUTES,
        ]);
    }

    private function isPasswordResetCoolingDown($userId): bool
    {
        return $this->Model_Password_Reset->getCntWhere([
            'user_id' => $userId,
            'created_dt >' => date('Y-m-d H:i:s', time() - 60),
        ]) > 0;
    }

    /**
     * 새 토큰을 만들고 이전 토큰은 지운다. 원문은 돌려주기만 하고 저장하지 않는다
     */
    private function createPasswordResetToken($userId, int $lifetime): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->where('user_id', $userId)->delete($this->Model_Password_Reset->table);
        $this->Model_Password_Reset->addData([
            'user_id' => $userId,
            'token_hash' => hash('sha256', $token),
            'expires_dt' => date('Y-m-d H:i:s', time() + $lifetime),
            'request_ip' => $this->input->ip_address(),
            'created_dt' => date('Y-m-d H:i:s'),
        ]);
        return $token;
    }

    public function resetPassword_post()
    {
        $isAdmin = $this->isAdminRequest();
        if($isAdmin && (!find_password_enabled() || user_cfg('PASSWORD_FIND_MODE') !== 'reset' || !$this->db->table_exists('password_reset'))) show_404();
        if(!$isAdmin) {
            if(!web_find_enabled()) show_404();
            $this->checkHuman('resetPassword');
        }

        $this->load->model('Model_Password_Reset');
        $this->load->model('Model_User_Token');

        $invalid = ['code' => BAD_REQUEST, 'msg' => $isAdmin ? '링크가 만료되었거나 이미 사용되었습니다. 비밀번호 찾기를 다시 해 주세요.' : lang('member.reset_invalid')];
        $token = $this->getRequestBody('post')['token'] ?? '';
        $row = $this->Model_Password_Reset->findValid(is_string($token) ? $token : '');
        if(!$row) $this->response($invalid);

        $data = $this->getMemberForm('form_reset_password_config', 'reset_password');

        // 같은 토큰으로 동시에 들어와도 한 번만 쓰이도록 먼저 지운다
        $this->db->where('reset_id', $row->reset_id)->delete($this->Model_Password_Reset->table);
        if($this->db->affected_rows() < 1 || !$this->Model->getCntWhere(['user_id' => $row->user_id, 'withdraw_yn' => 'N'])) $this->response($invalid);

        $this->Model->modData([
            'password' => create_hash($data['password']),
        ], [
            'user_id' => $row->user_id,
        ]);

        // 이전 비밀번호로 만든 자동 로그인·API 토큰은 쓰지 못하게 한다
        $this->db->where('user_id', $row->user_id)->delete($this->Model_User_Autologin->table);
        $this->db->where('user_id', $row->user_id)->delete($this->Model_User_Token->table);
        $this->failOnQueryError();

        $this->response([
            'code' => DATA_EDITED,
            'data' => [
                'notice' => $isAdmin ? '비밀번호를 변경했습니다. 새 비밀번호로 로그인해 주세요.' : lang('member.reset_done'),
                'redirect_to' => base_url(($isAdmin ? $this->flag.'/' : '').'auth/login'),
            ],
        ]);
    }

    /**
     * 자기 정보를 바꾸는 엔드포인트(profile·changePassword·withdraw)의 대상. 언제나 세션의 회원이고 요청의 번호는 보지 않는다.
     * 관리자 주소로는 받지 않는다(관리자의 내 정보는 api/Users)
     */
    private function getMember(): object
    {
        if($this->flag !== 'web') show_404();
        $user = $this->Model->getDataWhere([], ['user_id' => $this->session->userdata('user_id')]);
        if(!is_object($user) || $user->withdraw_yn === 'Y') $this->response(['code' => FORBIDDEN_ACCESS]);
        return $user;
    }

    /**
     * 폼 설정에 있는 칸만 골라 검사하고 돌려준다. 보내지 않은 칸은 결과에 없다.
     * 검사한 값과 저장할 값이 같도록 본문을 한 번만 읽는다(JSON·폼)
     */
    private function getMemberForm(string $configName, string $form): array
    {
        $items = filter_auth_form($this->config->item($configName) ?: [], $form);
        $this->config->set_item($configName, $items);
        $fields = array_fill_keys(array_column($items, 'field'), '');

        $data = array_map(function ($value) {
            return is_scalar($value) ? (string)$value : '';
        }, array_intersect_key($this->getRequestBody('post'), $fields));
        $this->validateFormRules($configName, $data + $fields);
        return $data;
    }

    /** 현재 비밀번호는 바꾸는 요청 안에서 본다. passwordCheck 를 지났는지는 믿지 않는다 */
    private function confirmCurrentPassword(object $user, array $data): void
    {
        if(custom_password_verify($data['current_password'], $user->password, PASSWORD_DECRYPTABLE)) return;
        $this->responseError([
            'location' => __METHOD__,
            'param' => 'current_password',
            'type' => 'password',
            'msg' => lang('member.wrong_password'),
        ], ['code' => PASSWORD_IS_NOT_MATCHED]);
    }

    /** 이 요청의 쿼리가 하나라도 실패했으면 500 — 요청 전체가 롤백된다. 옛 로그인 수단을 지우지 못한 채 비밀번호만 바뀌지 않게 한다 */
    private function failOnQueryError(): void
    {
        if($this->db->trans_status() === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
    }

    /** 내 정보 수정. 저장하는 칸은 web_form_config 의 form_myinfo_config 뿐이다 */
    public function profile_post()
    {
        $user = $this->getMember();
        $data = array_map('trim', $this->getMemberForm('form_myinfo_config', 'myinfo'));

        if($this->Model->modData($data, ['user_id' => $user->user_id]) === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        if(isset($data['name'])) $this->session->set_userdata('name', $data['name']);

        $this->response(['code' => DATA_EDITED]);
    }

    /** 비밀번호 변경. 다른 기기의 로그인과 모든 자동 로그인을 끝내고 이 세션만 새 토큰으로 잇는다 */
    public function changePassword_post()
    {
        $user = $this->getMember();
        $data = $this->getMemberForm('form_change_password_config', 'change_password');
        $this->confirmCurrentPassword($user, $data);

        if($this->Model->modData(['password' => create_hash($data['password'])], ['user_id' => $user->user_id]) === false) {
            $this->response(['code' => INTERNAL_SERVER_ERROR]);
        }

        $this->db->where('user_id', $user->user_id)->delete($this->Model_User_Autologin->table);
        delete_cookie($this->config->item('autologin_cookie_name') ?: 'autologin');
        // 바꾸기 전에 받은 재설정 링크도 쓰지 못하게 한다
        if($this->db->table_exists('password_reset')) $this->db->where('user_id', $user->user_id)->delete('password_reset');
        $this->failOnQueryError();
        // 토큰은 회원당 하나라 새로 받으면 다른 세션이 모두 끊긴다. 세션 ID 도 바뀐다
        $this->startUserSession($user);
        $this->failOnQueryError();

        $this->response(['code' => DATA_EDITED]);
    }

    /** 탈퇴. 관리자 화면에 들어가는 계정은 받지 않는다(마지막 관리자가 사라지지 않게 관리자 화면에서 처리) */
    public function withdraw_post()
    {
        $user = $this->getMember();
        if(is_admin_screen_grade((string)$user->user_cd)) $this->response(['code' => FORBIDDEN_ACCESS, 'msg' => lang('member.admin_withdraw')]);
        $this->confirmCurrentPassword($user, $this->getMemberForm('form_withdraw_config', 'withdraw'));

        if($this->Model->modData([
            'withdraw_yn' => 'Y',
            'withdraw_dt' => date('Y-m-d'),
        ], [
            'user_id' => $user->user_id,
        ]) === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);

        $this->Model_User_Autologin->delData([
            'user_id' => $user->user_id,
        ]);
        // 회원 행을 바꾼 다음이다. 담는 요청도 회원 행을 먼저 잠그므로(Member_cart::lockMember) 지운 뒤에 다시 담기지 않는다
        if($this->db->table_exists('cart_item')) $this->db->delete('cart_item', ['user_id' => $user->user_id]);
        $this->failOnQueryError();

        $this->destroyUserData();
        $this->failOnQueryError();

        // 탈퇴를 먼저 확정한다. 커밋하기 전에 주문을 찾으면 그 사이에 만든 주문을 놓치고, 주문과 잠그는 차례도 어긋난다
        if(!$this->finishRequestTransaction(RestController::HTTP_OK)) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $this->cancelPendingOrders((string)$user->user_id);

        $this->response([
            'code' => DATA_PROCESSED,
        ]);
    }

    /** 결제하지 않은 주문이 재고를 잡고 있지 않게 한다. 탈퇴는 이미 끝났으므로 실패해도 알리지 않는다 — 남은 주문은 order_expire 가 만료시킨다 */
    private function cancelPendingOrders(string $userId): void
    {
        $this->load->library('shop_order', null, 'shopOrder');
        if(!Shop_order::hasTables()) return;
        try {
            $this->shopOrder->cancelPending($userId);
        } catch (Throwable $e) {
            log_message('error', "withdraw {$userId}: pending orders were not cancelled - ".$e->getMessage());
        }
    }

    public function passwordCheck_post()
    {
        $params = [
            'password' => $this->input->post('password'),
        ];

        $userData = $this->Model->getData([], [
            'where' => ['user_id' => $this->session->userdata('user_id'),]
        ]);

        if(!$userData || !custom_password_verify($params['password'], $userData->password, PASSWORD_DECRYPTABLE)){
            $this->response([
                'code' => PASSWORD_IS_NOT_MATCHED,
            ]);
        }

        $this->response([
            'code' => DATA_PROCESSED,
        ]);
    }

    public function logout_post()
    {
        $this->loggingUserlog();

        $this->destroyUserData();

        $this->response([
            'code' => DATA_PROCESSED,
        ]);
    }
}

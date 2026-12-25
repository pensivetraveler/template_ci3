<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

class Setup extends Common
{
    // 받은 SQL(DDL 포함)을 실행하므로 요청 트랜잭션으로 묶지 않는다
    protected bool $useRequestTransaction = false;

    function __construct()
    {
        parent::__construct();

        $this->noIndexMethod = true;

        // 개발 환경에서만 설치 API 를 연다: 관리자(USR000) 없는 DB 로 서버가 뜨면 먼저 온 사람이 시스템 관리자가 됐다
        // (v3.0 감사 사용자 결정 2026-12-03 "운영에서 막음"). testing 등 다른 환경 이름도 닫는다(감사: production 만 막으면 열린 채 남음).
        // 운영 DB 와 관리자는 개발에서 설치한 DB 를 옮기거나 SQL 로 준비한다.
        // 설치 완료 여부는 DB 상태로 판단 (init_done 캐시는 하루 뒤 만료·새 컨테이너에는 없어서, 그동안 열려 있었음)
        if (ENVIRONMENT !== 'development' || $this->isInstalled()) {
            show_error('Not Available', 403, 'Error');
        }
    }

    /**
     * 테이블이 있고 시스템 관리자(USR000)가 있으면 설치 완료
     */
    protected function isInstalled(): bool
    {
        if ((int)$this->Model_Common->getTableCount() === 0) return false;
        return $this->Model_Common->checkSystemUserExist();
    }

    public function addSystemUser_post()
    {
        $this->load->model('Model_User');

        // 테이블이 먼저 있어야 하고, 시스템 관리자는 한 번만 만든다
        if((int)$this->Model_Common->getTableCount() === 0 || $this->Model_Common->checkSystemUserExist()) {
            $this->response([
                'code' => BAD_REQUEST,
            ]);
        }elseif(!is_string($this->input->post('password')) || trim($this->input->post('password')) === '') {
            // 로그인은 빈칸 비밀번호를 거부하고, 관리자가 생기면 설치 화면도 닫혀 다시 만들 수 없다 (빌더-276)
            $this->response([
                'code' => BAD_REQUEST,
                'msg' => '비밀번호를 입력해 주세요.',
            ]);
        }elseif($this->input->post('password') !== trim($this->input->post('password'))) {
            $this->response([
                'code' => BAD_REQUEST,
                'msg' => '비밀번호 앞뒤에 공백을 넣을 수 없습니다.',
            ]);
        }else{
            $columns = $this->getSystemUserColumn();

            $set = array_merge([
                USER_CD_COLUMN_NAME => 'USR000',
            ], array_intersect_key($this->input->post(), array_flip($columns)));

            if(array_key_exists('password', $set))
                $set['password'] = PASSWORD_DECRYPTABLE
                    ? $this->encryption->encrypt($this->input->post('password'))
                    : create_hash($this->input->post('password'));

            $redirectTo = base_url();

            if($this->input->post('redirect_to'))
                $redirectTo = base_url($this->input->post('redirect_to'));

            if($this->Model_User->addData($set) === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);

            $this->response([
                'code' => DATA_CREATED,
                'data' => [
                    'redirect_to' => $redirectTo,
                ]
            ]);
        }
    }

    public function addTables_post()
    {
        if ($this->Model_Common->getTableCount() > 0) {
            $this->response([
                'code' => BAD_REQUEST,
            ]);
        } else {
            $this->load->library('sql_parser');
            $sql = $this->sql_parser->parsing($this->input->post('sql'));
            foreach (explode(';', $sql) as $qry) {
                try {
                    $this->db->query($qry);
                } catch (Exception $e) {
                    $this->input->raw_input_stream = null; // 원본 요청 데이터 초기화
//					$this->Model_Common->deleteAllTables();
                    show_error($e->getMessage(), 500);
                    break;
                }
            }

            $redirectTo = base_url();
            if($this->input->post('redirect_to')) $redirectTo = base_url($this->input->post('redirect_to'));

            $this->response([
                'code' => DATA_CREATED,
                'data' => [
                    'redirect_to' => $redirectTo,
                ]
            ]);
        }
    }
}

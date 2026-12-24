<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

class Logs extends Common
{
    // 아래 함수는 제목과 API 주소만 정한다. 블록은 둘 다 스스로 정하므로 fragment 로 내줄 수 있다
    protected array $fragmentMethods = ['userAccess', 'errors'];

    public function __construct()
    {
        parent::__construct();
    }

    public function userAccess()
    {
        $this->titleList[] = 'UserAccess';
        $this->addJsVars([
            'API_URI' => $this->apiUri.'logs/userAccess',
            'API_PARAMS' => [
            ],
        ]);

        $this->list();
    }

    public function errors()
    {
        $this->titleList[] = 'ErrorLogs';
        $this->addJsVars([
            'API_URI' => $this->apiUri.'logs/errors',
            'API_PARAMS' => [
            ],
        ]);

        $this->list();
    }
}

<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MY_URI extends CI_URI
{
    /**
     * CLI 의 인자는 주소처럼 / 로 이어져 주소의 글자 검사(영문·숫자)를 지난다. page_create 는 제목에 한글과 / 가 들어가므로
     * 인자를 주소에 넣지 않고, 명령이 $_SERVER['argv'] 에서 바로 읽는다 (빌더-236)
     */
    protected function _parse_argv()
    {
        $command = array_slice($_SERVER['argv'], 1, 2);
        return $command === ['module/cli', 'page_create'] ? implode('/', $command) : parent::_parse_argv();
    }
}

<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Created by PhpStorm.
 * User: BrianPark
 * Date: 2017-02-01
 * Time: 오후 12:09
 */
class MY_Log extends CI_Log
{
    /**
     * Sentry Options
     */
    protected $_sentry_options = false;
    protected $_sentry_client = false;

    public function __construct()
    {
        parent::__construct();

        $config =& get_config();
        include APPPATH . 'config/extra/sentry_config.php';

        if($config['sentry_log'] === TRUE && $config['sentry_client'] && file_exists($config['sentry_path'])) {
            try {
                $sentry_logging_level = 4 - $config['log_threshold'];

                // If Raven_Client isn't already defined, include the autoloader
                if (!class_exists('Raven_Client')) {
                    require_once $config['sentry_path'];
                    Raven_Autoloader::register();
                }
                if (empty($config['sentry_config'])) {
                    $this->_sentry_client = new Raven_Client($config['sentry_client']);
                } else {
                    $this->_sentry_client = new Raven_Client($config['sentry_client'], $config['sentry_config']);
                }
                $error_handler = new Raven_ErrorHandler($this->_sentry_client);
                $error_handler->registerExceptionHandler();
                $error_handler->registerErrorHandler();
                $error_handler->registerShutdownFunction();
                $this->_sentry_options = array(
                    'sentry_log_threshold' => $config['sentry_logging_levels'][$sentry_logging_level],
                    'sentry_logging_levels' => $config['sentry_logging_levels'],
                    'sentry_logging_level_names' => array_flip($config['sentry_logging_levels'])
                );

            } catch (Exception $e) {
                $this->_sentry_client = false;
                $this->_sentry_options = false;
                // Do nothing, since we don't want to stop loading of the site due
                // to a Sentry miss configuration or error.
            }
        }
    }

    /**
     * DB 드라이버가 남기는 실패한 쿼리에서 값을 뺀다. 비밀번호 해시·환경값이 로그 파일과 에러 로그 화면에 나왔다 (v3.5 감사).
     * 표·컬럼·쿼리 모양과 DB 오류 글은 남겨 원인을 찾을 수 있게 한다
     */
    public static function maskQueryValues(string $msg): string
    {
        $parts = explode(' - Invalid query: ', $msg, 2);
        // DB 오류 글에도 값이 들어간다: Duplicate entry '값' for key, Incorrect ... value: '값' for column, near 'SQL 조각' at line.
        // 글이 잘려 끝을 알 수 없으면 뒤를 모두 뺀다
        $error = preg_replace([
            "/(entry |value: ?|near )'.*'(?= for | at line )/s",
            "/(entry |value: ?|near )'(?!\\?').*$/s",
        ], "$1'?'", $parts[0]);
        if($error === null) $error = 'Query error';
        if(!isset($parts[1])) return $error;

        $sql = preg_replace(["/'(?:[^'\\\\]++|\\\\.|'')*+'/s", '/"(?:[^"\\\\]++|\\\\.|"")*+"/s'], "'?'", $parts[1]);
        // 짝이 맞지 않는 따옴표가 남으면 어디까지가 값인지 알 수 없다
        if($sql === null || strpbrk(str_replace("'?'", '', $sql), "'\"") !== false) $sql = '(생략)';
        return $error.' - Invalid query: '.$sql;
    }

    public function write_log($level, $msg)
    {
        if(is_string($msg) && strpos($msg, 'Query error: ') === 0) $msg = self::maskQueryValues($msg);

        $config =& get_config();

        if($config['sentry_log'] === TRUE) {
            if ($this->_enabled === false) {
                return false;
            }
            // make upper case
            $level_upper = strtoupper($level);

            // check logging level
            if (in_array($level_upper, $this->_sentry_options['sentry_logging_levels']) === false
                OR $this->_sentry_options['sentry_logging_level_names'][$level_upper] < $this->_sentry_options['sentry_logging_level_names'][$this->_sentry_options['sentry_log_threshold']]) {
                return false;
            } else {
                $this->_sentry_client->captureMessage($msg, array(), $level, true);
            }
        }else{
            parent::write_log($level, $msg);
        }
    }
}
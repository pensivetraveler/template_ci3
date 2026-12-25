<?php
/** module/cli 의 page_apply·page_create·resource_create 를 시험 DB 로 부른다 */
trait PageCli
{
    /** @param string $arguments 셸에 그대로 넘긴다. @param string $input 표준 입력. @return array [종료 코드, 출력] */
    private static function cli(string $arguments, string $env = 'development', string $input = ''): array
    {
        file_put_contents($inputFile = tempnam(sys_get_temp_dir(), 'cli'), $input);
        // 운영은 .env.development 를 읽지 않으므로 시험 서버(router.php)처럼 값을 넘긴다
        $values = $env === 'production' ? (new Symfony\Component\Dotenv\Dotenv())->parse(file_get_contents(FCPATH.'.env.development')) : [];
        $process = proc_open('exec php index.php module/cli '.$arguments, [['file', $inputFile, 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes, FCPATH, ['DB_DATABASE' => TestDb::name(), 'CI_ENV' => $env] + $values + getenv());
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $code = proc_close($process);
        unlink($inputFile);
        return [$code, $output];
    }

    private static function temporaryFiles(): array
    {
        return array_merge(glob(APPPATH.'{config/extra/web,config/extra/{web,admin}/resources,controllers/{web,admin}}/.resource_apply.*', GLOB_BRACE) ?: [], glob(FCPATH.'public/assets/web/img/pages/.resource_apply.*') ?: []);
    }
}

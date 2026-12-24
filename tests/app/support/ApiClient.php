<?php
/**
 * 시험 서버 HTTP 요청. 사용자마다 쿠키를 따로 둔다 (운영 모드의 Secure 쿠키도 그대로 보낸다).
 */
class ApiClient
{
    /** 시험 서버 주소. 포트는 scripts/test.sh 가 환경마다 정한다 */
    public static function base(): string
    {
        return 'http://127.0.0.1:'.(getenv('TEST_PORT') ?: '8081');
    }

    public array $cookies = [];
    public string $token = '';

    /**
     * @param array $env 이 요청에서만 쓸 환경 변수 (tests/app/router.php 가 적용)
     * @param array $extraHeaders 'Name: value' 형식의 추가 헤더
     * @param string|array $body 글자면 그대로 보낼 본문(Content-Type 도 $extraHeaders 로 준다), 목록이면 $data 와 함께 multipart 로 보낼 파일 [[칸, 파일 이름, 내용], …]
     */
    public function request(string $method, string $path, array $data = [], array $env = [], array $extraHeaders = [], $body = ''): ApiResponse
    {
        // 같은 헤더를 두 번 보내면 앞의 것만 남는다 → 주소창으로 연 것처럼 보내려면 'X-Requested-With: none'
        $headers = preg_grep('#^X-Requested-With:#i', $extraHeaders) ? $extraHeaders : array_merge(['X-Requested-With: XMLHttpRequest'], $extraHeaders);
        if ($this->token) $headers[] = 'Authorization: '.$this->token;
        if ($this->cookies) $headers[] = 'Cookie: '.implode('; ', array_map(function ($k, $v) { return "$k=$v"; }, array_keys($this->cookies), $this->cookies));
        if ($env) $headers[] = 'X-Test-Env: '.base64_encode(json_encode($env));

        $options = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30];
        $isJson = (bool)preg_grep('#^Content-Type:\s*application/json#i', $extraHeaders);
        if (is_array($body) && $body) {
            $boundary = 'test'.bin2hex(random_bytes(8));
            $headers[] = "Content-Type: multipart/form-data; boundary=$boundary";
            $options['content'] = '';
            foreach ($data ? explode('&', http_build_query($data)) : [] as $pair) {
                [$name, $value] = array_map('urldecode', explode('=', $pair, 2));
                $options['content'] .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
            }
            foreach ($body as [$name, $fileName, $content]) {
                $options['content'] .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"; filename=\"$fileName\"\r\nContent-Type: application/octet-stream\r\n\r\n$content\r\n";
            }
            $options['content'] .= "--$boundary--\r\n";
        } elseif ($data) {
            if (!$isJson) $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $options['content'] = $isJson ? json_encode($data) : http_build_query($data);
        }
        if (is_string($body) && $body !== '') $options['content'] = $body;
        $options['header'] = implode("\r\n", $headers);

        $body = file_get_contents(self::base().$path, false, stream_context_create(['http' => $options]));
        $responseHeaders = $http_response_header ?? [];

        foreach ($responseHeaders as $line) {
            if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $m)) {
                if ($m[2] === 'deleted' || $m[2] === '') unset($this->cookies[$m[1]]);
                else $this->cookies[$m[1]] = $m[2];
            }
        }
        return new ApiResponse($responseHeaders, (string)$body);
    }
}

class ApiResponse
{
    public int $status = 0;
    public array $headers;
    public string $body;
    public ?array $json;

    public function __construct(array $headers, string $body)
    {
        $this->headers = $headers;
        $this->body = $body;
        foreach ($headers as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) $this->status = (int)$m[1];
        }
        $this->json = json_decode($body, true);
    }

    public function code(): ?int
    {
        return $this->json['code'] ?? null;
    }

    public function errorTypes(): array
    {
        return array_map(function ($e) { return ($e['param'] ?? '').':'.($e['type'] ?? ''); }, $this->json['errors'] ?? []);
    }

    public function reason(): ?string
    {
        return $this->json['errors'][0]['param']['reason'] ?? null;
    }
}

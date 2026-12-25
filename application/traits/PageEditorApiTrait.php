<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 시각 빌더의 API 가 함께 쓰는 문지기 (api/PageDrafts, api/PageImages, api/SiteDrafts). 화면은 언제나 ?class=&method= 로 가리킨다.
 * 편집 권한(canEditRequest)이 없으면 무엇을 부르든 같은 404 다. 그래서 인증은 auth none 으로 두고(api_method_config) 여기서 본다.
 * 쓰는 클래스는 상수 PLATFORM(고치는 화면의 플랫폼)과 LOCATION(오류 응답의 자리 이름)을 적는다
 */
trait PageEditorApiTrait
{
    /** 다른 검사보다 먼저 편집 권한을 본다. 쓰기는 어디서 왔는지 모르는 요청(Origin·Referer 없음)도 거부한다 */
    protected function checkRequestOrigin(): void
    {
        if(!$this->canEditRequest()) show_404();

        $isRead = in_array(strtolower($this->input->method()), ['get', 'head', 'options'], true);
        if(!$isRead && (string)$this->input->server('HTTP_ORIGIN') === '' && (string)$this->input->server('HTTP_REFERER') === '') {
            $this->refuse([['path' => 'origin', 'message' => 'Origin or Referer is required']], 'origin', RestController::HTTP_FORBIDDEN);
        }
        parent::checkRequestOrigin();
    }

    /** 이 요청이 가리키는 것을 고칠 수 있는지 */
    protected function canEditRequest(): bool
    {
        return $this->canEditPage($this->requestedName('platform', self::PLATFORM), $this->requestedName('class'), $this->requestedName('method'));
    }

    protected function checkPlatformAccess(): void
    {
        if($this->flag !== self::PLATFORM) show_404();
    }

    /** 이 요청이 가리키는 화면의 메서드 설정(파일 값). 설정이나 컨트롤러가 없거나 이 사람이 고칠 수 없는 등급의 화면이면 null */
    protected function findScreenConfig(): ?array
    {
        $class = $this->requestedName('class');
        $config = ($this->config->item('route_config') ?: [])[$class]['methods'][$this->requestedName('method')] ?? null;
        $controllers = array_map(function ($file) { return strtolower(basename($file, '.php')); }, glob(APPPATH.'controllers/'.self::PLATFORM.'/[!.]*.php') ?: []);
        return is_array($config) && in_array(strtolower($class), $controllers, true) && $this->canEditScreen($config) ? $config : null;
    }

    /** 주소의 이름 하나. 설정의 이름 모양이 아니면 '' */
    private function requestedName(string $key, string $default = ''): string
    {
        $value = $this->input->get($key) ?? $default;
        return is_string($value) && preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $value) ? $value : '';
    }

    /** @param array $errors [['path' => 틀린 칸, 'message' => ], …] */
    protected function refuse(array $errors, string $type = 'invalid', int $status = RestController::HTTP_UNPROCESSABLE_ENTITY): void
    {
        $this->responseError(array_map(function (array $error) use ($type): array {
            return ['location' => self::LOCATION, 'param' => $error['path'], 'value' => null, 'type' => $type, 'msg' => $error['message']];
        }, $errors), [], $status);
    }
}

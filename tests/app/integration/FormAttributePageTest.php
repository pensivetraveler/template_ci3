<?php

/**
 * 빌더-282: 실제 화면에서도 우리 폼 헬퍼(MY_form_helper)가 쓰여 data-change-after 가 온전한 JSON 인지
 */
class FormAttributePageTest extends ApiTestCase
{
    public function testChangeAfterIsJsonOnPage(): void
    {
        self::menuId('system', 'menuAuth');
        $page = $this->systemAdmin()->request('GET', '/admin/system/menuAuth');
        $this->assertSame(200, $page->status);
        $this->assertSame(1, preg_match('/data-change-after="([^"]*)"/', $page->body, $match));
        $value = json_decode(html_entity_decode($match[1], ENT_QUOTES), true);
        $this->assertSame('onChangeTriggerAPIParams', $value['callback'] ?? null, $match[1]);
    }
}

<?php
/**
 * 켜고 끄는 스위치 (값 Y/N). docs/builder/components.md
 * 끄면 값이 오지 않으므로 API(BuilderApiCrudTrait::setData)가 'N' 으로 저장한다 — save 는 그 사실의 표시일 뿐 판정에 쓰지 않는다.
 */
return [
    'name' => 'field.onoff',
    'title' => 'On/off switch',
    'description' => 'Checkbox drawn as a switch. Sends Y when on; the API stores N when nothing is sent.',
    'category' => 'choice',
    'version' => 1,
    'props' => [],
    'assets' => ['custom-toggle'],
    'variants' => [
        'checkbox.onoff' => ['attributes' => ['data-custom-toggle' => 1], 'options' => ['Y' => 'Y']],
    ],
    'render' => ['path' => 'input', 'view' => 'onoff'],
    'js' => 'field.onoff',
    'save' => ['on' => 'Y', 'off' => 'N'],
];

<?php
/**
 * 이미지. docs/builder/components.md 7-15
 * ratio(자르기) 또는 width·height(원본 크기)를 적으면 이미지를 받기 전에 자리를 잡는다
 */
return [
    'name' => 'block.image',
    'title' => 'Image',
    'description' => 'One image, optionally a link. Write ratio, or width and height, so that the page does not shift while it loads.',
    'category' => 'content',
    'version' => 1,
    'kind' => 'static',
    'props' => [
        'src' => ['type' => 'string', 'url_ref' => 'image', 'required' => true, 'overridable' => true, 'description' => 'https address or a path of this site starting with /.'],
        'alt' => ['type' => 'lang', 'required' => true, 'allow_blank' => true, 'overridable' => true, 'description' => 'What the image tells. Write an empty string only for a decorative image. An image with link needs a text.'],
        'ratio' => ['type' => 'string', 'enum' => ['', '1x1', '4x3', '16x9', '21x9'], 'default' => '', 'overridable' => true, 'description' => 'Crop to this ratio at full width. Empty: the size of the image.'],
        'width' => ['type' => 'int', 'min' => 1, 'max' => 10000, 'overridable' => true, 'description' => 'Width of the image file in pixels. Together with height.'],
        'height' => ['type' => 'int', 'min' => 1, 'max' => 10000, 'overridable' => true, 'description' => 'Height of the image file in pixels.'],
        'link' => ['type' => 'string', 'url_ref' => 'link', 'overridable' => true],
        'new_tab' => ['type' => 'bool', 'default' => false, 'overridable' => true],
    ],
    'render' => ['path' => 'block', 'view' => 'block_image'],
    'controls' => [
        'groups' => ['content' => ['src', 'alt', 'link', 'new_tab'], 'style' => ['ratio'], 'advanced' => ['width', 'height']],
        'show_if' => ['new_tab' => 'link'],
        'sample' => ['src' => '/public/assets/web/img/sample.svg', 'alt' => 'Sample image'],
    ],
    'save' => [],
];

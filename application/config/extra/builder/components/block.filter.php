<?php
/**
 * 검색 폼 (BuilderForm). resource 를 적지 않으면 자기를 가리키는 목록의 리소스를 쓴다. docs/builder/components.md 7장
 */
return [
    'name' => 'block.filter',
    'title' => 'Filter',
    'description' => 'Search form of a list. The list points to it with settings.filter.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'filter',
    'extends' => 'block._base',
    'props' => [
    ],
    'render' => ['path' => 'block', 'view' => 'block_filter'],
    'js' => 'block.filter',
    'save' => [],
];

<?php
/**
 * 댓글 (BuilderComments): 레코드 하나에 달린 댓글·답글과 입력 폼. docs/builder/components.md 7-7
 * 볼 수 있는지는 대상 레코드의 화면(resource·method)을 볼 수 있는지로 정한다 — 상세(block.view)와 같은 기준.
 * 상세에 딸려 그려질 때(properties.isComments)는 상세 블록이 이 블록을 {id}-comments 로 품는다.
 */
return [
    'name' => 'block.comments',
    'title' => 'Comments',
    'description' => 'Comments and replies of one record, with the input form.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'comments',
    'extends' => 'block._base',
    'props' => [
        'key' => ['type' => 'mixed', 'accepts' => ['int', 'string'], 'description' => 'Record the comments belong to. Empty: the record of the screen.'],
        'commentApi' => ['type' => 'string', 'pattern' => '^([A-Za-z][A-Za-z0-9_]*)?$', 'structure' => true, 'description' => 'API of the comments, called with {identifier of the record}={key}. Empty: comments, which holds comments of articles (article_id) only.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_comments'],
    'js' => 'block.comments',
    'save' => [],
];

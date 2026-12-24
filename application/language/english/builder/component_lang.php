<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Names of blocks and their settings in the page editor (controllers/admin/PageEditor.php). The block list follows the order of this file.
 *   block => ['title', 'description', 'props' => [prop => ['label', 'help', 'options' => [value => name], 'error']], 'sample' => [prop => text of a new block]]
 * What is missing is shown as the title, prop name and value of the definition. error is shown when the server refuses the value of that prop.
 * A project writes its own names in component_web_lang.php, in the same shape (docs/builder/components.md 7-13)
 */
$align = ['start' => 'Left', 'center' => 'Center', 'end' => 'Right'];

// 위 메뉴·바닥글의 링크 하나 (편집 화면의 "사이트 모양")
$siteLink = ['text' => ['label' => 'Text'], 'url' => ['label' => 'Address'], 'new_tab' => ['label' => 'Open in a new window'], 'access' => ['label' => 'Who sees it']];

$lang['component'] = [
    'block.text' => [
        'title' => 'Text',
        'description' => 'A heading and paragraphs',
        'props' => [
            'title' => ['label' => 'Heading'],
            'html' => ['label' => 'Body'],
            'align' => ['label' => 'Alignment', 'options' => $align],
            'level' => ['label' => 'Heading size', 'help' => 'Use the largest heading only once on a page.', 'options' => ['h1' => 'Largest', 'h2' => 'Large', 'h3' => 'Small']],
        ],
        'sample' => ['title' => 'New heading', 'html' => '<p>Write your text here.</p>'],
    ],
    'block.image' => [
        'title' => 'Image',
        'description' => 'One photo or picture',
        'props' => [
            'src' => ['label' => 'Image address', 'help' => 'Filled in when you upload or choose an image. To write it yourself, start with https:// or /.'],
            'alt' => ['label' => 'Image description', 'help' => 'Read aloud to people who cannot see the image. Leave it empty only if the image is just decoration.', 'error' => 'An image with a link needs a description. Say where the link goes.'],
            'link' => ['label' => 'Address to open when clicked', 'help' => 'For example https://example.com or /about. If empty, clicking does nothing.'],
            'new_tab' => ['label' => 'Open in a new window'],
            'ratio' => ['label' => 'Crop', 'help' => 'The image fills the width, and the parts outside this shape are cut off.', 'options' => ['' => 'Do not crop', '1x1' => '1:1 (square)', '4x3' => '4:3', '16x9' => '16:9 (wide)', '21x9' => '21:9 (very wide)']],
            'width' => ['label' => 'Original width', 'help' => 'Width of the image file in pixels. With the height, it keeps the text below from jumping while the image loads. Not needed if you chose a crop.'],
            'height' => ['label' => 'Original height', 'help' => 'Height of the image file in pixels.'],
        ],
        'sample' => ['alt' => 'Sample image'],
    ],
    'block.button' => [
        'title' => 'Button',
        'description' => 'A button that opens another page',
        'props' => [
            'text' => ['label' => 'Button text'],
            'url' => ['label' => 'Address to open when clicked', 'help' => 'For example https://example.com, /about, mailto:help@example.com or tel:02-123-4567'],
            'new_tab' => ['label' => 'Open in a new window'],
            'style' => ['label' => 'Button style', 'options' => ['primary' => 'Filled', 'outline-primary' => 'Outline', 'label-primary' => 'Light']],
            'align' => ['label' => 'Position', 'options' => $align],
        ],
        'sample' => ['text' => 'Button'],
    ],
    'block.repeat' => [
        'title' => 'Cards',
        'description' => 'Several cards of the same shape',
        'props' => [
            'items' => ['label' => 'Cards', 'item' => 'Card', 'props' => [
                'title' => ['label' => 'Card title'],
                'text' => ['label' => 'Text', 'help' => 'Line breaks are kept.'],
                'image' => ['label' => 'Image address', 'help' => 'Filled in when you upload or choose an image. To write it yourself, start with https:// or /. Leave it empty for text only.'],
                'alt' => ['label' => 'Image description', 'help' => 'Read aloud to people who cannot see the image. Leave it empty only for a decorative image.'],
                'url' => ['label' => 'Address to open', 'help' => 'Leave it empty for a card that is not a link.'],
                'new_tab' => ['label' => 'Open in a new window'],
            ]],
            'resource' => ['label' => 'Data shown as cards'],
            'bind' => ['label' => 'Fields shown on a card', 'props' => [
                'title' => ['label' => 'Title', 'help' => 'Rows where this is empty are not shown.'],
                'text' => ['label' => 'Text', 'help' => 'Shown as plain text.'],
                'image' => ['label' => 'Image', 'help' => 'Pick only a field that holds an image address.'],
                'alt' => ['label' => 'Image description'],
                'key' => ['label' => 'Number'],
            ]],
            'link' => ['label' => 'Page to open when a card is clicked'],
            'filter' => ['label' => 'Field to filter by the value in the address'],
            'limit' => ['label' => 'Cards shown at a time'],
            'paging' => ['label' => 'Show page numbers and search', 'help' => 'Only one list of cards on a page can have this.'],
            'columns' => ['label' => 'Cards in a row', 'help' => 'On a PC. Tablets show up to 2 in a row and phones show 1.', 'options' => [1 => '1', 2 => '2', 3 => '3', 4 => '4']],
            'card' => ['label' => 'Card style', 'options' => ['card' => 'Box', 'plain' => 'No box']],
            'ratio' => ['label' => 'Shape of card images', 'options' => ['1x1' => '1:1', '4x3' => '4:3', '16x9' => '16:9']],
            'level' => ['label' => 'Level of card headings', 'help' => 'The order in which screen readers and search engines read headings. Place it below a "Large" heading above the cards.', 'options' => ['h2' => 'Main heading', 'h3' => 'Below a main heading']],
        ],
        'sample' => ['items' => [
            ['title' => 'Item title', 'text' => 'Describe the item.'],
            ['title' => 'Item title', 'text' => 'Describe the item.'],
            ['title' => 'Item title', 'text' => 'Describe the item.'],
        ]],
    ],

    // 정의에 controls 가 없어 새로 넣을 수는 없는 블록. 페이지에 이미 있으면 이 이름으로 보인다
    'block.record' => [
        'title' => 'One record',
        'props' => [
            'resource' => ['label' => 'Data to show'],
            'bind' => ['label' => 'Fields to show'],
            'level' => ['label' => 'Heading size', 'options' => ['h1' => 'Largest', 'h2' => 'Large', 'h3' => 'Small']],
            'files' => ['label' => 'Address that serves the attachments'],
            'back' => ['label' => 'Link back to the list'],
        ],
    ],
    'block.site-menu' => [
        'title' => 'Top menu',
        'props' => [
            'logo' => ['label' => 'Logo image', 'help' => 'Leave it empty to show the site name as text.'],
            'align' => ['label' => 'Place of the links', 'help' => 'For wide screens only. On narrow screens the links are behind a "Menu" button.', 'options' => $align],
            'links' => ['label' => 'Links', 'help' => 'A link is not shown to visitors who cannot open its page. Example: signed-in visitors do not see the sign-in link. If the site does not use sign-in or sign-up, those links are not shown at all.', 'item' => 'Link', 'props' => $siteLink],
        ],
    ],
    'block.footer' => [
        'title' => 'Footer',
        'props' => [
            'html' => ['label' => 'Text', 'help' => 'Text for every page, such as the company name, address and contact.'],
            'links' => ['label' => 'Links', 'help' => 'A link is not shown to visitors who cannot open its page. Example: signed-in visitors do not see the sign-in link. If the site does not use sign-in or sign-up, those links are not shown at all.', 'item' => 'Link', 'props' => $siteLink],
        ],
    ],
    'block.list' => ['title' => 'Table'],
    'block.filter' => ['title' => 'Search form'],
    'block.form' => ['title' => 'Form'],
    'block.tabs' => ['title' => 'Form with tabs'],
    'block.view' => ['title' => 'Details'],
    'block.comments' => ['title' => 'Comments'],
    'block.calendar' => ['title' => 'Calendar'],
    'block.chart' => ['title' => 'Chart'],
    'block.stat' => ['title' => 'Number card'],
    'block.modal-trigger' => ['title' => 'Button that opens a window'],
    'block.excel-import' => ['title' => 'Excel import'],
    'block.log-list' => ['title' => 'Log list'],
    'block.menu-list' => ['title' => 'Menu editor'],
    'block.menu-auth' => ['title' => 'Menu permissions'],
    'block.system-config' => ['title' => 'System settings'],
    'block.system-code' => ['title' => 'System codes'],
];

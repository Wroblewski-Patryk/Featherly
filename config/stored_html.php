<?php

return [
    'policy_version' => 'stored-html-v1',
    'max_html_length' => 20_000,
    'max_decode_iterations' => 5,
    'max_tree_depth' => 32,

    'allowed_elements' => [
        'a', 'b', 'blockquote', 'br', 'code', 'div', 'em',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i',
        'li', 'ol', 'p', 'pre', 's', 'span', 'strong', 'sub',
        'sup', 'u', 'ul',
    ],

    'passive_unwrap_elements' => [
        'article', 'aside', 'footer', 'header', 'main', 'nav', 'section',
    ],

    'drop_subtree_elements' => [
        'applet', 'audio', 'base', 'button', 'canvas', 'embed',
        'fieldset', 'foreignobject', 'form', 'frame', 'frameset',
        'iframe', 'img', 'input', 'link', 'math', 'meta', 'noscript',
        'object', 'optgroup', 'option', 'portal', 'script', 'select',
        'slot', 'source', 'style', 'svg', 'template', 'textarea',
        'track', 'video',
    ],

    'allowed_link_schemes' => ['http', 'https', 'mailto', 'tel'],
];

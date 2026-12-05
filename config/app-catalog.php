<?php

return [

    /*
    |--------------------------------------------------------------------------
    | App catalog
    |--------------------------------------------------------------------------
    |
    | Curated one click installs. Every entry points at a known site template
    | and a known installer. No URL or script is accepted from a request, so a
    | catalog install cannot run arbitrary code on a server.
    |
    */
    'apps' => [
        'wordpress' => [
            'name' => 'WordPress',
            'description' => 'Blog or site with the WordPress admin and its own database.',
            'category' => 'CMS',
            'site_template' => 'wordpress',
            'installer' => 'wordpress',
        ],
        'static-php' => [
            'name' => 'Static PHP',
            'description' => 'Small PHP or static site with a public document root.',
            'category' => 'Starter',
            'site_template' => 'static',
            'installer' => 'none',
        ],
    ],

];

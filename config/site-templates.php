<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Site templates
    |--------------------------------------------------------------------------
    |
    | Starter settings offered on the new site form. A template fills in the
    | PHP version, the public directory and the limits used when the daemon
    | provisions the site. Users can still change the visible fields.
    |
    */
    'templates' => [
        'laravel' => [
            'name' => 'Laravel',
            'description' => 'Modern PHP app with a public document root.',
            'settings' => [
                'php' => '8.4',
                'basepath' => '/public',
                'php_memory_limit' => '512M',
                'php_max_execution_time' => '120',
                'php_max_input_vars' => '3000',
                'php_post_max_size' => '128M',
                'nginx_upload_limit' => '64M',
                'request_timeout' => '120',
            ],
        ],
        'wordpress' => [
            'name' => 'WordPress',
            'description' => 'Classic PHP site with the web root at the top.',
            'settings' => [
                'php' => '8.3',
                'basepath' => '/',
                'php_memory_limit' => '256M',
                'php_max_execution_time' => '60',
                'php_max_input_vars' => '3000',
                'php_post_max_size' => '64M',
                'nginx_upload_limit' => '64M',
                'request_timeout' => '60',
            ],
        ],
        'static' => [
            'name' => 'Static site',
            'description' => 'Small static or plain PHP site with lean limits.',
            'settings' => [
                'php' => '8.4',
                'basepath' => '/public',
                'php_memory_limit' => '128M',
                'php_max_execution_time' => '30',
                'php_max_input_vars' => '1000',
                'php_post_max_size' => '8M',
                'nginx_upload_limit' => '8M',
                'request_timeout' => '30',
            ],
        ],
    ],

];

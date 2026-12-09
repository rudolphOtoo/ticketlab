<?php

return [
    'show_warnings' => false,
    'orientation' => 'portrait',
    'defines' => null,
    'options' => [
        'temp_dir' => is_writable(sys_get_temp_dir())
            ? sys_get_temp_dir()
            : storage_path('framework/cache'),
        'chroot' => realpath(base_path()),
        'allowed_protocols' => [
            'data://' => ['rules' => []],
            'file://' => ['rules' => []],
            'http://' => ['rules' => []],
            'https://' => ['rules' => []],
        ],
        'log_output_file' => null,
        'enable_font_subsetting' => true,
        'pdf_backend' => 'CPDF',
        'default_media_type' => 'screen',
        'default_paper_size' => 'letter',
        'default_font' => 'serif',
        'dpi' => 96,
        'enable_php' => false,
        'enable_javascript' => true,
        'enable_remote' => false,
        'font_height_ratio' => 1.1,
        'enable_html5_parser' => true,
    ],
    'public_path' => null,
];

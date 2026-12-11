<?php
/**
 * CampusOne configuration.
 *
 * Do not edit secrets here. Create config/config.local.php that returns an
 * array with only the keys you want to override, for example:
 *
 *   <?php return ['db' => ['driver' => 'mysql'], 'ai' => ['api_key' => 'sk-ant-...']];
 */
return [
    'app_name'           => 'CampusOne',
    'institution'        => 'University of Sargodha',
    'institution_short'  => 'UOS',
    'institution_domain' => 'uos.edu.pk',
    'helpdesk_email'     => 'helpdesk@uos.edu.pk',
    'timezone'           => 'Asia/Karachi',

    // Development mode: shows PHP errors, demo accounts on the sign-in page,
    // and password-reset links on screen (there is no mail server).
    'debug' => true,

    // Leave null to detect automatically (works with `php -S` and with XAMPP htdocs).
    'base_url' => null,

    'db' => [
        'driver' => 'sqlite', // 'sqlite' (no setup needed) or 'mysql' (XAMPP / MySQL 8 / MariaDB)
        'sqlite_path' => __DIR__ . '/../storage/campusone.sqlite',
        'mysql' => [
            'host'     => '127.0.0.1',
            'port'     => 3306,
            'database' => 'campusone',
            'username' => 'root',
            'password' => '',
        ],
    ],

    // Seconds of inactivity before a session expires ("Remember me" extends this to 14 days).
    'session_timeout' => 1800,

    'uploads' => [
        'max_bytes'  => 5 * 1024 * 1024,
        // Profile photos: JPEG, PNG or WebP, resized to 256 × 256 when the GD extension is enabled.
        'avatar_max_bytes' => 2 * 1024 * 1024,
        'extensions' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'txt', 'png', 'jpg', 'jpeg'],
    ],

    // AI assistant. Without an API key the assistant answers from the student's
    // records using built-in rules; with a key it also uses Claude.
    'ai' => [
        'api_key' => getenv('ANTHROPIC_API_KEY') ?: '',
        'model'   => 'claude-opus-5-5',
        'effort'  => 'low',   // low | medium | high
        'timeout' => 90,      // seconds
    ],
];

<?php
declare(strict_types=1);

/*
 * Copy this file to config/mail.local.php before configuring SMTP.
 * Do not upload mail.local.php or SMTP credentials to GitHub.
 */
return [
    'environment' => 'development',
    'app_url' => 'http://localhost',
    'smtp' => [
        'enabled' => false,
        'host' => 'smtp.example.com',
        'port' => 587,
        'username' => '',
        'password' => '',
        'encryption' => 'tls',
        'from_email' => '',
        'from_name' => 'School Care',
    ],
];

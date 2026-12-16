<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - MAIL CONFIGURATION
|--------------------------------------------------------------------------
| Keep SMTP credentials in config/mail.local.php. That file is intentionally
| excluded from Git by the project's .gitignore.
|--------------------------------------------------------------------------
*/

$configuration = [
    'environment' => getenv('SCHOOL_CARE_ENV') ?: 'development',
    'app_url' => getenv('SCHOOL_CARE_APP_URL') ?: 'http://localhost',
    'smtp' => [
        'enabled' => false,
        'host' => '',
        'port' => 587,
        'username' => '',
        'password' => '',
        'encryption' => 'tls', // 'tls' or 'ssl'
        'from_email' => '',
        'from_name' => 'School Care',
    ],
];

$localConfigurationFile = __DIR__ . '/mail.local.php';
if (is_file($localConfigurationFile)) {
    $localConfiguration = require $localConfigurationFile;

    if (is_array($localConfiguration)) {
        $configuration = array_replace_recursive($configuration, $localConfiguration);
    }
}

return $configuration;

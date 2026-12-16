<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| COMPATIBILITY WRAPPER
|--------------------------------------------------------------------------
| Keep a single source of truth for session settings. Older pages may still
| include config/security.php; delegate them to includes/session.php.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/session.php';

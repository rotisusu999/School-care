<?php

require_once __DIR__ . '/includes/session.php';

echo '<h2>School Care Session Test</h2>';

echo '<pre>';

echo 'Session Status: ';
var_dump(session_status() === PHP_SESSION_ACTIVE);

echo 'Strict Mode: ';
var_dump(ini_get('session.use_strict_mode'));

echo 'Cookie Only: ';
var_dump(ini_get('session.use_only_cookies'));

echo 'Trans SID: ';
var_dump(ini_get('session.use_trans_sid'));

echo 'GC Max Lifetime: ';
var_dump(ini_get('session.gc_maxlifetime'));

echo 'Cookie Parameters: ';
print_r(session_get_cookie_params());

echo '</pre>';

<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/function.php';

$tests = [
    'valid' => '/school-care/dashboard/index.php?test=1',

    'external' => 'https://example.com',

    'protocol_relative' => '//example.com',

    'javascript' => 'javascript:alert(1)',

    'backslash' => '\\\\example.com',

    'crlf' => "/school-care/\r\nLocation: https://example.com",
];

$case = $_GET['case'] ?? '';

if (!isset($tests[$case])) {
    http_response_code(400);
    exit('Unknown test case.');
}

try {

    redirect($tests[$case]);

} catch (InvalidArgumentException $e) {

    http_response_code(400);

    echo "REDIRECT REJECTED: " . $case;
}
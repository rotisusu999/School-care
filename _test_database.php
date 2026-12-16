<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

try {
    $status = $pdo->getAttribute(
        PDO::ATTR_CONNECTION_STATUS
    );

    echo "DATABASE CONNECTION: SUCCESS\n";
    echo "CONNECTION STATUS: " . $status;

} catch (PDOException $e) {

    echo "DATABASE CONNECTION: FAILED";

    error_log(
        '[School Care DB Test] ' . $e->getMessage()
    );
}
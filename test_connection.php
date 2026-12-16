<?php

require_once __DIR__ . '/config/database.php';

try {
    // Memeriksa koneksi dan database aktif
    $stmt = $pdo->query("
        SELECT
            DATABASE() AS database_name,
            VERSION() AS database_version
    ");

    $info = $stmt->fetch();

    // Mengambil seluruh nama tabel
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    echo "<h2>SchoolCare Database Test</h2>";

    echo "<p>Connection: SUCCESS</p>";

    echo "<p>Database: " .
        htmlspecialchars($info['database_name']) .
        "</p>";

    echo "<p>MariaDB Version: " .
        htmlspecialchars($info['database_version']) .
        "</p>";

    echo "<h3>Available Tables</h3>";

    echo "<ul>";

    foreach ($tables as $table) {
        echo "<li>" . htmlspecialchars($table) . "</li>";
    }

    echo "</ul>";

    echo "<p>Total Tables: " . count($tables) . "</p>";

} catch (PDOException $e) {
    echo "Database test failed: " .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}


<?php

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/function.php';

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Security Test</title>
</head>
<body>

    <h1>School Care Security Test</h1>

    <p>Session status:
        <?= session_status() === PHP_SESSION_ACTIVE
            ? 'ACTIVE'
            : 'INACTIVE' ?>
    </p>

    <p>CSRF token berhasil dibuat:</p>

    <p><?= (csrf_token()) ?></p>

    <form method="POST" action="test_security.php">
        <?= csrf_field() ?>

        <button type="submit">Test CSRF</button>
    </form>

    <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>

        <?php if (csrf_verify()): ?>
            <p>CSRF VALID</p>
        <?php else: ?>
            <p>CSRF INVALID</p>
        <?php endif; ?>

    <?php endif; ?>
<?php 
    echo "<h3>Test CSRF Invalid</h3>";

$_POST['csrf_token'] = 'token_salah';

if (csrf_verify()) {
    echo "CSRF INVALID TEST: GAGAL";
} else {
    echo "CSRF INVALID TEST: BERHASIL";
}
?>
</body>
</html>

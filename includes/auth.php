<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - AUTHENTICATION AND SESSION SECURITY
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/session.php';

if (!defined('SCHOOL_CARE_LOGIN_URL')) {
    define('SCHOOL_CARE_LOGIN_URL', SCHOOL_CARE_BASE_URL . '/auth/login.php');
}

if (!defined('SCHOOL_CARE_DASHBOARD_URL')) {
    define('SCHOOL_CARE_DASHBOARD_URL', SCHOOL_CARE_BASE_URL . '/dashboard/index.php');
}

if (!defined('AUTH_ALLOWED_ROLES')) {
    define('AUTH_ALLOWED_ROLES', ['admin', 'technician', 'user']);
}

if (!defined('SCHOOL_CARE_POLICY_VERSION')) {
    define('SCHOOL_CARE_POLICY_VERSION', '1.0');
}

/*
|--------------------------------------------------------------------------
| SESSION IDENTITY
|--------------------------------------------------------------------------
*/

function auth_user_data(): array
{
    $user = $_SESSION['user'] ?? [];
    return is_array($user) ? $user : [];
}

function current_user_id(): ?int
{
    $user = auth_user_data();
    $id = $_SESSION['user_id'] ?? $user['id'] ?? $user['user_id'] ?? null;

    if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) {
        return null;
    }

    return (int) $id;
}

function current_user_role(): ?string
{
    $user = auth_user_data();
    $role = $_SESSION['role'] ?? $_SESSION['user_role'] ?? $user['role'] ?? null;

    if (!is_string($role)) {
        return null;
    }

    $role = strtolower(trim($role));
    return in_array($role, AUTH_ALLOWED_ROLES, true) ? $role : null;
}

function current_user_name(): ?string
{
    $user = auth_user_data();
    $name = $_SESSION['user_name']
        ?? $user['name']
        ?? $user['user_name']
        ?? $user['username']
        ?? null;

    if (!is_string($name) || trim($name) === '') {
        return null;
    }

    return trim($name);
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

function generate_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session belum aktif.');
    }

    if (
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !preg_match('/\A[a-f0-9]{64}\z/', $_SESSION['csrf_token'])
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token): bool
{
    if (
        session_status() !== PHP_SESSION_ACTIVE ||
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !is_string($token)
    ) {
        return false;
    }

    if (
        !preg_match('/\A[a-f0-9]{64}\z/', $token) ||
        !preg_match('/\A[a-f0-9]{64}\z/', $_SESSION['csrf_token'])
    ) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

function regenerate_csrf_token(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session belum aktif.');
    }

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Backward-compatible aliases for older project pages.
function csrf_token(): string
{
    return generate_csrf_token();
}

function csrf_verify($token = null): bool
{
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? '';
    }

    return verify_csrf_token($token);
}

/*
|--------------------------------------------------------------------------
| ESTABLISH AUTHENTICATED SESSION
|--------------------------------------------------------------------------
*/

function establish_user_session(array $user): void
{
    $id = $user['id'] ?? $user['user_id'] ?? null;
    $role = $user['role'] ?? null;
    $name = $user['name'] ?? $user['user_name'] ?? $user['username'] ?? null;

    if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) {
        throw new InvalidArgumentException('ID pengguna tidak valid.');
    }

    if (!is_string($role)) {
        throw new InvalidArgumentException('Role pengguna tidak valid.');
    }

    $role = strtolower(trim($role));
    if (!in_array($role, AUTH_ALLOWED_ROLES, true)) {
        throw new InvalidArgumentException('Role pengguna tidak dikenal.');
    }

    if (!is_string($name) || trim($name) === '') {
        throw new InvalidArgumentException('Nama pengguna tidak valid.');
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session belum aktif.');
    }

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Gagal memperbarui session ID.');
    }

    $id = (int) $id;
    $name = trim($name);
    $now = time();

    $_SESSION['user_id'] = $id;
    $_SESSION['user_name'] = $name;
    $_SESSION['username'] = (string) ($user['username'] ?? '');
    $_SESSION['user_role'] = $role;
    $_SESSION['role'] = $role;
    $_SESSION['session_version'] = max(0, (int) ($user['session_version'] ?? 0));
    $_SESSION['user'] = [
        'id' => $id,
        'user_id' => $id,
        'name' => $name,
        'username' => (string) ($user['username'] ?? ''),
        'email' => (string) ($user['email'] ?? ''),
        'role' => $role,
    ];

    // These timestamps are required by check_session_timeout().
    $_SESSION['login_time'] = $now;
    $_SESSION['last_activity'] = $now;

    regenerate_csrf_token();
}

/*
|--------------------------------------------------------------------------
| SESSION DESTRUCTION
|--------------------------------------------------------------------------
*/

function destroy_user_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        $cookieOptions = [
            'expires' => time() - 42000,
            'path' => $params['path'] ?? '/',
            'secure' => (bool) ($params['secure'] ?? false),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ];

        if (!empty($params['domain'])) {
            $cookieOptions['domain'] = $params['domain'];
        }

        setcookie(session_name(), '', $cookieOptions);
    }

    session_destroy();
}

/*
|--------------------------------------------------------------------------
| SESSION TIMEOUT
|--------------------------------------------------------------------------
*/

function check_session_timeout(): void
{
    if (current_user_id() === null) {
        return;
    }

    $now = time();
    $lastActivity = $_SESSION['last_activity'] ?? null;
    $loginTime = $_SESSION['login_time'] ?? null;

    if (
        !is_int($lastActivity) ||
        !is_int($loginTime) ||
        $lastActivity > $now ||
        $loginTime > $now
    ) {
        destroy_user_session();
        header('Location: ' . SCHOOL_CARE_LOGIN_URL, true, 302);
        exit;
    }

    $idleExpired = ($now - $lastActivity) > SESSION_TIMEOUT;
    $absoluteExpired = ($now - $loginTime) > SESSION_MAX_LIFETIME;

    if ($idleExpired || $absoluteExpired) {
        destroy_user_session();
        header('Location: ' . SCHOOL_CARE_LOGIN_URL . '?timeout=1', true, 302);
        exit;
    }

    $_SESSION['last_activity'] = $now;
}

/*
|--------------------------------------------------------------------------
| AUTHENTICATION AND ROLE-BASED ACCESS CONTROL
|--------------------------------------------------------------------------
*/

function is_logged_in(): bool
{
    return current_user_id() !== null && current_user_role() !== null;
}

/**
 * Revalidate the authenticated identity against the current database row.
 * This makes account deactivation, soft deletion, role changes, and
 * session_version increments effective on the next protected request.
 */
function auth_validate_current_session(): ?array
{
    $userId = current_user_id();
    $sessionRole = current_user_role();

    if ($userId === null || $sessionRole === null) {
        return null;
    }

    require_once __DIR__ . '/database.php';
    $pdo = school_care_pdo();

    $statement = $pdo->prepare(
        'SELECT id, name, username, email, role, is_active,
                deleted_at, session_version, policy_accepted_version
         FROM users
         WHERE id = :user_id
         LIMIT 1'
    );
    $statement->execute([':user_id' => $userId]);
    $user = $statement->fetch(PDO::FETCH_ASSOC);

    if (!is_array($user)) {
        return null;
    }

    $databaseRole = strtolower(trim((string) ($user['role'] ?? '')));
    $databaseVersion = max(0, (int) ($user['session_version'] ?? 0));
    $sessionVersion = isset($_SESSION['session_version'])
        ? (int) $_SESSION['session_version']
        : null;

    if (
        (int) ($user['is_active'] ?? 0) !== 1 ||
        $user['deleted_at'] !== null ||
        !in_array($databaseRole, AUTH_ALLOWED_ROLES, true) ||
        $databaseRole !== $sessionRole ||
        ($sessionVersion !== null && $sessionVersion !== $databaseVersion) ||
        ($sessionVersion === null && $databaseVersion !== 0)
    ) {
        return null;
    }

    // Older sessions created before session_version was stored are accepted
    // only while the database version is still zero.
    $_SESSION['session_version'] = $databaseVersion;

    // Keep the policy version from the database available to the shared footer.
    // This value is refreshed on every protected request, so the browser cannot
    // decide whether the policy has been accepted.
    $acceptedPolicyVersion = $user['policy_accepted_version'] ?? null;
    $_SESSION['policy_accepted_version'] = is_string($acceptedPolicyVersion)
        ? $acceptedPolicyVersion
        : null;

    $_SESSION['user_name'] = (string) $user['name'];
    $_SESSION['username'] = (string) $user['username'];
    $_SESSION['user_role'] = $databaseRole;
    $_SESSION['role'] = $databaseRole;
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'user_id' => (int) $user['id'],
        'name' => (string) $user['name'],
        'username' => (string) $user['username'],
        'email' => (string) $user['email'],
        'role' => $databaseRole,
    ];

    return $user;
}

function require_login(): void
{
    check_session_timeout();

    if (!is_logged_in()) {
        header('Location: ' . SCHOOL_CARE_LOGIN_URL, true, 302);
        exit;
    }

    try {
        $user = auth_validate_current_session();
    } catch (Throwable $exception) {
        error_log('[School Care Auth] Session validation failed: ' . $exception->getMessage());
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Layanan autentikasi sementara tidak tersedia. Silakan coba kembali.');
    }

    if ($user === null) {
        destroy_user_session();
        header('Location: ' . SCHOOL_CARE_LOGIN_URL . '?session_invalid=1', true, 302);
        exit;
    }

    $acceptedVersion = $user['policy_accepted_version'] ?? null;
    $currentScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));

    if (
        $acceptedVersion !== SCHOOL_CARE_POLICY_VERSION &&
        $currentScript !== 'policy.php'
    ) {
        header(
            'Location: ' . SCHOOL_CARE_BASE_URL . '/auth/policy.php',
            true,
            302
        );
        exit;
    }
}

function require_role($allowedRoles): void
{
    require_login();

    if (!is_array($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }

    $allowedRoles = array_values(array_filter(
        array_map(
            static fn($role): string => is_string($role) ? strtolower(trim($role)) : '',
            $allowedRoles
        ),
        static fn(string $role): bool => in_array($role, AUTH_ALLOWED_ROLES, true)
    ));

    if (!in_array(current_user_role(), $allowedRoles, true)) {
        http_response_code(403);
        exit('403 Forbidden: Anda tidak memiliki akses.');
    }
}

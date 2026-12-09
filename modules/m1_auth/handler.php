<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m1_auth handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';

// TODO: implement your module's endpoints here (see contracts/).

$path = trim((string) $rest, '/');
$method = strtoupper(http_method());

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function auth_normalize_is_admin(mixed $value): ?int
{
    if ($value === null) {
        return 0;
    }
    if (is_bool($value)) {
        return $value ? 1 : 0;
    }
    if (is_int($value) && ($value === 0 || $value === 1)) {
        return $value;
    }
    if (is_string($value) && ($value === '0' || $value === '1')) {
        return (int) $value;
    }
    return null;
}

function auth_ensure_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function auth_insert_user(PDO $pdo, string $username, string $passwordHash, int $isAdmin): int
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'pgsql') {
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password_hash, is_admin) VALUES (:username, :password_hash, :is_admin) RETURNING id'
        );
        $stmt->execute([
            ':username' => $username,
            ':password_hash' => $passwordHash,
            ':is_admin' => $isAdmin,
        ]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            send_error(500, 'USER_CREATE_FAILED');
        }
        return (int) $id;
    }

    return db_insert_and_get_id($pdo, 'users', [
        'username' => $username,
        'password_hash' => $passwordHash,
        'is_admin' => $isAdmin,
    ]);
}


send_error(501, 'NOT_IMPLEMENTED', ['module' => 'm1_auth', 'rest' => $rest]);

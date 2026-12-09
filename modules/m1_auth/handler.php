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

switch ($path) {
    case 'register':
        if ($method !== 'POST') {
            send_error(405, 'METHOD_NOT_ALLOWED');
        }

        $body = json_body();
        $rawUsername = $body['username'] ?? '';
        $username = is_string($rawUsername) ? trim($rawUsername) : '';
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        $isAdmin = array_key_exists('is_admin', $body)
            ? auth_normalize_is_admin($body['is_admin'])
            : 0;

        $fields = [];
        if ($username === '') {
            $fields['username'] = 'required';
        } 

        if ($password === '') {
            $fields['password'] = 'required';
        } 

        if ($isAdmin === null) {
            $fields['is_admin'] = 'must be 0 or 1';
        }

        if ($fields !== []) {
            send_error(422, 'VALIDATION', ['fields' => $fields]);
        }

        $pdo = db();

        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
        $checkStmt->execute([':username' => $username]);
        if ($checkStmt->fetch() !== false) {
            send_error(409, 'USERNAME_TAKEN');
        }

        if (strlen($username) < 3 || strlen($username) > 50) {
            send_error(422, 'VALIDATION', [
                'fields' => ['username' => 'must be between 3 and 50 characters'],
            ]);
        }

        if (strlen($password) < 6) {
            send_error(422, 'VALIDATION', [
                'fields' => ['password' => 'must be at least 6 characters'],
            ]);
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            send_error(500, 'PASSWORD_HASH_FAILED');
        }

        try {
            $newId = auth_insert_user($pdo, $username, $passwordHash, $isAdmin);
        } catch (PDOException $e) {
            $sqlState = (string) $e->getCode();
            if ($sqlState === '23000' || $sqlState === '23505' || str_contains($e->getMessage(), 'UNIQUE')) {
                send_error(409, 'USERNAME_TAKEN');
            }
            throw $e;
        }

        send_json(201, [
            'id' => $newId,
            'username' => $username,
            'is_admin' => $isAdmin,
        ]);

 case 'login':
        if ($method !== 'POST') {
            send_error(405, 'METHOD_NOT_ALLOWED');
        }

        $body = json_body();
        $username = is_string($body['username'] ?? null) ? trim($body['username']) : '';
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';

        if ($username === '' || $password === '') {
            send_error(401, 'INVALID_CREDENTIALS');
        }

        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT id, username, password_hash, is_admin FROM users WHERE username = :username LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();

        if (
            $user === false ||
            !is_string($user['password_hash'] ?? null) ||
            !password_verify($password, $user['password_hash'])
        ) {
            send_error(401, 'INVALID_CREDENTIALS');
        }

        session_regenerate_id(true);

        $userId = (int) $user['id'];
        $userName = (string) $user['username'];
        $userIsAdmin = (int) ($user['is_admin'] ?? 0);

        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = $userName;
        $_SESSION['is_admin'] = $userIsAdmin;
        $token = auth_ensure_token();

        send_json(200, [
            'id' => $userId,
            'username' => $userName,
            'is_admin' => $userIsAdmin,
            'token' => $token,
        ]);
    
 case 'logout':
        if ($method !== 'POST') {
            send_error(405, 'METHOD_NOT_ALLOWED');
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?: '/',
                    'domain' => $params['domain'] ?: '',
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }

        session_destroy();

        send_json(200, ['ok' => true]);

 case 'me':
        if ($method !== 'GET') {
            send_error(405, 'METHOD_NOT_ALLOWED');
        }

        $sessionUserId = $_SESSION['user_id'] ?? null;
        if (!is_int($sessionUserId) && !(is_string($sessionUserId) && ctype_digit($sessionUserId))) {
            send_error(401, 'AUTH_REQUIRED');
        }

        $pdo = db();
        $stmt = $pdo->prepare('SELECT id, username, is_admin FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $sessionUserId]);
        $user = $stmt->fetch();

        if ($user === false) {
            $_SESSION = [];
            session_destroy();
            send_error(401, 'AUTH_REQUIRED');
        }

        send_json(200, [
            'id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'is_admin' => (int) $user['is_admin'],
        ]);

 default:
        send_error(404, 'NOT_FOUND', ['module' => 'm1_auth', 'rest' => $rest]);


}

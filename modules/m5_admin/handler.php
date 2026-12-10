<?php
declare(strict_types=1);

/**
 * m5_admin: product CRUD and sales report (admin only).
 */

$rest   = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo    = db();

/** Allow only a logged-in admin; returns the admin's user id. */
function admin_require(PDO $pdo): int
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }

    $uid  = (int) $_SESSION['user_id'];
    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $row = $stmt->fetch();

    if (!$row || (int) $row['is_admin'] !== 1) {
        send_error(403, 'FORBIDDEN');
    }

    return $uid;
}

/** Cast DB values to the types the contract expects. */
function admin_format_product(array $row): array
{
    return [
        'id'          => (int) $row['id'],
        'category_id' => (int) $row['category_id'],
        'name'        => $row['name'],
        'price'       => (float) $row['price'],
        'stock'       => (int) $row['stock'],
    ];
}

/** Record an admin action in admin_log. */
function admin_log_action(PDO $pdo, int $adminId, string $action): void
{
    $pdo->prepare(
        'INSERT INTO admin_log (admin_id, action, created_at) VALUES (?, ?, ?)'
    )->execute([$adminId, $action, gmdate('c')]);
}

/** Returns an array of field => message; empty means valid. */
function admin_validate_product(array $b): array
{
    $fields = [];

    if (trim((string) ($b['name'] ?? '')) === '') {
        $fields['name'] = 'required';
    }
    if (!isset($b['price']) || !is_numeric($b['price']) || (float) $b['price'] < 0) {
        $fields['price'] = 'must be >= 0';
    }
    if (isset($b['stock']) && (!is_numeric($b['stock']) || (int) $b['stock'] < 0)) {
        $fields['stock'] = 'must be >= 0';
    }
    if (empty($b['category_id']) || !is_numeric($b['category_id'])) {
        $fields['category_id'] = 'required';
    }

    return $fields;
}

switch (true) {

    // POST /products
    case $method === 'POST' && $rest === '/products':
        $adminId = admin_require($pdo);

        $b      = json_body();
        $fields = admin_validate_product($b);
        if ($fields) {
            send_error(422, 'VALIDATION', ['fields' => $fields]);
        }

        $product = [
            'category_id' => (int) $b['category_id'],
            'name'        => trim((string) $b['name']),
            'price'       => (float) $b['price'],
            'stock'       => isset($b['stock']) ? (int) $b['stock'] : 0,
        ];

        $id = db_insert_and_get_id($pdo, 'products', $product);
        admin_log_action($pdo, $adminId, 'create_product:' . $id);

        send_json(201, admin_format_product(['id' => $id] + $product));

    // PUT /products/{id}
    case $method === 'PUT' && preg_match('#^/products/(\d+)$#', $rest, $m):
        $adminId = admin_require($pdo);

        $id   = (int) $m[1];
        $stmt = $pdo->prepare('SELECT id FROM products WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            send_error(404, 'NOT_FOUND');
        }

        $b      = json_body();
        $fields = admin_validate_product($b);
        if ($fields) {
            send_error(422, 'VALIDATION', ['fields' => $fields]);
        }

        $pdo->prepare(
            'UPDATE products SET category_id = ?, name = ?, price = ?, stock = ? WHERE id = ?'
        )->execute([
            (int) $b['category_id'],
            trim((string) $b['name']),
            (float) $b['price'],
            (int) ($b['stock'] ?? 0),
            $id,
        ]);

        admin_log_action($pdo, $adminId, 'update_product:' . $id);

        $stmt = $pdo->prepare(
            'SELECT id, category_id, name, price, stock FROM products WHERE id = ?'
        );
        $stmt->execute([$id]);

        send_json(200, admin_format_product($stmt->fetch()));

    // DELETE /products/{id}
    case $method === 'DELETE' && preg_match('#^/products/(\d+)$#', $rest, $m):
        $adminId = admin_require($pdo);

        $id   = (int) $m[1];
        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            send_error(404, 'NOT_FOUND');
        }

        admin_log_action($pdo, $adminId, 'delete_product:' . $id);

        send_json(200, ['deleted' => true]);

    // GET /reports/sales
    case $method === 'GET' && $rest === '/reports/sales':
        admin_require($pdo);

        $rows = $pdo->query(
            'SELECT order_id, user_id, total, created_at FROM v_sales ORDER BY order_id'
        )->fetchAll();

        $data = array_map(
            fn(array $r): array => [
                'order_id'   => (int) $r['order_id'],
                'user_id'    => (int) $r['user_id'],
                'total'      => (float) $r['total'],
                'created_at' => $r['created_at'],
            ],
            $rows
        );

        $revenue = round(array_sum(array_column($data, 'total')), 2);

        send_json(200, ['data' => $data, 'revenue' => $revenue]);

    default:
        send_error(404, 'NOT_FOUND');
}
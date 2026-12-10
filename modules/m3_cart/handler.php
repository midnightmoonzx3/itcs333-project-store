<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

function cart_require_user(): int
{
    if (empty($_SESSION['user_id'])) send_error(401, 'AUTH_REQUIRED');
    return (int) $_SESSION['user_id'];
}

function cart_line(array $r): array
{
    $unit = (float) $r['price'];
    $qty = (int) $r['qty'];
    return [
        'id' => (int) $r['id'],
        'product_id' => (int) $r['product_id'],
        'qty' => $qty,
        'unit_price' => $unit,
        'subtotal' => round($unit * $qty, 2),
    ];
}

switch (true) {
    case $method === 'GET' && $rest === '':
        $user_id = cart_require_user();
        $stmt = $pdo->prepare(
            'SELECT c.id, c.product_id, c.qty, p.price
            FROM cart_items c JOIN products p ON c.product_id = p.id
            WHERE c.user_id = ? ORDER BY c.id'
        );
        $stmt->execute([$user_id]);
        $lines = array_map('cart_line', $stmt->fetchAll());
        send_json(200, [
            'data' => $lines,
            'total' => round(array_sum(array_column($lines, 'subtotal')), 2)
        ]);
    case $method === 'POST' && $rest === '':
        $user_id = cart_require_user();
        $b = json_body();
        $product_id = param_id(isset($b['product_id']) ? (string) $b['product_id'] : null);
        $qty = (isset($b['qty']) ? (int) $b['qty'] : 0);
        if (!$product_id) send_error(422, 'VALIDATION', ['fields' => ['product_id' => 'required']]);
        if ($qty < 1) send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
        $p = $pdo->prepare('SELECT id, price FROM products WHERE id = ?');
        $p->execute([$product_id]);
        $product = $p->fetch();
        if (!$product) send_error(404, 'PRODUCT_NOT_FOUND');
        $id = db_insert_and_get_id($pdo, 'cart_items', [
            'user_id' => $user_id,
            'product_id' => $product_id,
            'qty' => $qty
        ]);
        send_json(201, cart_line ([
            'id' => $id, 'product_id' => $product_id, 'qty' => $qty, 'price' => $product['price'],
        ]));
    case $method === 'PATCH' && preg_match('#^/(\d+)$#', $rest, $mm):
        $user_id = cart_require_user();
        $b = json_body();
        $qty = (isset($b['qty']) ? (int) $b['qty'] : 0);
        if ($qty < 1) send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
        $stmt = $pdo->prepare(
            'SELECT c.id, c.product_id, p.price
            FROM cart_items c JOIN products p ON p.id = c.product_id
            WHERE c.user_id = ? AND c.id = ?'
        );
        $stmt->execute([$user_id, (int) $mm[1]]);
        $row = $stmt->fetch();
        if (!$row) send_error(404, 'NOT_FOUND');
        $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ?')
            ->execute([$qty, (int) $mm[1]]);
        send_json(200, cart_line([
            'id' => (int) $mm[1], 'product_id' => $row['product_id'],
            'qty' => $qty, 'price' => $row['price'],
        ]));

    case $method === 'DELETE' && preg_match('#^/(\d+)$#', $rest, $mm):
        $user_id = cart_require_user();
        $stmt = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ? AND id = ?');
        $stmt->execute([$user_id, (int) $mm[1]]);
        if ($stmt->rowCount() === 0) send_error(404, 'NOT_FOUND');
        send_json(200, ['deleted' => true]);

    default:
        send_error(404, 'NOT_FOUND');
}
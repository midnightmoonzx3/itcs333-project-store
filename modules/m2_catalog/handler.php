<?php
declare(strict_types=1);

/**
 * m2_catalog: product list/detail and categories.
 */

$rest   = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo    = db();

/** Cast DB values to the types the contract expects. */
function catalog_format_product(array $row): array
{
    return [
        'id'          => (int) $row['id'],
        'category_id' => (int) $row['category_id'],
        'name'        => $row['name'],
        'price'       => (float) $row['price'],
        'stock'       => (int) $row['stock'],
    ];
}

switch (true) {

    // GET /products  (optional filters: category_id, q)
    case $method === 'GET' && $rest === '/products':
        $sql  = 'SELECT id, category_id, name, price, stock FROM products WHERE 1=1';
        $args = [];

        if (isset($_GET['category_id']) && is_numeric($_GET['category_id'])) {
            $sql   .= ' AND category_id = ?';
            $args[] = (int) $_GET['category_id'];
        }

        if (isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
            $sql   .= ' AND LOWER(name) LIKE LOWER(?)';
            $args[] = '%' . trim((string) $_GET['q']) . '%';
        }

        $sql .= ' ORDER BY id';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);
        $products = array_map('catalog_format_product', $stmt->fetchAll());

        send_json(200, ['data' => $products]);

    // GET /products/{id}
    case $method === 'GET' && preg_match('#^/products/(\d+)$#', $rest, $m):
        $stmt = $pdo->prepare(
            'SELECT id, category_id, name, price, stock FROM products WHERE id = ?'
        );
        $stmt->execute([(int) $m[1]]);
        $row = $stmt->fetch();

        if (!$row) {
            send_error(404, 'NOT_FOUND');
        }

        send_json(200, catalog_format_product($row));

    // GET /categories
    case $method === 'GET' && $rest === '/categories':
        $rows = $pdo->query('SELECT id, name FROM categories ORDER BY id')->fetchAll();

        $categories = array_map(
            fn(array $r): array => [
                'id'   => (int) $r['id'],
                'name' => $r['name'],
            ],
            $rows
        );
//
        send_json(200, ['data' => $categories]);

    default:
        send_error(404, 'NOT_FOUND');
}
<?php
/**
 * Shopping list API (PHP + MySQL)
 *
 * GET     items.php             -> list all items
 * POST    items.php             -> add an item        body: {"name": "Milk"}
 * PUT     items.php             -> update an item     body: {"id": 1, "completed": true}
 * DELETE  items.php?id=1        -> delete an item
 *
 * Compatible with PHP 7.4+.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- Configuration -------------------------------------------------------
$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    error_log('items.php: config.php is missing');
    respond(500, ['error' => 'Server is not configured.']);
}
$config = require $configFile;

// ---- Optional CORS (only needed if the page is on a different domain) ----
if (!empty($config['allowed_origin'])) {
    header('Access-Control-Allow-Origin: ' . $config['allowed_origin']);
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Vary: Origin');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---- Database connection -------------------------------------------------
try {
    $pdo = new PDO(
        sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['db_host'],
            $config['db_port'] ?? 3306,
            $config['db_name']
        ),
        $config['db_user'],
        $config['db_pass'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            // rowCount() counts matched rows, not only changed rows
            PDO::MYSQL_ATTR_FOUND_ROWS   => true,
        ]
    );
} catch (PDOException $e) {
    error_log('items.php: DB connection failed: ' . $e->getMessage());
    respond(500, ['error' => 'Could not connect to the database.']);
}

// ---- Helpers -------------------------------------------------------------
function readJsonBody(): array
{
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($data)) {
        respond(400, ['error' => 'Request body must be valid JSON.']);
    }
    return $data;
}

function formatItem(array $row): array
{
    return [
        'id'         => (int) $row['id'],
        'name'       => $row['name'],
        'completed'  => (bool) $row['completed'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

function fetchItem(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM shopping_items WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ? formatItem($row) : null;
}

// ---- Routes --------------------------------------------------------------
try {
    switch ($method) {
        case 'GET':
            $rows = $pdo
                ->query('SELECT * FROM shopping_items ORDER BY created_at ASC, id ASC')
                ->fetchAll();
            respond(200, array_map('formatItem', $rows));
            break;

        case 'POST':
            $body = readJsonBody();
            $name = isset($body['name']) && is_string($body['name']) ? trim($body['name']) : '';
            if ($name === '' || mb_strlen($name) > 255) {
                respond(400, ['error' => 'Name is required (1 to 255 characters).']);
            }
            $stmt = $pdo->prepare('INSERT INTO shopping_items (name) VALUES (:name)');
            $stmt->execute([':name' => $name]);
            respond(201, fetchItem($pdo, (int) $pdo->lastInsertId()));
            break;

        case 'PUT':
            $body = readJsonBody();
            if (!isset($body['id']) || !is_numeric($body['id']) || !isset($body['completed'])) {
                respond(400, ['error' => 'Both "id" and "completed" are required.']);
            }
            $id = (int) $body['id'];
            $stmt = $pdo->prepare('UPDATE shopping_items SET completed = :completed WHERE id = :id');
            $stmt->execute([
                ':completed' => filter_var($body['completed'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
                ':id'        => $id,
            ]);
            $item = fetchItem($pdo, $id);
            if ($item === null) {
                respond(404, ['error' => 'Item not found.']);
            }
            respond(200, $item);
            break;

        case 'DELETE':
            if (!isset($_GET['id']) || !ctype_digit((string) $_GET['id'])) {
                respond(400, ['error' => 'A numeric "id" query parameter is required.']);
            }
            $stmt = $pdo->prepare('DELETE FROM shopping_items WHERE id = :id');
            $stmt->execute([':id' => (int) $_GET['id']]);
            if ($stmt->rowCount() === 0) {
                respond(404, ['error' => 'Item not found.']);
            }
            respond(200, ['success' => true]);
            break;

        default:
            header('Allow: GET, POST, PUT, DELETE, OPTIONS');
            respond(405, ['error' => 'Method not allowed.']);
    }
} catch (PDOException $e) {
    error_log('items.php: query failed: ' . $e->getMessage());
    respond(500, ['error' => 'Database error.']);
}

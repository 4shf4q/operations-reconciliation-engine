<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); echo '[]'; exit; }
$q = $_GET['q'] ?? '';
if (!is_string($q) || !mb_check_encoding($q, 'UTF-8') || mb_strlen($q) > 100) { http_response_code(400); echo '[]'; exit; }
$q = trim($q);
if (mb_strlen($q) < 3) { echo '[]'; exit; }
try {
    $db = database(config(), 'portfolio_ops_demo');
    $prefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $stmt = $db->prepare("SELECT id, name FROM customers WHERE name LIKE ? ESCAPE '!' ORDER BY name, id LIMIT 100");
    $stmt->bind_param('s', $prefix); $stmt->execute();
    echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC), JSON_THROW_ON_ERROR);
} catch (Throwable $e) { http_response_code(500); echo '[]'; }

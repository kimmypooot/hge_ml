<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/imis.php';
require_once __DIR__ . '/../includes/functions.php';

$key = imis_feed_key();

if ($key === '') {
    http_response_code(404);
    exit;
}

// Some SAPIs/proxies drop $_SERVER['HTTP_AUTHORIZATION']; getallheaders() still
// has it in that case, so both are tried before giving up.
$header = $_SERVER['HTTP_AUTHORIZATION']
    ?? (function_exists('getallheaders') ? (getallheaders()['Authorization'] ?? '') : '');
$token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';

if (!hash_equals($key, $token)) {
    http_response_code(401);
    exit;
}

header('Content-Type: application/json');

echo json_encode([
    'version' => 1,
    'generated_at' => date('c'),
    'metrics' => get_imis_summary(get_pdo()),
]);

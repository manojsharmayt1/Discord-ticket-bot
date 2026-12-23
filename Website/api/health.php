<?php
require_once __DIR__ . '/../includes/config.php';
header('Content-Type: application/json; charset=utf-8');
try {
    db()->query('SELECT 1');
    echo json_encode(['ok'=>true,'app'=>APP_NAME,'database'=>'connected','time'=>date(DATE_ATOM)]);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'database'=>'connection_failed','message'=>'Check config.php and SQL import.']);
}

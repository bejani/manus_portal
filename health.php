<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');
try {
    db()->query('SELECT 1')->fetchColumn();
    http_response_code(200);
    echo json_encode(['status' => 'ok', 'database' => 'ok', 'request_id' => $GLOBALS['_app_request_id']], JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    app_log('Database health check failed', $exception);
    http_response_code(503);
    echo json_encode(['status' => 'degraded', 'database' => 'unavailable', 'request_id' => $GLOBALS['_app_request_id']], JSON_UNESCAPED_SLASHES);
}

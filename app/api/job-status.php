<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/auth.php';

header('Content-Type: application/json');
if (!fwd_is_logged_in()) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['id'] ?? ''));
$jobFile = FWD_JOBS . '/' . $id . '.json';
if (!is_file($jobFile)) {
    http_response_code(404);
    echo json_encode(['error' => 'Job not found']);
    exit;
}
echo file_get_contents($jobFile);

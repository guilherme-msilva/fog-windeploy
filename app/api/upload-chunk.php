<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/auth.php';

header('Content-Type: application/json');
if (!fwd_is_logged_in() || !fwd_verify_csrf()) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)($_POST['filename'] ?? '')));
$index    = (int)($_POST['chunk_index'] ?? -1);
$total    = (int)($_POST['total_chunks'] ?? 0);

if (!str_ends_with(strtolower($filename), '.iso') || $index < 0 || $total <= 0 || !isset($_FILES['chunk'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid chunk parameters']);
    exit;
}

$target = FWD_UPLOADS . '/' . $filename;
$part   = $target . '.part';
$mode   = $index === 0 ? 'wb' : 'ab';

$in  = fopen($_FILES['chunk']['tmp_name'], 'rb');
$out = fopen($part, $mode);
if (!$in || !$out) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to open upload stream']);
    exit;
}
stream_copy_to_stream($in, $out);
fclose($in);
fclose($out);

if ($index + 1 === $total) {
    rename($part, $target);
}

echo json_encode(['ok' => true, 'chunk' => $index, 'done' => ($index + 1 === $total)]);

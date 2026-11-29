<?php
declare(strict_types=1);
require __DIR__ . '/analytics-common.php';
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST'); http_response_code(405); exit;
}
// JSON requests from other origins require a successful CORS preflight.
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json' ||
    ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
    http_response_code(415); exit;
}
$event = json_decode(file_get_contents('php://input', false, null, 0, 513), true);
$page = $event['page'] ?? null;
$id = $event['visitor'] ?? '';
if (!is_string($page) || !isset(ANALYTICS_PAGES[$page]) || !is_string($id) ||
    ($id !== '' && !preg_match('/^[a-f0-9]{32}$/D', $id))) {
    http_response_code(400); exit;
}
try {
    $config = analytics_config();
    $visitor = $id === '' ? '' : hash_hmac('sha256', $id, $config['visitor_key']);
    $day = (new DateTimeImmutable('now', new DateTimeZone('America/Chicago')))->format('Y-m-d');
    $query = analytics_db()->prepare('INSERT INTO visits (day,page,visitor,views) VALUES (?,?,?,1)
        ON CONFLICT(day,page,visitor) DO UPDATE SET views=views+1');
    $query->execute([$day, $page, $visitor]);
    http_response_code(204);
} catch (Throwable $error) { analytics_unavailable($error); }

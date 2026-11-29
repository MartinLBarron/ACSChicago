<?php
declare(strict_types=1);
require dirname(__DIR__) . '/analytics-common.php';
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Referrer-Policy: no-referrer');
$local = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true);
if (!$local && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off')) {
    http_response_code(403); exit('Open this page using HTTPS.');
}
try { $config = analytics_config(); } catch (Throwable $error) { analytics_unavailable($error); }
session_name('chicago_rent_admin');
session_start(['use_strict_mode' => true, 'use_only_cookies' => true,
    'cookie_path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/',
    'cookie_secure' => !$local, 'cookie_httponly' => true, 'cookie_samesite' => 'Strict']);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$credential = hash_hmac('sha256', $config['username'] . "\0" . $config['password_hash'], $config['visitor_key']);
$signedIn = hash_equals($credential, $_SESSION['credential'] ?? '') &&
    ($_SESSION['last_active'] ?? 0) > time() - 1800;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403); exit('Reload the page and try again.');
    }
    if (($_POST['action'] ?? '') === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: ./', true, 303); exit;
    }
    $user = $_POST['username'] ?? null;
    $password = $_POST['password'] ?? null;
    if (is_string($user) && is_string($password) && hash_equals($config['username'], $user)
        && password_verify($password, $config['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION = ['credential' => $credential, 'last_active' => time(), 'csrf' => bin2hex(random_bytes(32))];
        header('Location: ./', true, 303); exit;
    }
    $signedIn = false;
    unset($_SESSION['credential']);
    http_response_code(401);
    $error = 'Username or password was incorrect.';
}
if (!$signedIn) {
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin sign in · Chicago Rent</title><link rel="stylesheet" href="admin.css"></head>
<body><header>Chicago Rent</header><main><h1>Admin sign in</h1>
<?php if ($error !== ''): ?><p role="alert"><?= h($error) ?></p><?php endif ?>
<form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
<label>Username<input name="username" autocomplete="username" required></label>
<label>Password<input type="password" name="password" autocomplete="current-password" required></label>
<button type="submit">Sign in</button></form></main></body></html>
<?php
    exit;
}
$_SESSION['last_active'] = time();
session_write_close();
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function n($x): string { return number_format((int)$x); }

$period = ($_GET['period'] ?? '') === 'monthly' ? 'monthly' : 'daily';
$page = $_GET['page'] ?? '';
if (!is_string($page) || !isset(ANALYTICS_PAGES[$page])) $page = '';
$today = new DateTimeImmutable('today', new DateTimeZone('America/Chicago'));
$counts = "COALESCE(SUM(views),0) AS views, COUNT(DISTINCT NULLIF(visitor,'')) AS visitors";
try {
    $db = analytics_db();
    $db->beginTransaction();
    $totals = $db->query("SELECT $counts FROM visits")->fetch();
    $byPage = $db->query("SELECT page, $counts FROM visits GROUP BY page")->fetchAll(PDO::FETCH_UNIQUE);
    $first = $db->query('SELECT MIN(day) FROM visits')->fetchColumn();
    $monthly = $period === 'monthly';
    $start = $monthly ? ($first ? new DateTimeImmutable(substr($first,0,7).'-01', $today->getTimezone()) : $today->modify('first day of this month'))
                      : $today->modify('-29 days');
    $bucket = $monthly ? "substr(day,1,7)" : "day";
    $sql = "SELECT $bucket AS bucket, $counts FROM visits WHERE day >= ?";
    $args = [$start->format('Y-m-d')];
    if ($page !== '') { $sql .= ' AND page = ?'; $args[] = $page; }
    $query = $db->prepare($sql . ' GROUP BY bucket ORDER BY bucket');
    $query->execute($args);
    $observed = $query->fetchAll(PDO::FETCH_UNIQUE);
    $db->commit();
} catch (Throwable $error) { analytics_unavailable($error); }
$dates = [];
for ($d = $start; $d <= $today; $d = $d->modify($monthly ? '+1 month' : '+1 day')) {
    $key = $d->format($monthly ? 'Y-m' : 'Y-m-d');
    $dates[$key] = $observed[$key] ?? ['views'=>0,'visitors'=>0];
}
$peak = max(1, max(array_column($dates, 'views')));
$pagePeak = max(array_merge([1], array_column($byPage, 'views')));
$pageScope = ANALYTICS_PAGES[$page] ?? 'All pages';
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Site statistics · Chicago Rent</title><link rel="stylesheet" href="admin.css"></head>
<body><header><span class="stars" aria-hidden="true">✶ ✶ ✶ ✶</span> Chicago Rent</header>
<main><form method="post" class="sign-out"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><button name="action" value="logout">Sign out</button></form><h1>Site statistics</h1>
<div class="totals"><div><h2>Unique visitors</h2><strong><?= n($totals['visitors']) ?></strong></div>
<div><h2>Page views</h2><strong><?= n($totals['views']) ?></strong></div></div>
<p><?= $first ? 'All-time totals since the first recorded visit on '.h($first).'.' : 'No visits recorded yet.' ?>
A unique visitor is a browser with a first-party identifier. Repeat views count each time. Browsers that block storage contribute views only.</p>
<section><h2>Traffic over time</h2>
<form method="get"><label>Period<select name="period"><option value="daily" <?= !$monthly?'selected':'' ?>>Daily · last 30 days</option><option value="monthly" <?= $monthly?'selected':'' ?>>Monthly · all time</option></select></label>
<label>Page<select name="page"><option value="">All pages</option><?php foreach (ANALYTICS_PAGES as $key=>$label): ?><option value="<?= h($key) ?>" <?= $page===$key?'selected':'' ?>><?= h($label) ?></option><?php endforeach ?></select></label><button>Apply</button></form>
<h3><?= h($pageScope) ?> · <?= $monthly?'monthly':'daily' ?> traffic</h3>
<div class="legend"><span>Unique visitors</span><span>Page views</span></div>
<figure aria-label="Visitor and page-view chart. Exact counts are in the table below.">
<div class="scale"><span><?= n($peak) ?></span><span>0</span></div><div class="plot" aria-hidden="true"><?php foreach ($dates as $date=>$countsForDate): ?>
<div class="pair" title="<?= h($date) ?> · <?= n($countsForDate['visitors']) ?> unique visitors · <?= n($countsForDate['views']) ?> page views"><i style="height:<?= 100*$countsForDate['visitors']/$peak ?>%"></i><b style="height:<?= 100*$countsForDate['views']/$peak ?>%"></b></div><?php endforeach ?></div></figure>
<div class="axis"><span><?= h(array_key_first($dates)) ?></span><span><?= h(array_key_last($dates)) ?></span></div>
<details><summary>Show traffic table</summary><table><caption><?= h($pageScope) ?> · Chicago time</caption><thead><tr><th scope="col">Period</th><th scope="col">Unique visitors</th><th scope="col">Page views</th></tr></thead><tbody>
<?php foreach (array_reverse($dates,true) as $date=>$row): ?><tr><th scope="row"><?= h($date) ?></th><td><?= n($row['visitors']) ?></td><td><?= n($row['views']) ?></td></tr><?php endforeach ?></tbody></table></details></section>
<section><h2>All-time traffic by page</h2><table><thead><tr><th scope="col">Page</th><th scope="col">Unique visitors</th><th scope="col">Page views</th></tr></thead><tbody>
<?php foreach (ANALYTICS_PAGES as $key=>$label): ?><tr><th scope="row"><?= h($label) ?></th><td><?= n($byPage[$key]['visitors'] ?? 0) ?></td><td class="views"><span class="page-bar" aria-hidden="true" style="width:<?= 80*($byPage[$key]['views'] ?? 0)/$pagePeak ?>%"></span><span><?= n($byPage[$key]['views'] ?? 0) ?></span></td></tr><?php endforeach ?></tbody></table>
<p>One browser can visit several pages or return on several days. Each total counts that browser once within its own scope.</p></section>
</main></body></html>

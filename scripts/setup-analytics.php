<?php
// Run from a terminal, outside the public web directory.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 2 || !is_dir($argv[1])) {
    fwrite(STDERR, "Usage: php scripts/setup-analytics.php /path/to/public-web-root\n");
    exit(1);
}
$root = realpath($argv[1]);
$private = getenv('CHICAGO_RENT_PRIVATE_DIR') ?: dirname($root) . '/chicago-rent-private';
if (!str_starts_with($private, '/')) { fwrite(STDERR, "Use an absolute private directory.\n"); exit(1); }
umask(0077);
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "Enable PDO SQLite first.\n"); exit(1); }
if (!is_dir($private) && !mkdir($private, 0700)) exit(1);
$resolved = realpath($private);
if (!$resolved || $resolved === $root || str_starts_with($resolved, $root . '/')) {
    fwrite(STDERR, "Choose a directory outside the web root.\n"); exit(1);
}
fwrite(STDERR, "Paste the PHP password hash generated on your Mac and press Enter:\n");
$hash = trim((string) fgets(STDIN));
if (!preg_match('/^\$2y\$\d{2}\$[.\/A-Za-z0-9]{53}$/D', $hash)) {
    fwrite(STDERR, "Expected a complete PHP bcrypt hash.\n"); exit(1);
}
$config = ['username' => 'admin', 'password_hash' => $hash,
           'visitor_key' => bin2hex(random_bytes(32))];
$file = @fopen($private . '/config.json', 'x');
if (!$file) { fwrite(STDERR, "Cannot create config.json. Existing credentials are preserved.\n"); exit(1); }
fwrite($file, json_encode($config, JSON_THROW_ON_ERROR));
fclose($file);
echo "Configured admin. Sign in with your chosen password.\n";

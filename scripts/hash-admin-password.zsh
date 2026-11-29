#!/bin/zsh
# Generate a PHP password hash locally. Only the hash is written to stdout.
set -eu
IFS= read -rs 'chosen?Admin password: ' </dev/tty
print -u2
IFS= read -rs 'again?Confirm password: ' </dev/tty
print -u2
if [[ -z $chosen || $chosen != $again ]]; then
    print -u2 'Enter the same nonempty password twice.'
    exit 1
fi
printf '%s' "$chosen" | php -r '
$p = stream_get_contents(STDIN);
if (strlen($p) > 72) { fwrite(STDERR, "Choose a password of at most 72 bytes.\n"); exit(1); }
echo password_hash($p, PASSWORD_BCRYPT), PHP_EOL;
'

#!/usr/bin/env bash
# End-to-end tests for the Best AI server, with fake OpenAI and Google servers.
# Needs: PHP 8.1+ (curl, pdo_mysql, sodium), a local MySQL/MariaDB you can reach as root,
# python3 with the "websockets" package. Nothing real is called and no real keys are used.
#   ./tests/server/run.sh          (KEEP=1 ./tests/server/run.sh keeps the servers up for the test kit's step 4)
set -eu
HERE=$(cd "$(dirname "$0")" && pwd)
REPO=$(cd "$HERE/../.." && pwd)
WORK=$(mktemp -d)
cp -r "$REPO/server" "$WORK/server"
openssl genrsa -out "$WORK/sa.pem" 2048 2>/dev/null
python3 - "$WORK" <<'PY'
import json, sys
w = sys.argv[1]
json.dump({"type": "service_account", "client_email": "tester@proj.iam.gserviceaccount.com",
           "private_key": open(w + '/sa.pem').read(), "token_uri": "http://127.0.0.1:8775/sa-token"}, open(w + '/sa.json', 'w'))
PY
mysql -uroot -e "DROP DATABASE IF EXISTS bestai_test; CREATE DATABASE bestai_test CHARACTER SET utf8mb4;
  CREATE USER IF NOT EXISTS 'bat'@'localhost' IDENTIFIED BY 'batpass'; GRANT ALL ON bestai_test.* TO 'bat'@'localhost'; FLUSH PRIVILEGES;"
mysql -uroot bestai_test < "$REPO/server/schema.sql"
cat > "$WORK/server/private/config.php" <<PHP
<?php
return [
  'db' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'bestai_test', 'user' => 'bat', 'pass' => 'batpass'],
  'base_url' => 'http://127.0.0.1:8080',
  'openai_api_key' => 'sk-test-key',
  'openai_base_url' => 'http://127.0.0.1:8775/v1',
  'openai_realtime_url' => 'ws://127.0.0.1:8776/v1/realtime',
  'google_client_id' => 'test-client.apps.googleusercontent.com',
  'google_client_secret' => 'test-secret',
  'google_token_url' => 'http://127.0.0.1:8775/token',
  'play_package_name' => 'app.screentranslator',
  'play_service_account_file' => '$WORK/sa.json',
  'play_api_base' => 'http://127.0.0.1:8775/androidpublisher/v3',
  'app_secret' => 'dGVzdC1zZWNyZXQtdGhhdC1pcy1sb25nLWVub3VnaC0xMjM0NTY3ODkw',
  'setup_key' => 'my-setup-key-123',
  'cron_key' => 'cron-key-1234567890',
  'allow_http' => true,
];
PHP
python3 "$HERE/fakes.py" > "$WORK/fakes.log" 2>&1 & FAKES=$!
(cd "$WORK/server/public" && php -S 127.0.0.1:8080 > "$WORK/php.log" 2>&1) & PHPSRV=$!
trap 'kill $FAKES $PHPSRV 2>/dev/null; rm -rf "$WORK"' EXIT INT TERM
sleep 2
cd "$HERE"
python3 -I server_test.py | tail -3
python3 -I admin_test.py | tail -3
python3 -I delete_test.py | tail -2
echo "PHP warnings:"; grep -i "warning\|fatal\|deprecated" "$WORK/php.log" | grep -v "Content-Length of" || echo "  none"
if [ "${KEEP:-0}" = "1" ]; then
  # Fresh database for the app-side test (test kit step 4), then keep the servers running.
  mysql -uroot bestai_test -e "DELETE FROM sessions; DELETE FROM users; DELETE FROM free_gifts; DELETE FROM rate_limits;"
  echo "Servers running on 127.0.0.1:8080 (stop with Ctrl+C)."
  wait
fi

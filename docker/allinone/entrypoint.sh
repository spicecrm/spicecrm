#!/bin/bash
set -euo pipefail

# All-in-one entrypoint: brings up MariaDB and Elasticsearch inside this same
# container (in addition to Apache/PHP), then generates api/config.php exactly
# like docker/spicecrm/entrypoint.sh does. Intended for local/dev/demo/test use.
# The container exits with an error when MariaDB or Elasticsearch do not come
# up, and on SIGTERM/SIGINT (docker stop, Kubernetes) it stops Apache,
# Elasticsearch and MariaDB in that order so the database shuts down cleanly -
# give it time to do so (docker stop -t 60, terminationGracePeriodSeconds).
# There is no supervisor restarting a service that dies later on. For anything
# long-lived, run MySQL/Elasticsearch as separate services instead (see
# Dockerfile.spicecrm).

: "${DB_HOST:=127.0.0.1}"
: "${DB_PORT:=3306}"
: "${DB_NAME:=spicecrm}"
: "${DB_USER:=spicecrm}"
: "${DB_PASSWORD:=spicecrm}"

: "${ES_HOST:=127.0.0.1}"
: "${ES_PORT:=9200}"
: "${ES_PROTOCOL:=http}"
: "${ES_HTTPS:=false}"
: "${ES_USER:=elastic}"
: "${ES_PASSWORD:=elastic}"
: "${ES_PREFIX:=spicecrm_}"
# a single node has nowhere to put replicas: with the Elasticsearch default of 1 every index stays yellow
: "${ES_REPLICAS:=0}"

: "${SITE_URL:=http://localhost:8080/api}"
: "${FRONTEND_URL:=http://localhost:8080/}"
: "${UNIQUE_KEY:=}"
: "${CHROME_PATH:=/usr/bin/chromium}"
: "${DB_START_TIMEOUT:=120}"
: "${ES_START_TIMEOUT:=180}"

# prints an error and stops the container with a non-zero exit code
fail() {
    echo "ERROR: $*" >&2
    exit 1
}

# If no UNIQUE_KEY was passed in, generate one (32 hex chars, e.g.
# 231de97dc39df3eec7015f260f623bf5) instead of falling back to a fixed
# placeholder. Stored inside the /var/lib/mysql volume so it survives
# container recreation (not just restarts) as long as that volume is kept -
# see docker/readme.md for the -v spicecrm-mysql-data:/var/lib/mysql example.
UNIQUE_KEY_FILE="/var/lib/mysql/.spicecrm_unique_key"
if [ -z "${UNIQUE_KEY}" ]; then
    if [ -f "${UNIQUE_KEY_FILE}" ]; then
        UNIQUE_KEY="$(cat "${UNIQUE_KEY_FILE}")"
        echo "No UNIQUE_KEY provided - reusing the one generated on a previous start (${UNIQUE_KEY_FILE})."
    else
        UNIQUE_KEY="$(od -An -tx1 -N16 /dev/urandom | tr -d ' \n')"
        mkdir -p "$(dirname "${UNIQUE_KEY_FILE}")"
        echo "${UNIQUE_KEY}" > "${UNIQUE_KEY_FILE}"
        echo "No UNIQUE_KEY provided - generated a new random one and stored it in ${UNIQUE_KEY_FILE}."
    fi
fi

# ---- MariaDB --------------------------------------------------------------
if [ ! -d /var/lib/mysql/mysql ]; then
    echo "Initializing MariaDB data directory..."
    mariadb-install-db --user=mysql --datadir=/var/lib/mysql >/dev/null
fi
chown -R mysql:mysql /var/lib/mysql

echo "Starting MariaDB..."
mysqld_safe --datadir=/var/lib/mysql &
MYSQLD_SAFE_PID=$!

waited=0
until mysqladmin ping --silent 2>/dev/null; do
    kill -0 "${MYSQLD_SAFE_PID}" 2>/dev/null || fail "MariaDB died while starting up."
    [ "${waited}" -ge "${DB_START_TIMEOUT}" ] && fail "MariaDB did not come up within ${DB_START_TIMEOUT}s."
    sleep 1
    waited=$((waited + 1))
done
echo "MariaDB is up."

mysql -uroot <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'%' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'%';
FLUSH PRIVILEGES;
SQL

# mariadb-install-db creates anonymous users (''@'localhost', ''@'<hostname>') on an empty data
# directory, e.g. a fresh volume or Kubernetes disk. For local connections they are more specific than
# '${DB_USER}'@'%' and win, so SpiceCRM gets "Access denied". Dropped on every start, no-op once they are gone.
mysql -uroot -N -e "SELECT CONCAT(QUOTE(user), '@', QUOTE(host)) FROM mysql.user WHERE user = '' AND is_role = 'N'" \
    | while read -r anonymous; do
        if mysql -uroot -e "DROP USER ${anonymous}"; then
            echo "Dropped anonymous MariaDB user ${anonymous}."
        else
            echo "WARNING: could not drop anonymous MariaDB user ${anonymous}." >&2
        fi
    done
echo "Database '${DB_NAME}' and user '${DB_USER}' are ready."

# ---- Elasticsearch ----------------------------------------------------------
mkdir -p /run/elasticsearch
chown -R elasticsearch:elasticsearch /var/lib/elasticsearch /var/log/elasticsearch /run/elasticsearch

echo "Starting Elasticsearch..."
# -d returns once the node has started or failed; on Apple Silicon an amd64 image fails here (no seccomp under emulation)
su -s /bin/bash elasticsearch -c \
    "/usr/share/elasticsearch/bin/elasticsearch -d -p /run/elasticsearch/elasticsearch.pid" \
    || fail "Elasticsearch did not start, see the output above and /var/log/elasticsearch/."

waited=0
until code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${ES_PORT}/"); [ "$code" = "200" ] || [ "$code" = "401" ]; do
    kill -0 "$(cat /run/elasticsearch/elasticsearch.pid 2>/dev/null)" 2>/dev/null || fail "Elasticsearch died while starting up, see /var/log/elasticsearch/."
    [ "${waited}" -ge "${ES_START_TIMEOUT}" ] && fail "Elasticsearch did not answer within ${ES_START_TIMEOUT}s."
    sleep 2
    waited=$((waited + 2))
done
echo "Elasticsearch is up."

printf '%s\n%s\n' "${ES_PASSWORD}" "${ES_PASSWORD}" \
    | /usr/share/elasticsearch/bin/elasticsearch-reset-password -i -b -f -u "${ES_USER}" >/dev/null 2>&1
echo "Elasticsearch user '${ES_USER}' password set."

# indices created before ES_REPLICAS was applied (e.g. an existing volume) get the replica count too
curl -sf -o /dev/null -u "${ES_USER}:${ES_PASSWORD}" -H 'Content-Type: application/json' \
    -X PUT "http://127.0.0.1:${ES_PORT}/${ES_PREFIX}*/_settings?allow_no_indices=true" \
    -d "{\"index\": {\"number_of_replicas\": ${ES_REPLICAS}}}" \
    || echo "WARNING: could not set number_of_replicas on the existing ${ES_PREFIX}* indices." >&2

# ---- api/config.php ---------------------------------------------------------
# Intentionally excluded from the image (.dockerignore / api/.gitignore) and
# regenerated on every start from environment variables above.
cat > /var/www/html/api/config.php <<PHP
<?php
\$spice_config = [
  'dbconfig' => [
    'db_host_name' => '${DB_HOST}',
    'db_port' => '${DB_PORT}',
    'db_user_name' => '${DB_USER}',
    'db_password' => '${DB_PASSWORD}',
    'db_manager' => 'MysqliManager',
    'db_type' => 'mysql',
    'db_name' => '${DB_NAME}'
  ],
  'dbconfigoption' => [
    'persistance' => true,
    'autofree' => false,
    'debug' => 0,
    'ssl' => false,
    'collation' => 'utf8mb4_unicode_ci',
    'charset' => 'utf8mb4'
  ],
  'fts' => [
    'https' => ${ES_HTTPS},
    'username' => '${ES_USER}',
    'password' => '${ES_PASSWORD}',
    'protocol' => '${ES_PROTOCOL}',
    'server' => '${ES_HOST}',
    'port' => '${ES_PORT}',
    'prefix' => '${ES_PREFIX}',
    'number_of_replicas' => ${ES_REPLICAS}
  ],
  'site_url' => '${SITE_URL}',
  'frontend_url' => '${FRONTEND_URL}',
  'cache_dir' => 'cache/',
  'session_dir' => '',
  'tmp_dir' => 'cache/xml/',
  'media_files_dir' => 'media/',
  'upload_dir' => 'upload/',
  'unique_key' => '${UNIQUE_KEY}',
  'verify_client_ip' => false,
  'logger' => [
    'level' => 'fatal,error',
    'file' => [
      'ext' => 'log',
      'name' => 'spicecrm',
      'dateFormat' => '%c',
      'maxSize' => '10MB',
      'maxLogs' => 10,
      'suffix' => ''
    ]
  ]
];
PHP

mkdir -p /var/www/html/api/cache /var/www/html/api/upload /var/www/html/api/media /var/www/html/api/custom
chown -R www-data:www-data /var/www/html/api/cache /var/www/html/api/upload /var/www/html/api/media /var/www/html/api/custom

cron
echo "Cron started (api/cron.php runs every minute)."

# stops Elasticsearch and MariaDB cleanly, waiting for both to exit
stop_services() {
    local es_pid waited
    es_pid="$(cat /run/elasticsearch/elasticsearch.pid 2>/dev/null || true)"
    if [ -n "${es_pid}" ] && kill -0 "${es_pid}" 2>/dev/null; then
        echo "Stopping Elasticsearch..."
        kill -TERM "${es_pid}" 2>/dev/null || true
        waited=0
        while kill -0 "${es_pid}" 2>/dev/null && [ "${waited}" -lt 60 ]; do
            sleep 1
            waited=$((waited + 1))
        done
    fi
    echo "Stopping MariaDB..."
    mysqladmin -uroot shutdown 2>/dev/null || true
    wait "${MYSQLD_SAFE_PID}" 2>/dev/null || true
    echo "All services stopped."
}

# docker stop / Kubernetes send SIGTERM to this script (PID 1): stop Apache first, then the services
shutdown() {
    echo "Shutdown requested, stopping Apache..."
    kill -TERM "${APP_PID}" 2>/dev/null || true
    wait "${APP_PID}" 2>/dev/null || true
    stop_services
    exit 0
}
trap shutdown TERM INT

# Apache runs as a child instead of replacing this script, so the trap above can still run. setsid gives it a process
# group of its own: on SIGTERM Apache signals its whole process group, which would otherwise be this script's group
# with MariaDB and Elasticsearch in it - they would get killed in parallel instead of stopped in order.
setsid "$@" &
APP_PID=$!
set +e
wait "${APP_PID}"
app_exit=$?
# only reached when Apache stopped by itself: stop the services too and pass its exit code on
echo "Apache exited with code ${app_exit}."
stop_services
exit "${app_exit}"

#!/bin/bash
set -euo pipefail

# api/config.php is only generated when the database is fully described by
# environment variables. A half-filled set (e.g. DB_HOST but no DB_NAME) would
# silently fall back to placeholder defaults and point the instance at a
# database nobody asked for, so it is treated the same as "not configured":
# no config.php is written and SpiceCRM starts its installer instead.
# DB_PORT is not part of this set - it defaults per database type below.
DB_ENV_VARS=(DB_HOST DB_NAME DB_USER DB_PASSWORD)
missing_db_vars=()
for var in "${DB_ENV_VARS[@]}"; do
    if [ -z "${!var:-}" ]; then
        missing_db_vars+=("${var}")
    fi
done

# DB_TYPE is the 'db_type' DBManagerFactory dispatches on; DB_MANAGER is the
# matching driver class in api/include/SpiceDictionary/database. The factory
# only consults db_type when db_manager is non-empty, so both are always
# written. Port, charset and collation defaults follow the chosen type and can
# each be overridden on their own.
: "${DB_TYPE:=mysql}"
case "${DB_TYPE}" in
    mysql|mysqli)
        : "${DB_MANAGER:=MysqliManager}"
        : "${DB_PORT:=3306}"
        : "${DB_CHARSET:=utf8mb4}"
        : "${DB_COLLATION:=utf8mb4_unicode_ci}"
        ;;
    pgsql)
        : "${DB_MANAGER:=PostgreSQLManager}"
        : "${DB_PORT:=5432}"
        : "${DB_CHARSET:=UTF8}"
        # PostgreSQLManager reports collation support as false
        : "${DB_COLLATION:=}"
        ;;
    oci8)
        : "${DB_MANAGER:=OCI8Manager}"
        : "${DB_PORT:=1521}"
        : "${DB_CHARSET:=AL32UTF8}"
        : "${DB_COLLATION:=}"
        ;;
    mssql)
        : "${DB_MANAGER:=SqlsrvManager}"
        : "${DB_PORT:=1433}"
        : "${DB_CHARSET:=}"
        : "${DB_COLLATION:=}"
        ;;
    *)
        echo "Unsupported DB_TYPE '${DB_TYPE}' - use one of mysql, pgsql, oci8, mssql." >&2
        exit 1
        ;;
esac

: "${ES_HOST:=elasticsearch}"
: "${ES_PORT:=9200}"
: "${ES_PROTOCOL:=http}"
: "${ES_USER:=}"
: "${ES_PASSWORD:=}"
: "${ES_PREFIX:=spicecrm_}"

: "${SITE_URL:=http://localhost:8080/api}"
: "${FRONTEND_URL:=http://localhost:8080/}"
: "${UNIQUE_KEY:=changeme-please-set-a-real-unique-key}"
: "${CHROME_PATH:=/usr/bin/chromium}"

# api/config.php is intentionally excluded from the image (.dockerignore / api/.gitignore)
# and is regenerated on every start from environment variables, so persist DB_/ES_/UNIQUE_KEY
# across deployments via your .env file rather than relying on container state.
if [ ${#missing_db_vars[@]} -gt 0 ]; then
    if [ ${#missing_db_vars[@]} -eq ${#DB_ENV_VARS[@]} ]; then
        echo "No DB_* environment variables set - leaving api/config.php untouched, SpiceCRM will start its installer."
    else
        echo "Incomplete database configuration (missing: ${missing_db_vars[*]}) - leaving api/config.php untouched, SpiceCRM will start its installer."
    fi
else
cat > /var/www/html/api/config.php <<PHP
<?php
\$spice_config = [
  'dbconfig' => [
    'db_host_name' => '${DB_HOST}',
    'db_port' => '${DB_PORT}',
    'db_user_name' => '${DB_USER}',
    'db_password' => '${DB_PASSWORD}',
    'db_manager' => '${DB_MANAGER}',
    'db_type' => '${DB_TYPE}',
    'db_name' => '${DB_NAME}'
  ],
  'dbconfigoption' => [
    'persistance' => true,
    'autofree' => false,
    'debug' => 0,
    'ssl' => false,
    'collation' => '${DB_COLLATION}',
    'charset' => '${DB_CHARSET}'
  ],
  'fts' => [
    'https' => ${ES_HTTPS:-false},
    'username' => '${ES_USER}',
    'password' => '${ES_PASSWORD}',
    'protocol' => '${ES_PROTOCOL}',
    'server' => '${ES_HOST}',
    'port' => '${ES_PORT}',
    'prefix' => '${ES_PREFIX}'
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
fi

mkdir -p /var/www/html/api/cache /var/www/html/api/upload /var/www/html/api/media /var/www/html/api/custom
chown -R www-data:www-data /var/www/html/api/cache /var/www/html/api/upload /var/www/html/api/media /var/www/html/api/custom

cron
echo "Cron started (api/cron.php runs every minute)."

exec "$@"

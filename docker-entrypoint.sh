#!/bin/bash
set -euo pipefail

APP_DIR="/var/www/html"
APP_ENV="${APP_ENV:-development}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-nuahseasonalapp_db}"
DB_USER="${DB_USER:-nuahn}"
DB_PASS="${DB_PASS:-}"

if [ -z "$DB_PASS" ]; then
    if [ "$APP_ENV" = "production" ]; then
        echo "FATAL: DB_PASS must be explicitly set when APP_ENV=production." >&2
        exit 1
    fi
    DB_PASS="nuahn_dev_only_$(head -c 8 /dev/urandom | od -An -tx1 | tr -d ' \n')"
    export DB_PASS
fi

USE_LOCAL_DB=1
if [ "$DB_HOST" != "127.0.0.1" ] && [ "$DB_HOST" != "localhost" ]; then
    USE_LOCAL_DB=0
fi

# ---------------------------------------------------------------------------
# Persistent storage
# ---------------------------------------------------------------------------
DATA_ROOT="${DATA_ROOT:-/data}"
if [ -d "$DATA_ROOT" ]; then
    DATADIR="$DATA_ROOT/mysql"
    UPLOADS_DIR="$DATA_ROOT/uploads"
    echo "Persistent storage: $DATA_ROOT"
else
    DATADIR="/var/lib/mysql"
    UPLOADS_DIR="$APP_DIR/uploads"
    echo "No $DATA_ROOT mount: using container-local storage"
fi

mkdir -p "$UPLOADS_DIR/jobs"
if [ ! -f "$UPLOADS_DIR/jobs/.htaccess" ]; then
    printf "Options -Indexes\nRequire all denied\n" > "$UPLOADS_DIR/jobs/.htaccess"
fi
if [ "$UPLOADS_DIR" != "$APP_DIR/uploads" ]; then
    if [ -d "$APP_DIR/uploads" ] && [ ! -L "$APP_DIR/uploads" ]; then
        cp -rn "$APP_DIR/uploads/." "$UPLOADS_DIR/" 2>/dev/null || true
        rm -rf "$APP_DIR/uploads"
    fi
    ln -sfn "$UPLOADS_DIR" "$APP_DIR/uploads"
fi
chown -R www-data:www-data "$UPLOADS_DIR"
chmod 755 "$DATA_ROOT" 2>/dev/null || true

# Helper to invoke mysql against either local socket or external DB_HOST
run_mysql() {
    if [ "$USE_LOCAL_DB" -eq 1 ]; then
        mysql "$@"
    else
        MYSQL_PWD="$DB_PASS" mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$@"
    fi
}

if [ "$USE_LOCAL_DB" -eq 1 ]; then
    mkdir -p /etc/mysql/mariadb.conf.d
    cat > /etc/mysql/mariadb.conf.d/99-low-mem.cnf <<EOF
[mysqld]
datadir = ${DATADIR}
performance_schema = OFF
innodb_buffer_pool_size = 32M
innodb_log_buffer_size = 4M
key_buffer_size = 16M
max_connections = 30
bind-address = 127.0.0.1
EOF

    mkdir -p /var/run/mysqld "$DATADIR"
    chown mysql:mysql /var/run/mysqld
    chown -R mysql:mysql "$DATADIR"

    FIRST_BOOT=0
    if [ ! -d "$DATADIR/mysql" ]; then
        echo "Empty datadir: initializing MariaDB system tables in $DATADIR..."
        mariadb-install-db --user=mysql --datadir="$DATADIR" --skip-test-db > /dev/null
        FIRST_BOOT=1
    fi

    echo "Starting local MariaDB..."
    setsid service mariadb start || setsid /etc/init.d/mariadb start

    for i in $(seq 1 30); do
        if mysqladmin ping --silent 2>/dev/null; then
            echo "MariaDB is ready."
            break
        fi
        sleep 1
    done

    # Safely escape single quotes in DB_PASS / DB_USER for SQL
    ESC_USER="${DB_USER//\'/\'\'}"
    ESC_PASS="${DB_PASS//\'/\'\'}"
    mysql -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    mysql -e "CREATE USER IF NOT EXISTS '${ESC_USER}'@'localhost' IDENTIFIED BY '${ESC_PASS}';"
    mysql -e "CREATE USER IF NOT EXISTS '${ESC_USER}'@'127.0.0.1' IDENTIFIED BY '${ESC_PASS}';"
    mysql -e "ALTER USER '${ESC_USER}'@'localhost' IDENTIFIED BY '${ESC_PASS}';"
    mysql -e "ALTER USER '${ESC_USER}'@'127.0.0.1' IDENTIFIED BY '${ESC_PASS}';"
    mysql -e "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES ON \`${DB_NAME}\`.* TO '${ESC_USER}'@'localhost';"
    mysql -e "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES ON \`${DB_NAME}\`.* TO '${ESC_USER}'@'127.0.0.1';"
    mysql -e "FLUSH PRIVILEGES;"
else
    echo "Using external database ${DB_HOST}:${DB_PORT}/${DB_NAME}"
fi

TABLE_COUNT=$(run_mysql -N -s -e "SELECT count(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}';")
if [ "${TABLE_COUNT:-0}" -eq "0" ]; then
    echo "Database ${DB_NAME} is empty: importing base schema..."
    run_mysql "${DB_NAME}" < "$APP_DIR/database/nuahseasonalapp_db.sql"
    echo "Base schema imported."
else
    echo "Database ${DB_NAME} already has ${TABLE_COUNT} tables: keeping existing data."
fi

# Idempotent schema migrations (fail fast so broken schema never boots silently)
if [ -f "$APP_DIR/database/migrations.sql" ]; then
    run_mysql "${DB_NAME}" < "$APP_DIR/database/migrations.sql"
    echo "Database migrations applied."
fi

# Optional demo seed (refused in production)
if [ "${NUAHN_DEMO_SEED:-0}" = "1" ] && [ "$APP_ENV" != "production" ] && [ -f "$APP_DIR/database/demo_seed.sql" ]; then
    run_mysql "${DB_NAME}" < "$APP_DIR/database/demo_seed.sql"
    echo "Demo seed applied (non-production)."
fi

# Generate config/db.php reading runtime env vars (never echoes PDO exception details to HTTP clients)
cat > "$APP_DIR/config/db.php" <<'EOF'
<?php
$host    = getenv('DB_HOST') ?: '127.0.0.1';
$port    = getenv('DB_PORT') ?: '3306';
$db      = getenv('DB_NAME') ?: 'nuahseasonalapp_db';
$user    = getenv('DB_USER') ?: 'nuahn';
$pass    = (string) (getenv('DB_PASS') ?: '');
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];
try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(503);
    die('Service temporarily unavailable.');
}
EOF
chown root:www-data "$APP_DIR/config/db.php"
chmod 640 "$APP_DIR/config/db.php"

CRON_PID=""
APACHE_PID=""
shutdown_all() {
    echo "Stopping Apache, cron loop, and MariaDB..."
    [ -n "$CRON_PID" ] && kill -TERM "$CRON_PID" 2>/dev/null || true
    [ -n "$APACHE_PID" ] && kill -TERM "$APACHE_PID" 2>/dev/null || true
    [ -n "$APACHE_PID" ] && wait "$APACHE_PID" 2>/dev/null || true
    if [ "$USE_LOCAL_DB" -eq 1 ]; then
        mysqladmin shutdown 2>/dev/null || true
        for i in $(seq 1 25); do
            pgrep -x mariadbd > /dev/null || break
            sleep 1
        done
        if pgrep -x mariadbd > /dev/null; then
            service mariadb stop || true
        fi
    fi
    exit 0
}
trap shutdown_all SIGTERM SIGINT

(
    sleep 30
    while true; do
        php "$APP_DIR/scripts/auto_release.php" 2>&1 || true
        sleep 300
    done
) &
CRON_PID=$!

rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
apache2-foreground &
APACHE_PID=$!
wait "$APACHE_PID" || true
APACHE_PID=""
shutdown_all

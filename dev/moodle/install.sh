#!/usr/bin/env bash
# Installs and seeds the development Moodle, then initialises PHPUnit. Safe to run again.
# Run it through dev/install.sh, which starts the containers first.
set -euo pipefail
cd /var/www/html
export HOME=/tmp COMPOSER_HOME=/tmp/composer
PUB="${MOODLE_PUBLIC:+public/}"
as_web() { runuser -u www-data -- "$@"; }

# Wait (up to 60 s) for the database, then tell "no Moodle tables" (exit 10) from any other failure.
state_check='
$type = getenv("MOODLE_DB_TYPE") ?: "pgsql";
$host = getenv("MOODLE_DB_HOST"); $name = getenv("MOODLE_DB_NAME");
$user = getenv("MOODLE_DB_USER"); $pass = getenv("MOODLE_DB_PASSWORD");
if ($type === "pgsql") {
    $conn = @pg_connect(sprintf("host=%s dbname=%s user=%s password=%s connect_timeout=3", $host, $name, $user, $pass));
    if (!$conn) {
        exit(20);
    }
    $result = @pg_query($conn, "SELECT to_regclass(\x27public.mdl_config\x27)");
    if (!$result) {
        exit(30);
    }
    exit(pg_fetch_result($result, 0, 0) ? 0 : 10);
}
// MariaDB and MySQL (Moodle types mariadb and mysqli).
mysqli_report(MYSQLI_REPORT_OFF);
$conn = mysqli_init();
$conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
if (!@$conn->real_connect($host, $user, $pass, $name)) {
    exit(20);
}
$result = $conn->query("SHOW TABLES LIKE \x27mdl\\_config\x27");
if (!$result) {
    exit(30);
}
exit($result->num_rows ? 0 : 10);'
status=20
for _ in $(seq 1 30); do
    status=0
    php -r "$state_check" || status=$?
    [ "$status" -ne 20 ] && break
    sleep 2
done
case "$status" in
    0) echo "Moodle is installed in the database." ;;
    # The installer only takes the password as an argument, which every user of the host can read
    # in the process list. It gets a throwaway value; the real one is set from the environment below.
    10) : "${MOODLE_ADMIN_PASSWORD:?MOODLE_ADMIN_PASSWORD not set}"
        as_web php admin/cli/install_database.php --agree-license \
            --adminuser=admin --adminpass="Tmp-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')-aA1!" \
            --adminemail=admin@example.invalid --fullname="Assessment summary dev" --shortname=asdev ;;
    20) echo "ERROR: the database did not accept connections within 60 s." >&2; exit 1 ;;
    *) echo "ERROR: could not tell whether Moodle is installed (check status $status); not installing." >&2; exit 1 ;;
esac
as_web php admin/cli/upgrade.php --non-interactive

# Set the administrator's password from the environment (never on a command line, never echoed).
set_admin_password='
define("CLI_SCRIPT", true);
require("/var/www/html/config.php");
$password = getenv("MOODLE_ADMIN_PASSWORD");
if ($password === false || $password === "") {
    fwrite(STDERR, "MOODLE_ADMIN_PASSWORD is not set\n");
    exit(1);
}
$admin = get_admin();
if (!validate_internal_user_password($admin, $password)) {
    update_internal_user_password($admin, $password);
    echo "administrator password set from the environment\n";
}'
as_web php -r "$set_admin_password"
as_web php /opt/dev/seed.php
if [ "${1:-}" = "--no-tests" ]; then
    echo "Skipped the PHPUnit test environment (--no-tests)."
else
    as_web php ${PUB}admin/tool/phpunit/cli/init.php
fi

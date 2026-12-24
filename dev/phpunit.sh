#!/usr/bin/env bash
# Runs the block's PHPUnit tests in the moodle container; arguments pass through to phpunit.
# Initialises (or re-initialises) Moodle's PHPUnit site first when it is missing or stale.
# Works from any directory.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
source dev/env.sh
dc() { docker compose -f dev/compose.yaml "$@"; }
mexec() {
    dc exec -T -u www-data -w /var/www/html -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer moodle "$@"
}
if ! mexec php ${PUB}admin/tool/phpunit/cli/util.php --diag >/dev/null 2>&1; then
    echo "PHPUnit site missing or out of date: initialising (this can take minutes)..." >&2
    mexec php ${PUB}admin/tool/phpunit/cli/init.php >&2
fi
# The list of test directories is generated: rebuild it so a newly added tests/ file is found.
mexec php ${PUB}admin/tool/phpunit/cli/util.php --buildconfig >/dev/null
exec docker compose -f dev/compose.yaml exec -T -u www-data -w /var/www/html moodle \
    vendor/bin/phpunit --testsuite block_assessmentsummary_testsuite "$@"

#!/usr/bin/env bash
# Runs the block's Behat scenarios (tag @block_assessmentsummary) against the Selenium browser;
# arguments pass through to behat. Initialises Moodle's Behat site first when it is missing,
# and rebuilds the Behat configuration each run so new features are found. Works from any directory.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
source dev/env.sh
dc() { docker compose -f dev/compose.yaml "$@"; }
mexec() {
    dc exec -T -u www-data -w /var/www/html -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer moodle "$@"
}
dc up -d selenium moodle >&2
if ! mexec php ${PUB}admin/tool/behat/cli/util.php --diag >/dev/null 2>&1; then
    echo "Behat site missing or out of date: initialising (this can take minutes)..." >&2
    mexec php ${PUB}admin/tool/behat/cli/init.php >&2
else
    mexec php ${PUB}admin/tool/behat/cli/util.php --enable >&2
fi
exec docker compose -f dev/compose.yaml exec -T -u www-data -w /var/www/html moodle \
    vendor/bin/behat --config /var/www/behatdata/behatrun/behat/behat.yml --tags=@block_assessmentsummary "$@"

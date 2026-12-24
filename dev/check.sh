#!/usr/bin/env bash
# Static checks for the block: PHP lint, phpcs (moodle and moodle-extra standards), Grunt amd and stylelint.
# Works from any directory; exits non-zero on the first failing check.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
source dev/env.sh
mexec() {
    docker compose -f dev/compose.yaml exec -T -u www-data -w /var/www/html -e HOME=/tmp moodle "$@"
}
P=${PUB}blocks/assessmentsummary
echo "== phplint"
mexec sh -c "find $P -name '*.php' -not -path '*/node_modules/*' -print0 | xargs -0 -n1 php -l >/dev/null"
echo "== phpcs"
mexec /opt/moodle-cs/vendor/bin/phpcs --standard=moodle,moodle-extra --extensions=php --ignore='*/node_modules/*,*/dev/*' "$P"
echo "== grunt amd"
mexec sh -c "cd $P && if [ -d amd/src ]; then npx --no-install grunt amd; else echo 'no amd/src yet'; fi"
echo "== stylelint"
mexec sh -c "cd $P && npx --no-install grunt stylelint:css"
echo "== amd/build is current"
git diff --exit-code -- amd/build
echo "all checks passed"

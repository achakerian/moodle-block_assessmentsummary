# Sourced by the dev/*.sh scripts. Moodle 5.1 and later serve from public/ (the plugin lives in
# public/blocks/assessmentsummary); earlier versions serve from the Moodle root. This sets
#   MOODLE_PUBLIC  "public" or empty, passed on to compose
#   PUB            "public/" or empty, a prefix for paths inside /var/www/html
branch="${MOODLE_BRANCH:-}"
if [ -z "$branch" ] && [ -f dev/.env ]; then
    branch="$(sed -n 's/^MOODLE_BRANCH=//p' dev/.env | tail -n 1)"
fi
branch="${branch:-MOODLE_405_STABLE}"
MOODLE_PUBLIC=""
if [[ "$branch" =~ ^MOODLE_([0-9])([0-9]{2})_STABLE$ ]]; then
    if [ "${BASH_REMATCH[1]}${BASH_REMATCH[2]}" -ge 501 ]; then
        MOODLE_PUBLIC=public
    fi
elif [ "$branch" = "main" ]; then
    MOODLE_PUBLIC=public
fi
export MOODLE_PUBLIC
PUB="${MOODLE_PUBLIC:+public/}"

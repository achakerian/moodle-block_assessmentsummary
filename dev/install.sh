#!/usr/bin/env bash
# Builds and starts the development Moodle, then installs and seeds it (arguments pass to
# dev/moodle/install.sh, e.g. --no-tests). Works from any directory.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
source dev/env.sh
docker compose -f dev/compose.yaml up -d --build
exec docker compose -f dev/compose.yaml exec -T moodle bash /opt/dev/install.sh "$@"

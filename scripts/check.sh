#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
docker compose config --quiet
docker compose run --rm --no-deps -T cli eval-file /opt/portfolio/assert-site.php
url=$(docker compose run --rm --no-deps -T cli option get home)
for route in / /portfolio/ /portfolio/approach/ /privacy/ /category/projects/ /category/notes/ /wp-login.php; do
  code=$(curl --silent --show-error --output /dev/null --write-out '%{http_code}' --max-time 30 "${url%/}$route")
  [[ "$code" == 200 ]] || { printf 'FAIL HTTP %s: %s\n' "$code" "$route" >&2; exit 1; }
  printf 'PASS HTTP 200: %s\n' "$route"
done

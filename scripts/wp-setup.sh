#!/usr/bin/env bash
#
# Автоматическая установка WordPress и проверка связи с MongoDB.
# Запускать ПОСЛЕ: docker compose up -d --build
#
#   ./scripts/wp-setup.sh
#
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
  cp .env.example .env
  echo "==> Создан .env из .env.example (по умолчанию). При необходимости отредактируйте и перезапустите контейнеры."
fi

set -a
# shellcheck disable=SC1091
source .env
set +a

# Обёртка: wp-cli внутри контейнера wordpress от имени www-data.
wpcmd() {
  docker compose exec -T -u www-data \
    -e WP_MONGO_EXPRESS_URL="${MONGO_EXPRESS_URL:-http://localhost:8081}" \
    wordpress wp --path=/var/www/html "$@"
}

echo "==> Ожидание готовности MariaDB/WordPress..."
ready=""
for i in $(seq 1 30); do
  # core is-installed — если WP уже установлен; db query "SELECT 1" — если БД уже готова
  if wpcmd core is-installed >/dev/null 2>&1 || wpcmd db query "SELECT 1" >/dev/null 2>&1; then
    ready=1
    break
  fi
  sleep 2
done
if [ -z "$ready" ]; then
  echo "ОШИБКА: база данных не отвечает. Смотрите: docker compose logs db wordpress" >&2
  exit 1
fi

if wpcmd core is-installed >/dev/null 2>&1; then
  echo "==> WordPress уже установлен — пропускаю установку."
else
  echo "==> Устанавливаю WordPress (${WP_URL:-http://localhost})..."
  wpcmd core install \
    --url="${WP_URL:-http://localhost}" \
    --title="${WP_TITLE:-WordPress + MongoDB}" \
    --admin_user="${WP_ADMIN_USER:-admin}" \
    --admin_password="${WP_ADMIN_PASSWORD:-change_me_admin}" \
    --admin_email="${WP_ADMIN_EMAIL:-admin@example.com}" \
    --skip-email
  echo "==> Готово. WordPress установлен."
fi

echo
echo "==> Проверка PHP-расширения mongodb:"
docker compose exec -T wordpress php -m | grep -i '^mongodb$' \
  && echo "    расширение mongodb загружено" \
  || echo "    ВНИМАНИЕ: расширение не найдено!"

echo
echo "==> Объектный кэш (wp cache type):"
wpcmd cache type || true

echo
echo "==> Статус MongoDB (wp mongodb status):"
wpcmd mongodb status || true

echo
echo "===================== ВСЁ ГОТОВО ====================="
echo " WordPress (сайт):   ${WP_URL:-http://localhost}"
echo " Админка WordPress:  ${WP_URL:-http://localhost}/wp-admin"
echo "   логин:  ${WP_ADMIN_USER:-admin}   пароль: ${WP_ADMIN_PASSWORD:-change_me_admin}"
echo " MongoDB UI:         http://localhost:8081"
echo "   логин:  ${MONGO_EXPRESS_USER:-admin}   пароль: ${MONGO_EXPRESS_PASSWORD:-mongo_express_pass}"
echo "======================================================"

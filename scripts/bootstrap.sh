#!/usr/bin/env bash
set -Eeuo pipefail
trap 'printf "Инициализация прервана на строке %s; см. docker compose logs init.\n" "$LINENO" >&2' ERR
for key in WP_URL WP_ADMIN_USER WP_ADMIN_PASSWORD WP_ADMIN_EMAIL MONGO_PASSWORD; do
  if [[ -z "${!key:-}" || "${!key}" == CHANGE_ME ]]; then
    printf 'Укажите %s в .env.\n' "$key" >&2
    exit 1
  fi
done
if [[ ! "$WP_URL" =~ ^https?://[^[:space:]]+$ ]] || (( ${#WP_ADMIN_PASSWORD} < 12 )); then
  printf 'Нужен полный WP_URL и пароль администратора длиной от 12 символов.\n' >&2
  exit 1
fi
if ! wp core is-installed >/dev/null 2>&1; then
  wp core install --url="${WP_URL%/}" --title="$WP_SITE_TITLE" \
    --admin_user="$WP_ADMIN_USER" --admin_password="$WP_ADMIN_PASSWORD" \
    --admin_email="$WP_ADMIN_EMAIL" --skip-email
  wp option add portfolio_managed_install 1 --autoload=no
fi
if [[ "$(wp option get portfolio_managed_install 2>/dev/null || true)" != 1 ]]; then
  printf 'Чужая установка WordPress не изменена. Нужны отдельные тома для этого проекта.\n' >&2
  exit 1
fi
wp eval 'Portfolio_Mongo::ping(); WP_CLI::success("Подключение к MongoDB от пользователя приложения работает.");'
if [[ "$(wp option get portfolio_seed_version 2>/dev/null || true)" == 1 ]]; then
  printf 'Сайт уже настроен; контент, настройки и пароли не изменены.\n'
  exit 0
fi
wp language core install ru_RU --activate
for spec in "contact-form-7:${CONTACT_FORM_7_VERSION}" "shortcodes-ultimate:${SHORTCODES_ULTIMATE_VERSION}"; do
  slug=${spec%%:*}
  version=${spec#*:}
  if ! wp plugin is-installed "$slug"; then
    wp plugin install "$slug" --version="$version" --activate
  else
    wp plugin activate "$slug"
  fi
  wp language plugin install "$slug" ru_RU || printf 'Перевод %s недоступен.\n' "$slug"
done
# A background wordpress.org update-check (triggered automatically by WP-CLI's
# admin context right after installing plugins) can occasionally interrupt this
# exact call. Retry a few times before giving up, then verify it really took.
for attempt in 1 2 3; do
  wp theme activate studyfolio || true
  active_theme=$(wp theme list --status=active --field=name)
  [[ "$active_theme" == studyfolio ]] && break
  sleep 2
done
if [[ "$active_theme" != studyfolio ]]; then
  printf 'Активация темы studyfolio не подтвердилась (активна: %s) после %s попыток.\n' "$active_theme" "$attempt" >&2
  exit 1
fi
wp eval-file /opt/portfolio/seed.php
wp rewrite flush --hard
wp option update portfolio_seed_version 1 --autoload=no
printf 'Сайт готов: %s\nКонсоль: %s/wp-admin/\n' "${WP_URL%/}" "${WP_URL%/}"
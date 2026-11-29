#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
if [[ -e .env ]]; then
  printf '.env уже существует: пароли и настройки не изменены.\n'
  exit 0
fi
command -v openssl >/dev/null || { printf 'Установите openssl: sudo apt install openssl\n' >&2; exit 1; }
umask 077
tmp=$(mktemp .env.XXXXXX)
trap 'rm -f "$tmp"' EXIT
while IFS= read -r line || [[ -n "$line" ]]; do
  case "$line" in
    DB_PASSWORD=*|DB_ROOT_PASSWORD=*|MONGO_PASSWORD=*|MONGO_ROOT_PASSWORD=*|WP_ADMIN_PASSWORD=*)
      printf '%s=%s\n' "${line%%=*}" "$(openssl rand -hex 24)" ;;
    *) printf '%s\n' "$line" ;;
  esac
done < .env.example > "$tmp"
if ln "$tmp" .env 2>/dev/null; then
  printf '.env создан с уникальными паролями и правами 600.\n'
  printf 'До запуска откройте nano .env и задайте WP_URL с адресом вашего сервера.\n'
else
  printf '.env появился во время настройки; файл не изменён.\n'
fi

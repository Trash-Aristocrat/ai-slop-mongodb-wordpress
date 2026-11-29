#!/usr/bin/env bash
# Optional host setup. Run explicitly with sudo on Debian 12/13.
set -Eeuo pipefail
if [[ $EUID -ne 0 ]]; then
  printf 'Запустите: sudo bash scripts/install-docker-debian.sh\n' >&2
  exit 1
fi
. /etc/os-release
if [[ "${ID:-}" != debian || ! "${VERSION_ID:-}" =~ ^(12|13)$ ]]; then
  printf 'Этот сценарий рассчитан на Debian 12 или 13. Используйте официальную документацию для другой системы.\n' >&2
  exit 1
fi
if command -v docker >/dev/null && docker compose version >/dev/null 2>&1; then
  printf 'Docker и Compose уже установлены. Существующие настройки не меняются.\n'
  exit 0
fi
for file in /etc/apt/sources.list.d/docker.list /etc/apt/sources.list.d/docker.sources /etc/apt/keyrings/docker.asc; do
  if [[ -e "$file" ]]; then
    printf 'Уже существует %s. Проверьте текущий репозиторий Docker вручную; файл не перезаписан.\n' "$file" >&2
    exit 1
  fi
done
for package in docker.io docker-compose podman-docker containerd runc; do
  if dpkg-query -W -f='${Status}' "$package" 2>/dev/null | grep -q 'install ok installed'; then
    printf 'Найден пакет %s. Сначала изучите раздел конфликтующих пакетов в документации Docker. Автоматическое удаление не выполняется.\n' "$package" >&2
    exit 1
  fi
done

apt-get update
apt-get install -y ca-certificates curl openssl git
install -m 0755 -d /etc/apt/keyrings
curl --fail --silent --show-error --location https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
printf 'Types: deb\nURIs: https://download.docker.com/linux/debian\nSuites: %s\nComponents: stable\nArchitectures: %s\nSigned-By: /etc/apt/keyrings/docker.asc\n' "$VERSION_CODENAME" "$(dpkg --print-architecture)" > /etc/apt/sources.list.d/docker.sources
apt-get update
apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
systemctl enable --now docker
docker version
docker compose version
printf '\nDocker готов. В README команды приведены с sudo; добавление в группу docker не требуется.\n'

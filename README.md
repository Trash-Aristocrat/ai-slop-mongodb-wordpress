# WordPress + MongoDB в Docker

Готовый набор Docker-файлов для **Debian 13 (trixie)**:

- **WordPress** в кастомном образе с PHP-расширением `mongodb` (PECL) и WP-CLI;
- **MongoDB** — WordPress работает с ней через постоянный **объектный кэш** (drop-in `object-cache.php`);
- **mongo-express** — **веб-страница** для MongoDB (`http://localhost:8081`), где видны все данные, которые WordPress кладёт в MongoDB;
- все файлы рассчитаны на хранение в **GitHub**-репозитории (пароли — в `.env`, который исключён из Git).

## Архитектура

```mermaid
flowchart LR
    B[Браузер] -->|:80| WP[Контейнер WordPress<br/>PHP 8.3 + PECL mongodb]
    B -->|:8081| ME[mongo-express<br/>веб-интерфейс MongoDB]
    WP -->|SQL| DB[(MariaDB<br/>контент WordPress)]
    WP -->|MongoDB-протокол| MO[(MongoDB<br/>объектный кэш)]
    ME --> MO
```

| Сервис | Образ | Порт | Назначение |
|---|---|---|---|
| `wordpress` | собирается из `Dockerfile` (`wordpress:php8.3-apache` + `mongodb`) | 80 | сам сайт WordPress |
| `db` | `mariadb:11.4` | — | основная БД WordPress (обязательна) |
| `mongodb` | `mongo:4.4` (работает на любом CPU; при наличии AVX можно `mongo:8.0`) | 27017 (внутри сети) | объектный кэш WordPress |
| `mongo-express` | `mongo-express:1.0.2-20-alpine3.19` | 8081 | веб-страница для MongoDB |

## Почему MariaDB тоже нужна?

Ядро WordPress и практически все плагины/темы исторически работают только с
MySQL-совместимой базой (`wpdb`, SQL-запросы). Полностью заменить её на MongoDB
нельзя. Поэтому используется штатная, поддерживаемая схема интеграции
WordPress с NoSQL — **постоянный объектный кэш**:

- WordPress при каждом запросе активно читает/пишет данные в MongoDB
  (опции, запросы, метаданные, транзиенты);
- это заметно ускоряет сайт и снижает нагрузку на MariaDB;
- все записи видны в mongo-express в коллекции `object_cache` базы `wordpress`.

Drop-in `wp/object-cache.php` реализует полный API объектного кэша
(`wp_cache_get/set/add/delete/incr/decr/flush`, группы, мультисайт, TTL через
Native TTL-индекс MongoDB) и при недоступности MongoDB не «роняет» сайт, а
временно переключается на кэш в памяти.

## Требования

- Debian 13 (trixie), пользователь с правами `sudo` и `git`;
- Docker Engine + плагин compose (установка ниже);
- ~2 ГБ свободной ОЗУ;
- **про CPU:** MongoDB 5.0+ требует инструкций **AVX**. На серверах без AVX
  образы `mongo:5.0+`/`8.0` падают с `Illegal instruction (exit 132)`, поэтому
  по умолчанию используется `mongo:4.4`, который работает на любом CPU.
  Проверить CPU: `grep -o avx /proc/cpuinfo | sort -u` — если вывод пустой,
  оставляйте `MONGO_IMAGE=mongo:4.4`.

## 1. Установка Docker на Debian 13

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl gnupg git

sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc

echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] \
  https://download.docker.com/linux/debian $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | \
  sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

# чтобы работать без sudo:
sudo usermod -aG docker "$USER"
newgrp docker
```

Проверка: `docker --version` и `docker compose version`.

## 2. Быстрый старт

```bash
git clone https://github.com/<ВАШ_ЛОГИН>/wordpress-mongodb-docker.git
cd wordpress-mongodb-docker

cp .env.example .env          # поменяйте пароли!
docker compose up -d --build  # сборка + запуск всех контейнеров
./scripts/wp-setup.sh         # установка WordPress и проверка MongoDB
```

Скрипт `wp-setup.sh` сам дождётся готовности баз, установит WordPress,
проверит расширение `mongodb` и выведет статус связи с MongoDB.

## 3. Что и где открывается

| Что | Адрес | Логин/пароль |
|---|---|---|
| Сайт WordPress | `http://localhost` | — |
| Админка | `http://localhost/wp-admin` | из `.env` (`WP_ADMIN_USER` / `WP_ADMIN_PASSWORD`) |
| **Веб-страница MongoDB** (mongo-express) | `http://localhost:8081` | `MONGO_EXPRESS_USER` / `MONGO_EXPRESS_PASSWORD` |

Если порт 80 занят — задайте в `.env` `WORDPRESS_PORT=8080`, обновите
`WP_URL=http://localhost:8080` и перезапустите: `docker compose up -d`.

## 4. Как проверить, что WordPress работает с MongoDB

1. **WP-CLI:**
   ```bash
   docker compose exec -u www-data wordpress wp mongodb status
   docker compose exec -u www-data wordpress wp cache type
   ```
2. **Веб-страница MongoDB:** откройте `http://localhost:8081` → база
   `wordpress` → коллекция `object_cache` — там уже будут документы кэша,
   которые WordPress записал при первом же запросе. Счётчик документов растёт
   при каждом открытии сайта.
3. **Расширение PHP:**
   ```bash
   docker compose exec wordpress php -m | grep mongodb
   ```
4. **Виджет в админке:** консоль WordPress → блок «MongoDB Object Cache».

## Структура репозитория

```text
wordpress-mongodb-docker/
├── docker-compose.yml          # 4 сервиса: wordpress, db, mongodb, mongo-express
├── Dockerfile                  # образ WP + PECL mongodb + WP-CLI
├── .env.example                # шаблон переменных (реальный .env не хранится в Git)
├── mongo/
│   └── init-mongo.js           # создание пользователя WP и TTL-индекса кэша
├── php/
│   └── uploads.ini             # лимиты загрузки файлов
├── wp/
│   ├── object-cache.php        # ДРОП-ИН: объектный кэш WordPress на MongoDB
│   └── mu-plugins/
│       └── mongodb-status.php  # виджет в админке + команда `wp mongodb status`
├── scripts/
│   └── wp-setup.sh             # автоустановка WordPress и проверки
├── .dockerignore
├── .gitignore
├── LICENSE
└── README.md
```

## Переменные окружения (`.env`)

| Переменная | По умолчанию | Описание |
|---|---|---|
| `WORDPRESS_PORT` | `80` | порт сайта на хосте |
| `WORDPRESS_DB_NAME` / `WORDPRESS_DB_USER` / `WORDPRESS_DB_PASSWORD` | `wordpress` / `wordpress` / `wp_db_pass` | БД MariaDB для WordPress |
| `MARIADB_ROOT_PASSWORD` | `mariadb_root_pass` | root MariaDB |
| `MONGO_ROOT_USER` / `MONGO_ROOT_PASSWORD` | `root` / `mongo_root_pass` | root MongoDB (использует mongo-express) |
| `MONGO_IMAGE` | `mongo:4.4` | образ MongoDB; `mongo:8.0` — только если CPU поддерживает AVX |
| `MONGO_WT_CACHE_GB` | `0.25` | кэш WiredTiger в ГБ (важно на VPS с малой RAM) |
| `MONGO_WP_DB` / `MONGO_WP_USER` / `MONGO_WP_PASSWORD` | `wordpress` / `wordpress` / `wp_mongo_pass` | пользователь MongoDB для WordPress (создаётся `init-mongo.js`) |
| `MONGO_EXPRESS_USER` / `MONGO_EXPRESS_PASSWORD` | `admin` / `mongo_express_pass` | вход на веб-страницу MongoDB |
| `WP_URL`, `WP_TITLE`, `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD`, `WP_ADMIN_EMAIL` | см. `.env.example` | установка WordPress |

## Публикация на GitHub

```bash
cd wordpress-mongodb-docker
git init
git add .
git commit -m "WordPress + MongoDB + mongo-express в Docker (Debian 13)"
git branch -M main
git remote add origin git@github.com/<ВАШ_ЛОГИН>/wordpress-mongodb-docker.git
git push -u origin main
```

Создайте пустой репозиторий на github.com заранее (без README, чтобы не было
конфликта). Файл `.env` в Git не попадёт — он в `.gitignore`.

## Безопасность

- смените **все** пароли в `.env` перед запуском;
- MongoDB не опубликована наружу (порт 27017 закрыт — доступ только внутри
  docker-сети; раскомментируйте `ports` в `docker-compose.yml`, если нужен
  доступ с хоста, но не делайте это на сервере с белым IP);
- mongo-express защищён basic-auth и предназначен только для разработки/обучения;
- пароль root MongoDB хранится в переменных контейнера — не коммитьте `.env`.

## Частые проблемы

| Симптом | Решение |
|---|---|
| `bind() to 0.0.0.0:80 failed` / порт занят | `WORDPRESS_PORT=8080` в `.env`, обновите `WP_URL`, `docker compose up -d` |
| MongoDB «Authentication failed» | пароли в `.env` изменились после первой инициализации: `docker compose down -v` (удалит данные) и запуск заново |
| `WARNING: MongoDB 5.0+ requires a CPU with AVX support` + `Illegal instruction (core dumped)`, exit 132 | CPU без AVX: в `.env` должно быть `MONGO_IMAGE=mongo:4.4` (по умолчанию); `docker compose up -d` |
| Ошибка сборки на шаге composer: `ext-mongodb has the wrong version (...)` | расширение и библиотека разъехались по мажорным линиям: пара должна быть одной линии (2.x ↔ `^2.5` или 1.21.x ↔ `^1.21`). Связь задаётся `MONGODB_PHPLIB_VERSION` в Dockerfile; при необходимости зафиксируйте и расширение: `pecl install mongodb-<версия нужной линии>` |
| mongo-express отдаёт 401 | это basic-auth: логин/пароль из `.env` (`MONGO_EXPRESS_USER` / `MONGO_EXPRESS_PASSWORD`) |
| В `wp mongodb status` — «fallback: память» | MongoDB недоступна: `docker compose logs mongodb`, проверьте `WP_MONGO_URI` |
| «Error establishing a database connection» | MariaDB ещё стартует — подождите 20–30 сек, `docker compose logs db` |

## Полезные команды

```bash
docker compose ps                    # статус контейнеров
docker compose logs -f wordpress     # логи WordPress
docker compose exec wordpress php -m | grep mongodb
docker compose exec -u www-data wordpress wp mongodb status
docker compose exec -u www-data wordpress wp cache flush
docker compose down                  # остановить (данные останутся в томах)
docker compose down -v               # остановить и удалить ВСЕ данные
```

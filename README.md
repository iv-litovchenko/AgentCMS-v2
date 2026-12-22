# Agent CMS v2 (context management system)

![Agent CMS v2](docs/images/agent-cms-v2.jpg)

Контейнер **внешней цифровой памяти** пользователя и агентов: хранилища на диске (YAML), веб-админка, API и MCP.

- **Источник правды** — файлы vault (хранилища), БД для метаданных и ускорения.
- **Модульность** — расширения (Composer-пакеты), сервисы в Docker, настройки без правок ядра.

Репозиторий: полный rewrite преемника Agent CMS; разработка и документация — в приложении «Документация» в CMS.

## Рекомендуемые требования

| | Dev (Mac / desktop Linux) | Prod (VPS) |
|---|---------------------------|------------|
| **ОС** | macOS 12+ или любой Linux с Docker | Ubuntu 22.04+ / Debian 12+ |
| **Docker** | Desktop (Mac/Win) или Engine + Compose v2 | Engine + Compose v2 |
| **RAM** | 8 GB | 4 GB |
| **Диск** | 20 GB | 30 GB |
| **Сеть** | localhost | IPv4, порты 22, 80, 443 |

## Стек

| Слой | Технологии |
|------|------------|
| **Приложение** | PHP 8.2+, Symfony 7, Twig |
| **UI** | Tailwind CSS 3, Twig |
| **Хранение** | Vault на диске (YAML, Markdown); PostgreSQL 16 — метаданные; Redis 7 — кеш |
| **Интеграции** | HTTP API, MCP для агентов; модульные Composer-пакеты |
| **Инфраструктура** | Docker Compose: Nginx (proxy), `cms`, `mcp`, `api`, `db`, `redis` |

## Установка

```bash
# macOS / Linux — по шагам

# шаг 1) установка Docker + Compose v2 (отдельно «docker-compose» не ставим)

# для macOS
# 1. Установите Docker Desktop: https://docs.docker.com/desktop/setup/install/mac-install/
# 2. Запустите Docker Desktop (иконка в menubar, Engine должен быть Running)
# 3. Compose уже внутри Desktop (отдельно не ставить)
# 4. Доверенный HTTPS localhost (один раз на машине; дальше start сам выпустит сертификаты):
brew install mkcert && mkcert -install

# для Linux (Docker Engine + плагин compose)
# 1. curl -fsSL https://get.docker.com | sh
# 2. sudo usermod -aG docker "$USER"   # затем выйти из сессии и перезайти (или: newgrp docker)
# 3. Если «unknown command» на docker compose:
# sudo apt install docker-compose-plugin    # Debian / Ubuntu
# 4. HTTPS: mkcert — https://github.com/FiloSottile/mkcert#installation , затем mkcert -install

# Проверка (Mac и Linux — обе строки должны отработать):
docker --version
docker compose version

# шаг 2) установка Agent CMS

curl -fsSL https://raw.githubusercontent.com/iv-litovchenko/AgentCMS-v2/main/scripts/install.sh | bash
# | bash -s -- --dir ~/Projects/agent-cms-v2
# | bash -s -- --start
# из клона: bash scripts/install.sh
# Windows (PowerShell): irm …/scripts/install.ps1 | iex
# Linux VPS: curl … | sudo bash -s -- --vps

# шаг 3) определение основных настроек
agent-cms-v2-cli env set PUBLIC_HTTP_PORT=8080    # HTTP proxy на хосте (docker-compose → proxy ports)
agent-cms-v2-cli env set PUBLIC_HTTPS_PORT=8443    # HTTPS proxy на хосте
agent-cms-v2-cli vaults path set /Users/<you>/Desktop/0--atlas    # каталог vaults на хосте
agent-cms-v2-cli env set CMS_SITE_TITLE="Agent CMS"    # название сайта (проекта)

# шаг 4) запуск
agent-cms-v2-cli start    # Docker up, затем npm run build (в start/restart — не вручную)
# если шаг 3 делаете после уже запущенного стека: agent-cms-v2-cli restart

# шаг 5) мастер-пароль шифрования (файл в корне каталога vaults, см. ниже)
agent-cms-v2-cli vaults master-password init       # создать случайный
agent-cms-v2-cli vaults master-password status     # configured | missing
agent-cms-v2-cli vaults master-password show       # показать (храните отдельно от git)
# agent-cms-v2-cli vaults master-password set 'ваш-секрет'
```

| ОС                 | Пути                                                                                                                                                         |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **macOS**          | Репозиторий — `/Users/<you>/agent-cms-v2` CLI — `/Users/<you>/.local/bin/agent-cms-v2-cli` Конфиг CLI — `/Users/<you>/.config/agent-cms-v2/env`              |
| **Linux**          | Репозиторий — `/home/<you>/agent-cms-v2` CLI — `/home/<you>/.local/bin/agent-cms-v2-cli` Конфиг CLI — `/home/<you>/.config/agent-cms-v2/env`                 |
| **Linux VPS**      | Репозиторий — `/var/www/agent-cms-v2` CLI и конфиг CLI — у пользователя, под которым запускали `install.sh` (`~/.local/bin/…`, `~/.config/agent-cms-v2/env`) |
| **Windows (WSL2)** | Репозиторий — `/home/<you>/agent-cms-v2` CLI — `/home/<you>/.local/bin/agent-cms-v2-cli` Конфиг CLI — `/home/<you>/.config/agent-cms-v2/env`                 |

**Адреса по умолчанию:** http://localhost:8080/ · https://localhost:8443/  
Доверенный HTTPS: при `start` / `restart`, если установлен **mkcert**, CLI сам вызывает `scripts/tls-dev-setup.sh` (иначе — self-signed). Один раз на машине: `brew install mkcert && mkcert -install`. Вручную: `agent-cms-v2-cli https setup`. В `docker-compose.override.yml` proxy монтирует `.dev-certs/`.

## CLI `agent-cms-v2-cli`

```bash
agent-cms-v2-cli version                          # версия CLI
agent-cms-v2-cli doctor                           # Docker, compose, каталог, HTTP-порт
agent-cms-v2-cli paths                            # пути: HOME, CLI, URL, vaults mount
agent-cms-v2-cli vaults path                                    # VAULTS_HOST_PATH (показать)
agent-cms-v2-cli vaults path set /Users/macbook/Desktop/0--atlas         # каталог vaults на хосте (пример)
agent-cms-v2-cli vaults id                                      # счётчик acms-id (файл в корне vaults)
agent-cms-v2-cli vaults id --next                               # выдать следующий id
agent-cms-v2-cli vaults master-password status                  # мастер-пароль vaults
agent-cms-v2-cli vaults master-password show                    # показать
agent-cms-v2-cli vaults master-password init                    # сгенерировать
agent-cms-v2-cli vaults master-password set 'секрет'            # задать вручную
agent-cms-v2-cli urls                             # HTTP и HTTPS ссылки из .env
agent-cms-v2-cli status                           # HTTP ping + docker compose ps

agent-cms-v2-cli maintenance status               # on | off
agent-cms-v2-cli maintenance on                   # 503, заглушка maintenance
agent-cms-v2-cli maintenance off                  # обычная работа

agent-cms-v2-cli https status                     # mkcert, .dev-certs, ответ :8443
agent-cms-v2-cli https setup                      # сертификаты localhost (scripts/tls-dev-setup.sh)
agent-cms-v2-cli https setup --restart            # setup + proxy up
agent-cms-v2-cli https reload                     # proxy перечитает .dev-certs

agent-cms-v2-cli start                            # up -d --build, затем npm run build
agent-cms-v2-cli assets build                     # только фронт (без compose)
agent-cms-v2-cli stop                             # compose stop
agent-cms-v2-cli restart                          # compose restart, затем npm run build
agent-cms-v2-cli down                             # compose down
agent-cms-v2-cli ps                               # compose ps
agent-cms-v2-cli rebuild                          # up -d --build (образы)

agent-cms-v2-cli logs                             # логи потоком (-f)
agent-cms-v2-cli logs snap                        # снимок ~200 строк (proxy, cms, mcp, api)
agent-cms-v2-cli logs snap --tail 400             # снимок, другой хвост

agent-cms-v2-cli backup_zzz                       # WIP: архив vaults
agent-cms-v2-cli restore_zzz                      # WIP: восстановление из архива

agent-cms-v2-cli uninstall --keep-vaults          # TODO
agent-cms-v2-cli update                           # git pull + symlink CLI в ~/.local/bin
agent-cms-v2-cli env show                         # ключи .env (секреты ***)
agent-cms-v2-cli env show --reveal KEY            # один ключ без маски
agent-cms-v2-cli env set KEY=VALUE                # запись в .env (whitelist .env.example)
```

**Фронт:** после поднятия стека (`start` / `restart`) CLI сам вызывает `scripts/npm-build.sh` → `apps/cms/public/build` (npm на хосте или Docker `node:22`). Без сборки: `AGENT_CMS_SKIP_FRONTEND_BUILD=1`. Только фронт: `agent-cms-v2-cli assets build`.

## Переменные окружения

Корневой `.env` (из `.env.example`), в контейнер — через compose. Подробнее: `resources/cms/starter/env.registry.yaml`, правка — `agent-cms-v2-cli env set`.

| Группа | Переменная | По умолчанию | Назначение |
|--------|------------|--------------|------------|
| UI / URL | `CMS_SITE_TITLE` | `Agent CMS` | Заголовок сайта |
| UI / URL | `PUBLIC_BASE_DOMAIN` | `localhost` | Домен ссылок |
| UI / URL | `PUBLIC_HTTP_PORT` | `8080` (`80` prod) | HTTP proxy |
| UI / URL | `PUBLIC_HTTPS_PORT` | `8443` (`443` prod) | HTTPS proxy |
| UI / URL | `PUBLIC_PREFERRED_SCHEME` | `https` | Протокол в UI |
| UI / URL | `REDIRECT_HTTP_TO_HTTPS` | `1` | Редирект на HTTPS |
| Symfony | `APP_ENV` | `dev` / `prod` | Режим (dev-профиль compose) |
| Symfony | `APP_DEBUG` | `1` / `0` | Отладка |
| Symfony | `APP_SECRET` | — | Сессии, CSRF |
| Symfony | `DEFAULT_URI` | `https://localhost:8443` | Базовый URL |
| Symfony | `APP_HOST_PLATFORM` | `mac`/`linux`/`windows` | Стартер |
| Symfony | `PROJECT_README_PATH` | корневой README | Документация в CMS |
| Данные | `DATABASE_URL` | `postgresql://…@db:5432/agentcms` | PostgreSQL |
| Данные | `REDIS_URL` | `redis://redis:6379` | Кеш |
| Данные | `VAULTS_HOST_PATH` | `./vaults` | Путь на **хосте** к каталогу хранилищ (bind mount в compose) |
| Данные | `VAULTS_DIR` | `/var/www/vaults` | Путь **в контейнере** cms (куда смотрит Symfony) |
| Prod | `TLS_CERTS_DIR` | `./deploy/certs` | TLS prod-compose |
| Служебная | `MAINTENANCE_MODE_FILE` | `var/cli/maintenance-mode` | Режим 503 |

## Шифрование чувствительных данных (мастер-пароль)

Чувствительные фрагменты в Markdown и YAML vault шифруются при записи на диск. Ключ — **мастер-пароль** (один на все хранилища, каталог `VAULTS_HOST_PATH`, по умолчанию `./vaults/`). Без файла мастер-пароля расшифровка уже записанных фрагментов недоступна; при отсутствии маркеров файл не требуется. На prod — тот же файл и то же значение, что в dev.

Файл на хосте: `{VAULTS_HOST_PATH}/acms-master-password.txt` — `agent-cms-v2-cli vaults master-password init | status | show | set`.

```text
# пример acms-master-password.txt (не коммитить)
xK9mP2-secret-master-password

# фрагмент .md-заметки (в редакторе; маркеры 🛡️ / 🎭 / 👤)
Сервис: example.com
Логин: 👤(admin)
Пароль: 🛡️(s3cr3t-pass)
Контакт: 🎭(Иванов Иван Иванович|брат)

# тот же фрагмент на диске после сохранения (значения в 🛡️ и 🎭)
Пароль: 🛡️(acms-encrypt-v1:…)
Контакт: 🎭(acms-encrypt-v1:…|брат)
```

## Структура цифровых данных

Краткая модель уровней vault (от мозга-инстанса до файлов на диске).

```text
СТРУКТУРА ЦИФРОВЫХ ДАННЫХ
═════════════════════════

1 уровень это мозг (библиотека, атлас, инстанс)

2 уровень хранилище — префикс ws-* (их два вида хранилище папка — хранилище папка со ссылкой)

3 уровень это секции (направления — по сути это как коробочки ячейки для памяти
в которых размещается контент) — их может быть много

они имеют категорию (в виде эмодзи например финансы спорт путешествия знания)

основные типы секций — это

  область — 0-area-* (желтая папка для группировки не обязательно)
  группа — 0-group-* (синяя папка для группировки не обязательно)
  канал — префикс ch-*
  топик — t-*
  коллекция (накопители — аналог БД) — db-* (ib-*)
  репозиторий — repo-*
  медиатека — media-*
  скрипты — sr-*
  команды — cmd-*

4 уровень это слот (входящие источники состояние сессии исходящие
обработанные данные todo и другие)

5 уровень это уже контент

  - запись md
  - запись csv
  - запись по mime-типу (видео картина аудио документ и другие)
  - запись-категория
  - запись-материалы
  - sidecar

  у любой записи (не обязательно только 5 уровень) могут быть **ресурсы** (resources):
  - превью
  - вложения
  - материалы
  - история
  - комментарии

И все имеет ID.


         ┌───────────────────────────────────────────┐
         │  Умная записная книжка для человека       │
         │  и ИИ-агента                              │
         └────────────────────┬──────────────────────┘
                              │
         ┌──────────────── 1 уровень ────────────────┐
         │  🧠  Мозг                                 │
         │      библиотека · атлас · инстанс         │
         └────────────────────┬──────────────────────┘
                              │
         ┌────────────────────▼──────────────────────┐
         │  2 уровень · Хранилище                    │
         │      ▪ хранилище папка                    │
         │      ▪ хранилище папка со ссылкой         │
         └────────────────────┬──────────────────────┘
                              │
         ┌────────────────────▼──────────────────────┐
         │  3 уровень · Секции (направления)         │
         │      ячейки для памяти · много штук       │
         │      категория: 💰 финансы 🏃 спорт        │
         │                 ✈️ путешествия 📚 знания   │
         │      area-*  ch-*  t-*  db-*  repo-*      │
         │      media-*  sr-*  cmd-*                 │
         └────────────────────┬──────────────────────┘
                              │
         ┌────────────────────▼──────────────────────┐
         │  4 уровень · Слот                         │
         │      входящие · источники · todo          │
         │      состояние сессии · исходящие         │
         │      обработанные данные · todo · другие  │
         └────────────────────┬──────────────────────┘
                              │
         ┌────────────────────▼──────────────────────┐
         │  5 уровень · Контент                      │
         │      md · csv · mime · категория          │
         │      материалы · sidecar                  │
         └────────────────────┬──────────────────────┘
                              │
         ┌────────────────────▼──────────────────────┐
         │  любая запись · ID (уровень не фиксирован)  │
         │      состоит из:                            │
         │      1.1) базовые свойства типа             │
         │      1.2) дополнительные свойства для типа  │
         │      2) теги-классификаторы (обычные и      │
         │         со свойствами-полями)               │
         │      3) связи                               │
         │      4) ресурсы                             │
         │  ┌──── Ресурсы (resources) ────────────┐  │
         │  │ 🖼 превью  📎 вложения  📦 материалы │  │
         │  │ 🕐 история  💬 комментарии          │  │
         │  │ 📌 состояние                        │  │
         │  └────────────────────────────────────┘  │
         │      5) sidecar                             │
         │      6) интеграции                          │
         │      7) представления                       │
         └───────────────────────────────────────────┘


  Ячейки памяти (каждая секция — кубик; секций сколько угодно; у всего ID)

  ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐
  │ 💰   │ │ 🏃   │ │ ✈️   │ │ 📚   │ │ 🟡   │ │ 💬   │ │ 🗄️   │ │ 📦   │
  │ ID 1 │ │ ID 2 │ │ ID 3 │ │ ID 4 │ │ ID 5 │ │ ID 6 │ │ ID 7 │ │ ID 8 │
  │area-*│ │ ch-* │ │ t-*  │ │ db-* │ │area-*│ │ ch-* │ │repo-*│ │media*│
  └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘
  ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐
  │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │
  │ ID 9 │ │ID 10 │ │ID 11 │ │ID 12 │ │ID 13 │ │ID 14 │ │ID 15 │ │ID 16 │
  └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘
  ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐
  │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │
  │ID 17 │ │ID 18 │ │ID 19 │ │ID 20 │ │ID 21 │ │ID 22 │ │ID 23 │ │ID 24 │
  └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘
  ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐
  │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │ │ …    │
  │ID 25 │ │ID 26 │ │ID 27 │ │ID 28 │ │ID 29 │ │ID 30 │ │ID 31 │ │ID 32 │
  └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘ └──────┘
                    ···  ячеек может быть больше  ···


         ┌────────────────────▼──────────────────────┐
         │  Дополнительный слой структуры            │
         │  сквозной · поверх уровней vault          │
         └────────────────────┬──────────────────────┘
                              │
         ┌────────────────────▼──────────────────────┐
         │  Ветки знаний (банк фактов)                 │
         │  временный поток информации · Explore ·     │
         │  Stream · Discovery — без преобразования    │
         │  в структуру на данный момент               │
         └────────────────────┬──────────────────────┘
                              │
         ┌────────────────────▼──────────────────────┐
         │  Слой тегов (таксономии и классификатор)    │
         │  обычные теги · теги с полями               │
         └────────────────────┬──────────────────────┘
                              │
         ┌────────────────────▼──────────────────────┐
         │  Линия жизни (timeline)                     │
         │  прошлое · настоящее · будущее              │
         └───────────────────────────────────────────┘
```

## Лицензия

Copyright © 2026 Agent CMS

Исходный код распространяется под [GNU Affero General Public License v3.0](LICENSE) (AGPL-3.0-or-later).

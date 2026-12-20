# Linux smoke (Docker)

Имитация **чистого Ubuntu** для проверки шагов из корневого `README.md`. Контейнеры CMS поднимаются **на хосте** через смонтированный `docker.sock` (как обычный `docker compose` с машины).

## Запуск

Из корня репозитория:

```bash
chmod +x _linux-smoke-test/run.sh
./_linux-smoke-test/run.sh
```

Локальный код без push в GitHub:

```bash
./_linux-smoke-test/run.sh --mount-src
# внутри: bash /mnt/agent-cms-src/scripts/install.sh --dir ~/agent-cms-v2
```

## Внутри контейнера — как README

```bash
docker --version
docker compose version

# шаг 2) установка (с GitHub)
curl -fsSL https://raw.githubusercontent.com/iv-litovchenko/AgentCMS-v2/main/scripts/install.sh | bash

# шаг 3)
agent-cms-v2-cli env set PUBLIC_HTTP_PORT=8080
agent-cms-v2-cli env set PUBLIC_HTTPS_PORT=8443
agent-cms-v2-cli vaults path set /root/agent-cms-v2/vaults

# шаг 4)
agent-cms-v2-cli start
```

Проверка с хоста: http://localhost:8080/ (если порт не занят другим стеком).

## Замечания

- На хосте должен быть свободен **8080/8443** или задайте другие порты в шаге 3.
- `mkcert` в контейнере обычно не нужен — HTTPS будет self-signed (как в CLI без mkcert).
- Имя проекта compose на хосте такое же, как при запуске с Mac — не поднимайте два стека на одни порты.
# Linux smoke (Docker)

Имитация **Ubuntu** + проверка `install.sh` / CLI. `docker compose` ходит в **Docker хоста** через `docker.sock`.

## Важно (Mac + Docker Desktop)

Bind-mount в `docker-compose.override.yml` (`apps/cms`, `packages`, …) — это **пути на машине, где крутится Docker**, не внутри smoke-контейнера.

По умолчанию `run.sh` монтирует **ваш клон с Mac** в `/root/agent-cms-v2`.  
**Не делайте** `curl | bash` с клоном в `/root/...` без этого mount — получите `mounts denied: /root/agent-cms-v2/packages`.

Проверка «как с GitHub на чистом Linux» — на **реальном VPS/VM**, не через smoke на Mac (`--no-mount` там для отладки install, compose на Mac всё равно сломается).

## Запуск

```bash
chmod +x _linux-smoke-test/run.sh
./_linux-smoke-test/run.sh
```

## Внутри контейнера

**Не нужно:** `brew` / `mkcert` — HTTPS будет self-signed.

```bash
docker --version
docker compose version

# шаг 2) установка из смонтированного репо (локальные правки install.sh/cli)
bash /root/agent-cms-v2/scripts/install.sh --dir /root/agent-cms-v2

# шаг 3)
agent-cms-v2-cli env set PUBLIC_HTTP_PORT=8080
agent-cms-v2-cli env set PUBLIC_HTTPS_PORT=8443
agent-cms-v2-cli vaults path set /root/agent-cms-v2/vaults

# шаг 4)
agent-cms-v2-cli start
```

С хоста: http://localhost:8080/ (освободите порты или смените в шаге 3).

## Замечания

- Не два стека Agent CMS на одни порты (Mac + smoke делят один Docker).
- `--no-mount` — без bind репо (только эксперимент; compose с override на Mac не поднимется).
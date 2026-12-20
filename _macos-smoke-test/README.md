# macOS smoke

Проверка сценария **README** на **реальном Mac**. Отдельный Docker-образ с macOS невозможен (в отличие от `_linux-smoke-test/` с Ubuntu).

## Что делает `run.sh`

1. Клонирует **текущий** репозиторий в `/tmp/agent-cms-macos-smoke` (или `AGENT_CMS_MAC_SMOKE_DIR`).
2. Запускает `scripts/install.sh` как пользователь.
3. Открывает shell — дальше шаги 3–4 из README.

Docker Desktop должен быть **запущен**.

## Запуск

```bash
chmod +x _macos-smoke-test/run.sh
./_macos-smoke-test/run.sh
```

Сразу install + start (порты 8080/8443):

```bash
./_macos-smoke-test/run.sh --start
```

Удалить тестовый клон:

```bash
./_macos-smoke-test/run.sh --clean
```

## В shell после install

```bash
export PATH="${HOME}/.local/bin:${PATH}"
agent-cms-v2-cli env set PUBLIC_HTTP_PORT=8080
agent-cms-v2-cli env set PUBLIC_HTTPS_PORT=8443
agent-cms-v2-cli vaults path set /tmp/agent-cms-macos-smoke/vaults
agent-cms-v2-cli start
```

## Отличие от `_linux-smoke-test`

| | Linux smoke | macOS smoke |
|---|-------------|-------------|
| Среда | Ubuntu в Docker | хост macOS |
| Compose paths | mount репо в контейнер | клон в `/tmp/...` на Mac |
| `AGENT_CMS_PLATFORM` | linux | mac (через install.sh) |

Не поднимайте **два** полных стека на одни порты (основной `~/agent-cms-v2` и smoke).
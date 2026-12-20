#!/usr/bin/env bash
# Smoke-тест установки на реальном macOS (изолированный клон + install.sh).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
INSTALL_DIR="${AGENT_CMS_MAC_SMOKE_DIR:-${TMPDIR:-/tmp}/agent-cms-macos-smoke}"
DO_INSTALL=1
DO_SHELL=1
DO_START=0
DO_CLEAN=0

usage() {
    cat <<EOF
_macos-smoke-test/run.sh — проверка README на macOS (без Docker-контейнера с macOS)

  ./_macos-smoke-test/run.sh              install + интерактивный shell
  ./_macos-smoke-test/run.sh --start      install + agent-cms-v2-cli start
  ./_macos-smoke-test/run.sh --clean      удалить ${INSTALL_DIR}
  ./_macos-smoke-test/run.sh --install-only

Переменные: AGENT_CMS_MAC_SMOKE_DIR
EOF
}

while [ $# -gt 0 ]; do
    case "$1" in
        --start)
            DO_START=1
            shift
            ;;
        --install-only)
            DO_SHELL=0
            shift
            ;;
        --clean)
            DO_CLEAN=1
            DO_INSTALL=0
            DO_SHELL=0
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            echo "Неизвестный аргумент: $1" >&2
            usage >&2
            exit 1
            ;;
    esac
done

if [ "$(uname -s)" != "Darwin" ]; then
    echo "Этот тестер только для macOS (на Linux используйте _linux-smoke-test/)." >&2
    exit 1
fi

if [ ! -S "${DOCKER_SOCKET:-/var/run/docker.sock}" ]; then
    echo "Нужен Docker Desktop (сокет /var/run/docker.sock)." >&2
    exit 1
fi

if [ "${DO_CLEAN}" = "1" ]; then
    rm -rf "${INSTALL_DIR}"
    echo "Удалено: ${INSTALL_DIR}"
    exit 0
fi

need_cmd() {
    if ! command -v "$1" >/dev/null 2>&1; then
        echo "Нужна команда: $1" >&2
        exit 1
    fi
}

need_cmd git
need_cmd docker

if [ "${DO_INSTALL}" = "1" ]; then
  if [ -d "${INSTALL_DIR}/.git" ] && [ -f "${INSTALL_DIR}/docker-compose.yml" ]; then
        echo "Уже есть клон: ${INSTALL_DIR} (удалите: $0 --clean)"
    else
        rm -rf "${INSTALL_DIR}"
        echo "Клон репозитория → ${INSTALL_DIR}"
        git clone --depth 1 --local "${ROOT}" "${INSTALL_DIR}"
    fi
    echo "install.sh…"
    bash "${INSTALL_DIR}/scripts/install.sh" --dir "${INSTALL_DIR}"
fi

export PATH="${HOME}/.local/bin:${PATH}"

if [ "${DO_START}" = "1" ]; then
    agent-cms-v2-cli env set PUBLIC_HTTP_PORT=8080
    agent-cms-v2-cli env set PUBLIC_HTTPS_PORT=8443
    agent-cms-v2-cli vaults path set "${INSTALL_DIR}/vaults"
    agent-cms-v2-cli start
    exit 0
fi

if [ "${DO_SHELL}" = "0" ]; then
    echo "Готово. Каталог: ${INSTALL_DIR}"
    exit 0
fi

cat <<EOF

=== macOS smoke: шаги как у пользователя ===
  export PATH="\${HOME}/.local/bin:\${PATH}"
  agent-cms-v2-cli env set PUBLIC_HTTP_PORT=8080
  agent-cms-v2-cli env set PUBLIC_HTTPS_PORT=8443
  agent-cms-v2-cli vaults path set ${INSTALL_DIR}/vaults
  agent-cms-v2-cli start

Каталог установки: ${INSTALL_DIR}
Удалить после теста: $0 --clean

EOF

cd "${INSTALL_DIR}"
export AGENT_CMS_MAC_SMOKE=1
exec bash -l
#!/usr/bin/env bash
# Запуск smoke-Linux (нужен Docker на хосте: Mac Desktop / Linux).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
IMAGE="${AGENT_CMS_LINUX_SMOKE_IMAGE:-agent-cms-linux-smoke}"
SOCKET="${DOCKER_SOCKET:-/var/run/docker.sock}"

if [ ! -S "${SOCKET}" ]; then
    echo "Нет сокета Docker: ${SOCKET}" >&2
    echo "Запустите Docker Desktop / Engine на хосте." >&2
    exit 1
fi

docker build -t "${IMAGE}" "${ROOT}/_linux-smoke-test"

MOUNT_SRC=0
if [ "${1:-}" = "--mount-src" ]; then
    MOUNT_SRC=1
    shift
fi

# install.sh кладёт CLI в ~/.local/bin — сразу в PATH (без new shell)
SMOKE_PATH="/root/.local/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"

if [ "${MOUNT_SRC}" = "1" ]; then
    echo "Смонтирован репозиторий хоста: /mnt/agent-cms-src (локальный install.sh без git push)"
    exec docker run --rm -it \
        -e "PATH=${SMOKE_PATH}" \
        -v "${SOCKET}:/var/run/docker.sock" \
        -v "${ROOT}:/mnt/agent-cms-src:ro" \
        "${IMAGE}" \
        bash -l "$@"
fi

exec docker run --rm -it \
    -e "PATH=${SMOKE_PATH}" \
    -v "${SOCKET}:/var/run/docker.sock" \
    "${IMAGE}" \
    bash -l "$@"
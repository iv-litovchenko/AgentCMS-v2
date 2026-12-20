#!/usr/bin/env bash
# Запуск smoke-Linux (нужен Docker на хосте: Mac Desktop / Linux).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
IMAGE="${AGENT_CMS_LINUX_SMOKE_IMAGE:-agent-cms-linux-smoke}"
SOCKET="${DOCKER_SOCKET:-/var/run/docker.sock}"
SMOKE_REPO_MOUNT="/root/agent-cms-v2"

if [ ! -S "${SOCKET}" ]; then
    echo "Нет сокета Docker: ${SOCKET}" >&2
    echo "Запустите Docker Desktop / Engine на хосте." >&2
    exit 1
fi

docker build -t "${IMAGE}" "${ROOT}/_linux-smoke-test"

MOUNT_HOST_REPO=1
if [ "${1:-}" = "--no-mount" ]; then
    MOUNT_HOST_REPO=0
    shift
fi
if [ "${1:-}" = "--mount-src" ]; then
    shift
fi

SMOKE_PATH="/root/.local/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"

run_args=(
    docker run --rm -it
    -e "PATH=${SMOKE_PATH}"
    -v "${SOCKET}:/var/run/docker.sock"
)

if [ "${MOUNT_HOST_REPO}" = "1" ]; then
    echo "Репозиторий хоста: ${ROOT} → ${SMOKE_REPO_MOUNT}"
    echo "  (compose bind-mount должен указывать на пути хоста; curl-clone в /root без mount на Mac не взлетит)"
    run_args+=(-v "${ROOT}:${SMOKE_REPO_MOUNT}")
fi

run_args+=("${IMAGE}" bash -l "$@")

exec "${run_args[@]}"
#!/usr/bin/env bash
# LAN IP хоста → var/cli/lan-host (QR мобильного ввода). Запуск на macOS/Linux хоста, не в контейнере.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
LAN_HOST_FILE="${ROOT_DIR}/var/cli/lan-host"
QUIET="${SYNC_LAN_HOST_QUIET:-0}"

detect_lan_ip() {
    local ip=""
    local uname_s
    uname_s="$(uname -s 2>/dev/null || echo "")"

    if [ "$uname_s" = "Darwin" ]; then
        ip="$(ipconfig getifaddr en0 2>/dev/null || true)"
        if [ -z "$ip" ]; then
            ip="$(ipconfig getifaddr en1 2>/dev/null || true)"
        fi
    fi

    if [ "$uname_s" = "Linux" ]; then
        ip="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
    fi

    if [ -z "$ip" ]; then
        ip="$(ip route get 1.1.1.1 2>/dev/null | awk '{for (i=1;i<=NF;i++) if ($i=="src") {print $(i+1); exit}}' || true)"
    fi

    echo "$ip"
}

write_lan_host() {
    local ip="$1"
    mkdir -p "$(dirname "${LAN_HOST_FILE}")"
    if [ -n "${ip}" ]; then
        printf '%s\n' "${ip}" > "${LAN_HOST_FILE}"
        if [ "${QUIET}" != "1" ]; then
            echo "sync-lan-host: ${ip} → ${LAN_HOST_FILE}"
        fi
        return 0
    fi

    if [ -f "${LAN_HOST_FILE}" ]; then
        rm -f "${LAN_HOST_FILE}"
    fi
    if [ "${QUIET}" != "1" ]; then
        echo "sync-lan-host: LAN IP не найден, файл сброшен"
    fi
}

LAN_IP="$(detect_lan_ip)"
CURRENT=""
if [ -f "${LAN_HOST_FILE}" ]; then
    CURRENT="$(tr -d ' \n\r' < "${LAN_HOST_FILE}" || true)"
fi

if [ "${LAN_IP}" = "${CURRENT}" ] && [ -n "${LAN_IP}" ]; then
    if [ "${QUIET}" != "1" ]; then
        echo "sync-lan-host: без изменений (${LAN_IP})"
    fi
    exit 0
fi

write_lan_host "${LAN_IP}"
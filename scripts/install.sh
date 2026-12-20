#!/usr/bin/env bash
# Agent CMS — установщик macOS / Linux (curl | bash или bash scripts/install.sh)
set -euo pipefail

SCRIPT_DIR=""
BUNDLED_ROOT=""
_install_src="${BASH_SOURCE[0]:-}"
if [ -z "${_install_src}" ] || [ ! -f "${_install_src}" ]; then
    if [ -n "${0}" ] && [ "${0}" != "bash" ] && [ "${0}" != "-bash" ] && [ -f "${0}" ]; then
        _install_src="${0}"
    fi
fi
if [ -n "${_install_src}" ] && [ -f "${_install_src}" ]; then
    SCRIPT_DIR="$(cd "$(dirname "${_install_src}")" && pwd)"
    BUNDLED_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
fi
unset _install_src

AGENT_CMS_REPO="${AGENT_CMS_REPO:-https://github.com/iv-litovchenko/AgentCMS-v2.git}"
AGENT_CMS_BRANCH="${AGENT_CMS_BRANCH:-main}"

INSTALL_DIR=""
VPS=0
DO_START=0
FROM_REPO=0

usage() {
    cat <<'EOF'
install.sh — Agent CMS (macOS / Linux)

  --dir PATH     каталог установки (по умолчанию ~/agent-cms-v2)
  --vps          Linux VPS: /var/www/agent-cms-v2 (нужен root или sudo)
  --start        после установки: agent-cms-v2-cli start (если Docker запущен)
  --help

Переменные: AGENT_CMS_REPO, AGENT_CMS_BRANCH
EOF
}

while [ $# -gt 0 ]; do
    case "$1" in
        --dir)
            INSTALL_DIR="$2"
            shift 2
            ;;
        --vps)
            VPS=1
            shift
            ;;
        --start)
            DO_START=1
            shift
            ;;
        --help|-h)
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

need_cmd() {
    if ! command -v "$1" >/dev/null 2>&1; then
        echo "Нужна команда: $1" >&2
        exit 1
    fi
}

detect_platform() {
    local uname_s
    uname_s="$(uname -s)"
    if [ "${uname_s}" = "Darwin" ]; then
        echo "mac"
    elif [ "${uname_s}" = "Linux" ]; then
        echo "linux"
    else
        echo "linux"
    fi
}

default_install_dir() {
    if [ "${VPS}" = "1" ]; then
        echo "/var/www/agent-cms-v2"
    else
        echo "${HOME}/agent-cms-v2"
    fi
}

ensure_git() {
    need_cmd git
}

clone_or_use_repo() {
    if [ -n "${INSTALL_DIR}" ] && [ -d "${INSTALL_DIR}/.git" ] && [ -f "${INSTALL_DIR}/docker-compose.yml" ]; then
        echo "Используем существующий репозиторий: ${INSTALL_DIR}"
        return 0
    fi

    if [ -n "${BUNDLED_ROOT}" ] && [ -f "${BUNDLED_ROOT}/docker-compose.yml" ] && [ -z "${INSTALL_DIR}" ]; then
        FROM_REPO=1
        INSTALL_DIR="${BUNDLED_ROOT}"
        echo "Локальный репозиторий: ${INSTALL_DIR}"
        return 0
    fi

    if [ -z "${INSTALL_DIR}" ]; then
        INSTALL_DIR="$(default_install_dir)"
    fi

    if [ -d "${INSTALL_DIR}/.git" ] && [ -f "${INSTALL_DIR}/docker-compose.yml" ]; then
        echo "Уже установлено: ${INSTALL_DIR}"
        return 0
    fi

    if [ -d "${INSTALL_DIR}" ] && [ "$(ls -A "${INSTALL_DIR}" 2>/dev/null | wc -l | tr -d ' ')" != "0" ]; then
        echo "Каталог не пуст и не git: ${INSTALL_DIR}" >&2
        exit 1
    fi

    mkdir -p "$(dirname "${INSTALL_DIR}")"
    echo "Клонирование ${AGENT_CMS_REPO} → ${INSTALL_DIR}"
    git clone --depth 1 --branch "${AGENT_CMS_BRANCH}" "${AGENT_CMS_REPO}" "${INSTALL_DIR}"
}

seed_var_cli() {
    local cli_dir="${INSTALL_DIR}/var/cli"
    local inc="${cli_dir}/maintenance-check.inc"
    mkdir -p "${cli_dir}"
    if [ ! -f "${inc}" ]; then
        printf '%s\n' '# maintenance off — agent-cms-v2-cli maintenance on|off' >"${inc}"
    fi
}

set_override_host_platform() {
    local platform="$1"
    local f="${INSTALL_DIR}/docker-compose.override.yml"
    if [ ! -f "${f}" ]; then
        return 0
    fi
    if [ "$(uname -s)" = "Darwin" ]; then
        sed -i '' -E "s/APP_HOST_PLATFORM: .*/APP_HOST_PLATFORM: ${platform}/" "${f}"
    else
        sed -i -E "s/APP_HOST_PLATFORM: .*/APP_HOST_PLATFORM: ${platform}/" "${f}"
    fi
}

seed_cms_dotenv() {
    local cms_env="${INSTALL_DIR}/apps/cms/.env"
    local cms_example="${INSTALL_DIR}/apps/cms/.env.example"
    if [ -f "${cms_env}" ]; then
        return 0
    fi
    if [ ! -f "${cms_example}" ]; then
        return 0
    fi
    cp "${cms_example}" "${cms_env}"
    echo "Создан apps/cms/.env из apps/cms/.env.example"
}

prepare_env() {
    cd "${INSTALL_DIR}"
    seed_var_cli
    seed_cms_dotenv
    if [ ! -f .env ] && [ -f .env.example ]; then
        cp .env.example .env
        echo "Создан .env из .env.example"
    fi
    if [ ! -f docker-compose.override.yml ] && [ -f docker-compose.override.example.yml ]; then
        cp docker-compose.override.example.yml docker-compose.override.yml
        echo "Создан docker-compose.override.yml (dev, код с диска)"
    fi
    if [ -f "${INSTALL_DIR}/scripts/sync-lan-host.sh" ]; then
        SYNC_LAN_HOST_QUIET=1 bash "${INSTALL_DIR}/scripts/sync-lan-host.sh" || true
    fi
}

install_cli() {
    local bin_dir="${HOME}/.local/bin"
    local config_dir="${HOME}/.config/agent-cms-v2"
    local platform
    platform="$(detect_platform)"
    if [ -n "${AGENT_CMS_PLATFORM:-}" ]; then
        platform="${AGENT_CMS_PLATFORM}"
    fi

    mkdir -p "${bin_dir}" "${config_dir}"

    local cli_src="${INSTALL_DIR}/scripts/agent-cms-v2-cli"
    if [ ! -f "${cli_src}" ]; then
        echo "Нет CLI в репозитории: ${cli_src}" >&2
        echo "Повторите установку или укажите --dir с клоном Agent CMS." >&2
        exit 1
    fi

    rm -f "${bin_dir}/agent-cms-cli-v2"
    ln -sf "${cli_src}" "${bin_dir}/agent-cms-v2-cli"

    if [ "$(uname -s)" = "Linux" ]; then
        local system_bin="/usr/local/bin/agent-cms-v2-cli"
        if [ "$(id -u)" = "0" ]; then
            mkdir -p /usr/local/bin
            ln -sf "${cli_src}" "${system_bin}"
            echo "CLI: ${system_bin} → ${cli_src}"
        elif [ -d /usr/local/bin ] && [ -w /usr/local/bin ]; then
            ln -sf "${cli_src}" "${system_bin}"
            echo "CLI: ${system_bin}"
        fi
    fi

    cat >"${config_dir}/env" <<EOF
# Создано install.sh — не редактировать AGENT_CMS_ROOT вручную без причины
AGENT_CMS_ROOT="${INSTALL_DIR}"
AGENT_CMS_PLATFORM="${platform}"
AGENT_CMS_VPS="${VPS}"
EOF

    if [ "$(uname -s)" = "Linux" ] && [ "$(id -u)" = "0" ]; then
        cat >/etc/profile.d/agent-cms-v2-cli.sh <<'PROFILE_EOF'
# Agent CMS CLI
if [ -d "${HOME}/.local/bin" ]; then
  case ":${PATH}:" in
    *:"${HOME}/.local/bin":*) ;;
    *) PATH="${HOME}/.local/bin:${PATH}" ;;
  esac
fi
PROFILE_EOF
        echo "PATH: /etc/profile.d/agent-cms-v2-cli.sh"
    fi

    path_line='export PATH="${HOME}/.local/bin:${PATH}"'
    local rc_files="${HOME}/.profile ${HOME}/.zshrc ${HOME}/.bashrc"
    if [ "$(uname -s)" = "Darwin" ]; then
        rc_files="${rc_files} ${HOME}/.zprofile"
    fi
    for rc in ${rc_files}; do
        if [ ! -f "${rc}" ]; then
            if [ "${rc}" = "${HOME}/.profile" ] || [ "${rc}" = "${HOME}/.zshrc" ]; then
                touch "${rc}"
            else
                continue
            fi
        fi
        if ! grep -q '.local/bin' "${rc}" 2>/dev/null; then
            echo "" >>"${rc}"
            echo "# Agent CMS CLI" >>"${rc}"
            echo "${path_line}" >>"${rc}"
        fi
    done

    echo "CLI: ${bin_dir}/agent-cms-v2-cli"
}

print_next_steps() {
    local platform
    platform="$(detect_platform)"
    cat <<EOF

Готово.
  Каталог:  ${INSTALL_DIR}
  Платформа: ${platform}
  Конфиг:   ~/.config/agent-cms-v2/env

Linux (root): команда agent-cms-v2-cli в /usr/local/bin. Иначе PATH в ~/.profile / ~/.zshrc — новый терминал или: source ~/.profile

  agent-cms-v2-cli status
  agent-cms-v2-cli start   # нужен Docker Desktop / Engine

  CMS:  http://localhost:8080/
  HTTPS: https://localhost:8443/

Фронт на start/restart: agent-cms-v2-cli start
EOF
}

main() {
    if [ "${VPS}" = "1" ] && [ -z "${INSTALL_DIR}" ]; then
        INSTALL_DIR="/var/www/agent-cms-v2"
    fi

    local platform
    platform="$(detect_platform)"
    if [ -n "${AGENT_CMS_PLATFORM:-}" ]; then
        platform="${AGENT_CMS_PLATFORM}"
    fi

    ensure_git
    clone_or_use_repo
    prepare_env
    set_override_host_platform "${platform}"
    install_cli
    print_next_steps

    export PATH="${HOME}/.local/bin:${PATH}"
    if [ "${DO_START}" = "1" ]; then
        if docker info >/dev/null 2>&1; then
            agent-cms-v2-cli start
        else
            echo "Docker не запущен — пропуск --start. Позже: agent-cms-v2-cli start"
        fi
    fi
}

main

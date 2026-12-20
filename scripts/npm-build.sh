#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "${ROOT}/apps/cms"
npm ci
npm run build
echo "OK: apps/cms/public/build (.vite/manifest.json)"

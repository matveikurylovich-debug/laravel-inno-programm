#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")"

case "${START_ENV:-local}" in
  local) export COMPOSE_FILE="compose.yaml:compose.dev.yaml" ;;
  ci) export COMPOSE_FILE="compose.yaml" ;;
  *) printf 'Unknown START_ENV=%s (local|ci)\n' "$START_ENV" >&2; exit 1 ;;
esac

docker compose --profile '*' down --remove-orphans "$@"

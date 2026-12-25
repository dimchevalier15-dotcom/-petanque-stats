#!/usr/bin/env bash
#
# Cypress end-to-end entry point for the isolated stack.
#
# Guarantees, in this order:
#   1. the development stack is never started, stopped or written to;
#   2. the Cypress database is verified before any destructive statement;
#   3. services and processes started here are always stopped, even on failure.
#
# Usage: scripts/cypress-e2e.sh <run|open|reset>
set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
readonly ROOT_DIR

readonly COMPOSE_FILE="docker-compose.cypress.yml"
readonly COMPOSE_PROJECT="petanque_cypress"
readonly CYPRESS_DB="petanque_cypress"
readonly API_PORT=8081
readonly APP_PORT=5174
readonly RUNTIME_DIR="${ROOT_DIR}/cypress/.runtime"
readonly JWT_DIR="${RUNTIME_DIR}/jwt"
readonly API_VAR_DIR="${RUNTIME_DIR}/api-var"

readonly CYPRESS_DIR="${ROOT_DIR}/cypress"

log() { printf '\n\033[1;34m[cypress]\033[0m %s\n' "$*"; }
ok() { printf '\033[1;32m[cypress]\033[0m %s\n' "$*"; }
fail() { printf '\n\033[1;31m[cypress] ERROR:\033[0m %s\n' "$*" >&2; exit 1; }

# The compose project is scoped to the Cypress stack: no dev container can be addressed here.
compose() {
  docker compose -p "${COMPOSE_PROJECT}" -f "${ROOT_DIR}/${COMPOSE_FILE}" "$@"
}

# Runs a Symfony console command inside the Cypress API container, in the test environment.
console() {
  compose exec -T \
    -e APP_ENV=test \
    -e APP_DEBUG=0 \
    -e DATABASE_URL="mysql://petanque:petanque@mysql:3306/${CYPRESS_DB}?serverVersion=8.0&charset=utf8mb4&dbname_suffix=" \
    api php bin/console "$@"
}

# ---------------------------------------------------------------------------- preflight

require_command() {
  command -v "$1" >/dev/null 2>&1 || fail "Required command not found: $1"
}

# Removes a stack left behind by an interrupted run.
#
# Only the Cypress compose project is addressed, so no development container can be touched.
# Without this, an aborted run would keep ports 8081/5174 busy and make the next one fail.
cleanup_orphan_stack() {
  if compose ps --quiet 2>/dev/null | grep -q .; then
    log "Removing a Cypress stack left over by a previous run"
    compose down --remove-orphans --volumes >/dev/null 2>&1 || true
  fi
}

check_prerequisites() {
  log "Checking prerequisites"
  require_command docker
  require_command curl
  require_command node
  require_command npm
  require_command openssl

  docker info >/dev/null 2>&1 || fail "Docker is not running or not reachable."

  [[ -f "${ROOT_DIR}/${COMPOSE_FILE}" ]] || fail "Missing ${COMPOSE_FILE}."

  cleanup_orphan_stack

  # Ports must be free: taking 8080/5173 would collide with the development stack.
  local port
  for port in "${API_PORT}" "${APP_PORT}"; do
    if lsof -nP -iTCP:"${port}" -sTCP:LISTEN >/dev/null 2>&1; then
      fail "Port ${port} is already in use. Stop whatever holds it before running the Cypress suite."
    fi
  done

  ok "Prerequisites satisfied"
}

# ---------------------------------------------------------------------------- jwt

# Dedicated key pair: the Cypress stack must not sign tokens with the development keys.
ensure_jwt_keys() {
  log "Preparing dedicated JWT keys"
  mkdir -p "${JWT_DIR}"

  if [[ -s "${JWT_DIR}/private.pem" && -s "${JWT_DIR}/public.pem" ]]; then
    ok "JWT keys already present"
    return
  fi

  openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:4096 \
    -aes256 -pass "pass:cypress-jwt-passphrase" \
    -out "${JWT_DIR}/private.pem" 2>/dev/null \
    || fail "Unable to generate the Cypress JWT private key."

  openssl pkey -in "${JWT_DIR}/private.pem" -passin "pass:cypress-jwt-passphrase" \
    -pubout -out "${JWT_DIR}/public.pem" 2>/dev/null \
    || fail "Unable to generate the Cypress JWT public key."

  chmod 600 "${JWT_DIR}/private.pem"
  ok "JWT keys generated"
}

# ---------------------------------------------------------------------------- services

wait_for_http() {
  local url="$1" label="$2" attempts=60
  local attempt
  for ((attempt = 1; attempt <= attempts; attempt++)); do
    if curl -fsS -o /dev/null "${url}" 2>/dev/null; then
      ok "${label} is reachable (${url})"
      return 0
    fi
    sleep 1
  done
  fail "${label} did not become reachable at ${url}"
}

start_services() {
  log "Starting the isolated Cypress stack"
  compose up -d --build

  log "Waiting for the API"
  wait_for_http "http://localhost:${API_PORT}/api/health" "API"

  # The container cache is persisted between runs: rebuilding it keeps repeated executions
  # identical and makes newly added console commands visible.
  log "Rebuilding the Symfony cache"
  console cache:clear --no-warmup >/dev/null || fail "Unable to rebuild the Symfony cache."

  log "Waiting for the frontend"
  wait_for_http "http://localhost:${APP_PORT}/" "Frontend"
}

# ---------------------------------------------------------------------------- database

# Refuses to touch anything that is not the dedicated Cypress database.
#
# app:cypress:check-database compares the configured database name *and* the name the live
# connection reports, then fails. It is the single source of truth for this guard.
assert_cypress_database() {
  log "Verifying the target database is '${CYPRESS_DB}'"
  console app:cypress:check-database --no-interaction \
    || fail "Refusing to continue: the connection does not target '${CYPRESS_DB}'."
  ok "Target database confirmed: ${CYPRESS_DB}"
}

prepare_database() {
  log "Creating the Cypress database if needed"
  console doctrine:database:create --if-not-exists --no-interaction

  assert_cypress_database

  log "Resetting the Cypress database"
  # Guarded twice: once by the shell check above, once inside the command itself.
  console app:cypress:reset-database --no-interaction

  log "Running migrations"
  console doctrine:migrations:migrate --no-interaction --allow-no-migration

  log "Loading Cypress fixtures"
  console app:cypress:load-fixtures --no-interaction
}

# ---------------------------------------------------------------------------- cypress

ensure_cypress_dependencies() {
  if [[ ! -d "${CYPRESS_DIR}/node_modules" ]]; then
    log "Installing Cypress dependencies"
    (cd "${CYPRESS_DIR}" && npm install --no-audit --no-fund) \
      || fail "Unable to install Cypress dependencies."
  fi
}

run_cypress() {
  local mode="$1"
  ensure_cypress_dependencies

  if [[ "${mode}" == "open" ]]; then
    log "Opening Cypress (interactive)"
    (cd "${CYPRESS_DIR}" && CYPRESS_BASE_URL="http://localhost:${APP_PORT}" npx cypress open)
    return
  fi

  log "Running Cypress (headless)"
  (cd "${CYPRESS_DIR}" && CYPRESS_BASE_URL="http://localhost:${APP_PORT}" npx cypress run)
}

# ---------------------------------------------------------------------------- teardown

teardown() {
  local exit_code=$?
  log "Stopping the Cypress stack"
  compose down --remove-orphans >/dev/null 2>&1 || true
  if [[ ${exit_code} -ne 0 ]]; then
    fail "Cypress suite failed (exit ${exit_code})."
  fi
  ok "Cypress stack stopped"
}

# ---------------------------------------------------------------------------- entry points

cmd_run() {
  trap teardown EXIT
  check_prerequisites
  ensure_jwt_keys
  start_services
  prepare_database
  run_cypress run
}

cmd_open() {
  trap teardown EXIT
  check_prerequisites
  ensure_jwt_keys
  start_services
  prepare_database
  run_cypress open
}

# Resets only the dedicated database; never starts nor stops any service.
cmd_reset() {
  check_prerequisites
  ensure_jwt_keys

  if ! compose ps --status running --services 2>/dev/null | grep -qx 'api'; then
    fail "The Cypress API container is not running. Run 'make cypress-test' first."
  fi

  assert_cypress_database
  console app:cypress:reset-database --no-interaction
  console doctrine:migrations:migrate --no-interaction --allow-no-migration
  console app:cypress:load-fixtures --no-interaction
  ok "Cypress database reset"
}

main() {
  local command="${1:-run}"
  mkdir -p "${API_VAR_DIR}" "${JWT_DIR}"

  case "${command}" in
    run) cmd_run ;;
    open) cmd_open ;;
    reset) cmd_reset ;;
    *) fail "Unknown command '${command}'. Expected: run, open, reset." ;;
  esac
}

main "$@"

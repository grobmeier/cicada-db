#!/bin/sh
set -eu
cd "$(dirname "$0")"
export COMPOSE_PROJECT_NAME="cicada-sql-$$"
trap 'docker compose down --volumes --rmi local' EXIT
docker compose build tests
docker compose up -d --wait mysql pgsql
docker compose run --rm tests

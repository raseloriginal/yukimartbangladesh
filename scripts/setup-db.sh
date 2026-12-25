#!/usr/bin/env bash
# Creates the two PostgreSQL roles and the databases. Run once, as a PostgreSQL superuser.
#   DB_OWNER_PASSWORD=... DB_PASSWORD=... ./scripts/setup-db.sh
#
# yukimart_owner  owns the tables and runs migrations.
# yukimart_app    is what the website uses. It owns nothing, so Row Level Security always applies to it.
set -euo pipefail
: "${DB_OWNER_PASSWORD:?Set DB_OWNER_PASSWORD}"
: "${DB_PASSWORD:?Set DB_PASSWORD}"

psql -v ON_ERROR_STOP=1 -v owner_pw="$DB_OWNER_PASSWORD" -v app_pw="$DB_PASSWORD" -v databases="${DATABASES:-yukimart,yukimart_test}" "${@:-postgres}" <<'SQL'
SELECT 'CREATE ROLE yukimart_owner' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'yukimart_owner') \gexec
SELECT 'CREATE ROLE yukimart_app'   WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'yukimart_app') \gexec
ALTER ROLE yukimart_owner LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'owner_pw';
ALTER ROLE yukimart_app   LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'app_pw';
SELECT format('CREATE DATABASE %I OWNER yukimart_owner', d)
  FROM unnest(string_to_array(:'databases', ',')) d
 WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = d) \gexec
SQL

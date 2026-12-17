#!/bin/sh
set -eu

: "${HTTPS_ENABLED:=true}"
: "${FRONTEND_PORT:=3012}"
: "${BACKEND_PORT:=3013}"
: "${LOGGING_ENABLED:=true}"
: "${FRONTEND_ORIGINS:=*}"

: "${BACKEND_SYSID:=}"
: "${BACKEND_PROTOCOL:=https}"
: "${BACKEND_HOSTNAME:=localhost}"
: "${BACKEND_PATH_PREFIX:=api}"
: "${BACKEND_SERVER_PORT:=443}"
: "${BACKEND_VALIDATE_SESSION:=true}"
: "${BACKEND_SERVERS_JSON:=}"

: "${CERT_DIR:=/app/certs}"
: "${CERT_CN:=localhost}"
: "${CERT_DAYS:=3650}"

mkdir -p "${CERT_DIR}"

if [ "${HTTPS_ENABLED}" = "true" ] && { [ ! -f "${CERT_DIR}/privkey.pem" ] || [ ! -f "${CERT_DIR}/fullchain.pem" ]; }; then
    echo "Generating self-signed certificate for CN=${CERT_CN}..."
    openssl req -x509 -nodes -newkey rsa:2048 -days "${CERT_DAYS}" \
        -keyout "${CERT_DIR}/privkey.pem" \
        -out "${CERT_DIR}/fullchain.pem" \
        -subj "/CN=${CERT_CN}" \
        -addext "subjectAltName=DNS:${CERT_CN}"
    chmod 600 "${CERT_DIR}/privkey.pem"
fi

if [ -n "${BACKEND_SERVERS_JSON}" ]; then
    backend_servers=$(printf '%s' "${BACKEND_SERVERS_JSON}" | jq -c .)
elif [ -n "${BACKEND_SYSID}" ]; then
    backend_servers=$(jq -n \
        --arg sysId "${BACKEND_SYSID}" \
        --arg protocol "${BACKEND_PROTOCOL}" \
        --arg hostName "${BACKEND_HOSTNAME}" \
        --arg pathPrefix "${BACKEND_PATH_PREFIX}" \
        --arg port "${BACKEND_SERVER_PORT}" \
        --argjson validateSession "${BACKEND_VALIDATE_SESSION}" \
        '{($sysId): {protocol: $protocol, hostName: $hostName, pathPrefix: $pathPrefix, port: $port, validateSession: $validateSession}}')
else
    backend_servers='{}'
fi

jq -n \
    --argjson https "${HTTPS_ENABLED}" \
    --arg pk "${CERT_DIR}/privkey.pem" \
    --arg ce "${CERT_DIR}/fullchain.pem" \
    --argjson frontendPort "${FRONTEND_PORT}" \
    --argjson backendPort "${BACKEND_PORT}" \
    --argjson loggingEnabled "${LOGGING_ENABLED}" \
    --argjson frontendOrigins "$(printf '%s' "${FRONTEND_ORIGINS}" | jq -R -c 'split(",")')" \
    --argjson backendServers "${backend_servers}" \
    '{
        https: $https,
        cert: {pk: $pk, ce: $ce},
        frontendPort: $frontendPort,
        backendPort: $backendPort,
        loggingEnabled: $loggingEnabled,
        frontendOrigins: $frontendOrigins,
        backendServers: $backendServers
    }' > /app/config.json

echo "Wrote /app/config.json (frontendPort=${FRONTEND_PORT}, backendPort=${BACKEND_PORT}, https=${HTTPS_ENABLED})"

exec "$@"

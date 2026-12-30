#!/bin/sh
# The documents volume is mounted at storage/app: make sure every folder Laravel writes to exists.
set -e
cd /var/www/html
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache
if [ "${ONLINE_INTAKE_ENABLED:-false}" = true ]; then
    mkdir -p storage/app/.online-intake-signatures
fi

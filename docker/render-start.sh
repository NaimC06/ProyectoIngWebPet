#!/bin/sh
set -eu

cd /app

configuracion_valida=true
if [ "${APP_ENV:-}" != prod ]; then
    echo 'Configuración inválida: APP_ENV.' >&2
    configuracion_valida=false
fi
if [ "${APP_DEBUG:-}" != 0 ]; then
    echo 'Configuración inválida: APP_DEBUG.' >&2
    configuracion_valida=false
fi
if [ "${CORE_DATA_MODE:-}" != demo ]; then
    echo 'Configuración inválida: CORE_DATA_MODE.' >&2
    configuracion_valida=false
fi
if [ "${DATABASE_URL:-}" != 'sqlite:////app/var/core_demo.db' ]; then
    echo 'Configuración inválida: DATABASE_URL.' >&2
    configuracion_valida=false
fi
if [ "$configuracion_valida" = false ]; then
    exit 1
fi
if [ -z "${APP_SECRET:-}" ] || [ -z "${CORE_DEMO_PASSWORD:-}" ] \
    || [ "${#APP_SECRET}" -lt 32 ] || [ "${#CORE_DEMO_PASSWORD}" -lt 12 ]; then
    echo 'Configure APP_SECRET (32 caracteres o más) y CORE_DEMO_PASSWORD (12 o más).' >&2
    exit 1
fi
case "${PORT:-10000}" in
    ''|*[!0-9]*) echo 'PORT debe ser numérico.' >&2; exit 1 ;;
esac
port=${PORT:-10000}
if [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; then
    echo 'PORT fuera de rango.' >&2
    exit 1
fi

if [ ! -e var/core_demo.db ]; then
    # La conexión temporal en memoria permite al comando crear su propia demo,
    # sin abrir ni modificar una base real o una demo existente.
    CORE_DATA_MODE=real DATABASE_URL=sqlite:///:memory: \
        php bin/console app:core:demo:crear --meses=15 --seed=42 --no-interaction
    chown www-data:www-data var/core_demo.db
fi

# El listener existente comprueba la ruta efectiva y el manifiesto antes de servir.
php bin/console list --raw --no-interaction > /dev/null

sed -i "s/Listen 80/Listen $port/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:$port>/" /etc/apache2/sites-available/000-default.conf
exec apache2-foreground

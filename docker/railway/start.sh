#!/bin/sh
# Démarrage de l'image de démonstration (Railway) : aucune variable obligatoire.
# Les données (base SQLite, pièces déposées, clé de chiffrement) vivent dans $DATA_DIR,
# à monter sur un volume Railway pour qu'elles survivent aux redéploiements.
set -e
cd /app/backend

DATA="${DATA_DIR:-/data}"
mkdir -p "$DATA"

# Clé de chiffrement : générée une fois, conservée sur le volume
if [ -z "$APP_KEY" ]; then
  [ -f "$DATA/app_key" ] || php artisan key:generate --show > "$DATA/app_key"
  export APP_KEY="$(cat "$DATA/app_key")"
fi

# Adresse publique fournie par Railway (Settings > Networking > Generate Domain)
DOMAINE="${RAILWAY_PUBLIC_DOMAIN:-localhost}"
export APP_URL="${APP_URL:-https://$DOMAINE}"
export FRONTEND_URL="${FRONTEND_URL:-$APP_URL}"
export SANCTUM_STATEFUL_DOMAINS="${SANCTUM_STATEFUL_DOMAINS:-$DOMAINE}"

# Base SQLite et fichiers déposés sur le volume
if [ "$DB_CONNECTION" = "sqlite" ]; then
  export DB_DATABASE="${DB_DATABASE:-$DATA/database.sqlite}"
  touch "$DB_DATABASE"
fi
if [ ! -L storage/app ]; then
  [ -d "$DATA/app" ] || cp -r storage/app "$DATA/app"
  rm -rf storage/app
  ln -s "$DATA/app" storage/app
fi

# Données de démonstration au premier démarrage (comptes au mot de passe « password ») :
# base reconstruite de zéro tant que la démonstration n'a pas été chargée en entier
if [ "${DEMO_SEED:-1}" = "1" ] && [ ! -f "$DATA/.demo" ]; then
  php artisan migrate:fresh --seed --force
  touch "$DATA/.demo"
else
  php artisan migrate --force
fi

php artisan config:cache
php artisan route:cache

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}" --no-reload

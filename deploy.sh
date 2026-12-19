#!/usr/bin/env bash
# Déploiement en production — à lancer SUR LE SERVEUR depuis /home/ubuntu/tableaublanc
#   ./deploy.sh
# Depuis le poste local : ssh vpsperso 'cd ~/tableaublanc && ./deploy.sh'
set -euo pipefail
cd "$(dirname "$0")"

grep -q '^COMPOSE_FILE=.*compose.prod.yaml' .env || { echo "✗ .env racine sans COMPOSE_FILE prod : abandon"; exit 1; }

echo "→ git pull"
git pull --ff-only

echo "→ build + (re)démarrage des conteneurs"
docker compose up -d --build --remove-orphans

echo "→ dépendances PHP"
docker compose exec -T php composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

echo "→ migrations"
docker compose exec -T -u www-data php php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "→ cache"
docker compose exec -T php chown -R www-data:www-data var
docker compose exec -T -u www-data php php bin/console cache:clear
docker compose restart nginx >/dev/null

# --resolve : le serveur ne peut pas joindre sa propre IP publique (hairpin NAT)
code=$(curl -s -m 15 -o /dev/null -w '%{http_code}' --resolve gribouillon.fr:443:127.0.0.1 https://gribouillon.fr/login || true)
[ "$code" = 200 ] && echo "✓ Déployé ($(git log -1 --format='%h %s'))" || { echo "✗ /login répond $code"; exit 1; }

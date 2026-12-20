#!/bin/bash
# deploy-<app>.sh — déploiement via image Docker Hub
# Usage : bash deploy-<app>.sh
set -e

APP="shopdropdown"
DOMAIN="shopdropdown.barriservices.com"
APP_DIR="/var/www/$APP"
SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "📁 [1/4] Dossier projet"
sudo mkdir -p "$APP_DIR"

echo "📋 [2/4] Copie des 3 fichiers de configuration"
for f in docker-compose.yml .env docker-entrypoint.sh; do
    [ -f "$SRC_DIR/$f" ] || { echo "❌ $f introuvable dans $SRC_DIR"; exit 1; }
    sudo cp "$SRC_DIR/$f" "$APP_DIR/$f"
done
sudo chmod +x "$APP_DIR/docker-entrypoint.sh"
sudo sed -i 's/\r$//' "$APP_DIR/docker-entrypoint.sh"
sudo chmod 600 "$APP_DIR/.env"

echo "🌐 [3/4] Réseau Traefik"
sudo docker network inspect web >/dev/null 2>&1 || { echo "❌ Réseau web introuvable"; exit 1; }

echo "🐳 [4/4] Démarrage"
cd "$APP_DIR"
sudo docker compose config -q
sudo docker compose pull
sudo docker compose up -d --remove-orphans
sudo docker compose ps

echo ""
echo "╔══════════════════════════════════════════════╗"
echo "║  ✅ DÉPLOIEMENT TERMINÉ                      ║"
echo "║  🌐 https://$DOMAIN     ║"
echo "║  🐳 Container : shopdropdown (port $PORT)       ║"
echo "╚══════════════════════════════════════════════╝"
echo ""

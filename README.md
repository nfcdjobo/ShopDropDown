# shopdropdown

<!-- on local -->
composer require --dev barryvdh/laravel-ide-helper
docker build --platform linux/amd64 -t nfcdjobo/shopdropdown:latest .
docker push nfcdjobo/shopdropdown:latest

<!-- on vps -->
cd /var/www/shopdropdown
sudo docker compose pull web
sudo docker compose up -d
2V&wMtD$K@D!M1SLcckT8#s*

php artisan optimize:clear
php artisan queue:work     


sudo docker exec shopdropdown php artisan migrate:fresh --force --seed

sudo docker exec shopdropdown php artisan migrate --force



sudo nano /etc/postgresql/18/main/pg_hba.conf
sudo systemctl reload postgresql


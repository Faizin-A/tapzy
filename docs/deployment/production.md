# TAPZY Production Deployment Runbook

## 1. Server Prerequisites

Runtime minimum proyek adalah **PHP 8.4.1**. Paket PHP 8.4 tidak dijamin
tersedia dari repository default Ubuntu; gunakan sumber paket yang sesuai
dengan kebijakan deployment dan pastikan versi patch minimum 8.4.1 terpasang.

Install on Ubuntu 24.04 LTS:

```bash
sudo apt update
sudo apt install -y nginx mysql-server redis-server supervisor certbot python3-certbot-nginx unzip
sudo apt install -y php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-gd
```

Verifikasi runtime setelah instalasi:

```bash
php -v
php-fpm8.4 -v
```

Enable services:

```bash
sudo systemctl enable --now nginx mysql redis-server supervisor php8.4-fpm
```

## 2. Application Directory

```bash
sudo mkdir -p /var/www/tapzy
sudo chown -R www-data:www-data /var/www/tapzy
```

Deploy application to `/var/www/tapzy/current`.

## 3. Environment

Copy `deploy/.env.production.example` to `/var/www/tapzy/current/.env`.

Generate and set secrets manually:

```bash
cd /var/www/tapzy/current
php artisan key:generate
```

Never commit `.env`.

## 4. Database

Create database and application user manually. Do not use root in production.

```sql
CREATE DATABASE tapzy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tapzy_app'@'localhost' IDENTIFIED BY 'strong-password';
GRANT ALL PRIVILEGES ON tapzy.* TO 'tapzy_app'@'localhost';
FLUSH PRIVILEGES;
```

## 5. Deploy Commands

```bash
cd /var/www/tapzy/current
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link
```

## 6. Service Configuration

Install configs:

```bash
sudo cp deploy/nginx/tapzy.conf /etc/nginx/sites-available/tapzy
sudo ln -s /etc/nginx/sites-available/tapzy /etc/nginx/sites-enabled/tapzy
sudo cp deploy/php-fpm/tapzy.conf /etc/php/8.4/fpm/pool.d/tapzy.conf
sudo cp deploy/supervisor/tapzy.conf /etc/supervisor/conf.d/tapzy.conf
sudo cp deploy/logrotate/tapzy /etc/logrotate.d/tapzy
sudo nginx -t
sudo systemctl reload nginx php8.4-fpm
sudo supervisorctl reread
sudo supervisorctl update
```

## 7. SSL

```bash
sudo certbot --nginx -d tapzy.example.com
```

## 8. Firewall and SSH

```bash
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
```

SSH hardening:
- Disable root login.
- Disable password authentication.
- Use SSH keys only.
- Restrict SSH to trusted IPs if possible.

## 9. Backup

Create `/etc/tapzy/mysql-backup.cnf` with mode `0600`:

```ini
[mysqldump]
user=tapzy_app
password=strong-password
host=127.0.0.1
port=3306
```

Set permissions:

```bash
sudo chmod 600 /etc/tapzy/mysql-backup.cnf
```

Cron:

```cron
0 2 * * * DB_NAME=tapzy MYSQL_DEFAULTS_FILE=/etc/tapzy/mysql-backup.cnf BACKUP_DIR=/var/backups/tapzy BACKUP_RETENTION_DAYS=14 /var/www/tapzy/current/scripts/backup-mysql.sh >> /var/log/tapzy/backup.log 2>&1
```

Offsite example:

```cron
30 2 * * * rsync -a --delete /var/backups/tapzy/ backup-user@backup-host:/backups/tapzy/
```

## 10. Restore

```bash
DB_NAME=tapzy MYSQL_DEFAULTS_FILE=/etc/tapzy/mysql-backup.cnf BACKUP_FILE=/var/backups/tapzy/file.sql.gz scripts/restore-mysql.sh --yes
```

Only restore into the intended production database. Verify with a test restore on an isolated database first.

## 11. Rollback

1. Stop queue worker and Reverb.
2. Restore previous application release.
3. Restore database backup if needed.
4. Clear and rebuild caches.
5. Restart services.
6. Run smoke tests.

## 12. Health Checks

- Application: `https://tapzy.example.com/up`
- API: `https://tapzy.example.com/api/v1/health`
- Queue worker: `sudo supervisorctl status tapzy-queue`
- Reverb: `sudo supervisorctl status tapzy-reverb`
- Scheduler: inspect cron and Laravel schedule.

## 13. Log Rotation

Install `deploy/logrotate/tapzy` to `/etc/logrotate.d/tapzy`.

## 14. Post-Deploy Verification

- Login Super Admin.
- Login Merchant.
- Open/close/reset queue session.
- Create queue as customer.
- Track queue.
- Create order.
- Download report.
- Verify no console errors.
- Verify no horizontal overflow on mobile.

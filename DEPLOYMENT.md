# Ningrat OLT — Deployment Guide

## Requirements

- PHP 8.4+ with `sockets`, `pcntl`, `redis`, `pdo_mysql` / `pdo_pgsql` / `pdo_sqlite`
- Composer & Node.js 22+
- Redis (used for session, cache, queue, and Laravel Horizon)

## Initial Setup

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build

cp .env.example .env
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
```

## Queue Workers (Laravel Horizon)

Telnet device commands run on the `telnet` queue, and Telegram updates/notifications run on the `telegram` queue. Configure Horizon under Supervisor:

```ini
[program:ningrat-horizon]
process_name=%(program_name)s
command=php /var/www/ningrat-olt/artisan horizon
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/ningrat-horizon.log
stopwaitsecs=3600
```

## Scheduler

Add the Laravel scheduler cron entry for daily ONU inventory sync (`SyncOnuInventoryJob` at 02:00):

```cron
* * * * * cd /var/www/ningrat-olt && php artisan schedule:run >> /dev/null 2>&1
```

## Telegram Webhook

Configure the bot token, webhook URL (`https://your-domain.com/telegram/webhook`), and webhook secret either via `.env` (`TELEGRAM_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`) or in the Admin Panel under **Bot Settings**.

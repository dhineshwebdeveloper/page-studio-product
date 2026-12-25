# Putting Intelligent Page Studio online

Not tried on a server yet. Written for Ubuntu with Nginx, PHP 8.3 and MySQL 8.

## 1. Server
PHP 8.3 with `mbstring, xml, curl, zip, intl, bcmath, pdo_mysql, dom`; Composer; Node 22 for the build; MySQL 8;
Nginx; Supervisor; a certificate (certbot).

## 2. Code
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache
```
Keep a copy of `APP_KEY` in a safe place. All customer keys and passwords are encrypted with it and are lost without it.

## 3. `.env`
| Setting | Value |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL` | `https://your-domain` |
| `SESSION_SECURE_COOKIE` | `true` |
| `DB_*` | the MySQL database and its user |
| `MAIL_*` | your mail service. Sign-up, invites and SEO mails need it |
| `CONTACT_EMAIL`, `LEGAL_NAME`, `LEGAL_ADDRESS` | shown on the website, in terms and privacy |
| `STRIPE_*`, `RAZORPAY_*`, `PLAN_*` | see `.env.example`. Leave empty to keep billing off |

`STUDIO_ALLOW_PRIVATE_HOSTS` must stay off on a server: it would let customers reach the server's own network.

## 4. Nginx
```nginx
server {
    listen 443 ssl;
    server_name your-domain;
    root /var/www/page-studio/public;
    index index.php;
    client_max_body_size 8m;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
    location ~ /\.(?!well-known) { deny all; }
    location ~ \.php$ { deny all; }
}
```
`/robots.txt` and `/sitemap.xml` come from the app, so do not add a block that serves them as files.

## 5. Queue and timer
Supervisor, `/etc/supervisor/conf.d/page-studio.conf`:
```ini
[program:page-studio]
command=php /var/www/page-studio/artisan queue:work --sleep=3 --max-time=3600
user=www-data
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=620
```
Each job sets its own time limit. After every update run `php artisan queue:restart`.

Cron of `www-data`:
```
* * * * * cd /var/www/page-studio && php artisan schedule:run >> /dev/null 2>&1
```

## 6. Payments
1. Make a monthly price for each plan at Stripe, and a plan at Razorpay. Put their ids in `PLAN_*`.
2. Add the webhooks `https://your-domain/webhooks/stripe` and `https://your-domain/webhooks/razorpay`, and put their
   secrets in `.env`.
3. Try one subscription in test mode before you switch to live keys.

## 7. Before customers come
- Sign up with a real address and see that the mail arrives.
- Run one page from data to online, and one SEO fix.
- Have terms and privacy read by a lawyer.
- Back up the database every day, and try once to restore it.

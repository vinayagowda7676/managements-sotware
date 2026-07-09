# EC2 Setup & Auto-Deploy Guide (production branch)

How it works: every `git push` to the `production` branch triggers the GitHub Actions
workflow (`.github/workflows/deploy.yml`), which SSHes into the EC2 server and runs
`scripts/deploy.sh` (pull code → composer install → npm build → migrate → cache → reload).

---

## 1. Launch the EC2 instance

In the AWS Console → EC2 → Launch instance:

| Setting | Value |
|---|---|
| Name | taskly-production |
| AMI | Ubuntu Server 24.04 LTS (64-bit x86) |
| Instance type | t3.small minimum (2 GB RAM — needed for `npm run build`) |
| Key pair | Create new, e.g. `taskly-prod.pem` — download and keep safe |
| Storage | 20 GB gp3 |

Security group rules:
- SSH (22) — **My IP only**
- HTTP (80) — Anywhere (0.0.0.0/0)
- HTTPS (443) — Anywhere (0.0.0.0/0)

After launch: **Elastic IPs → Allocate → Associate** with this instance (so the IP never
changes on reboot).

DNS: in your domain panel, point `management.shopwellvia.in` **A record** → the Elastic IP.
(Do this early — the SSL certificate step needs DNS to resolve.)

## 2. Install server software

```bash
ssh -i taskly-prod.pem ubuntu@<ELASTIC_IP>

sudo apt update && sudo apt upgrade -y

# PHP 8.3 + required extensions
sudo apt install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath unzip git nginx

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Node.js 22 (for npm run build)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs

# 2 GB swap — prevents npm build from being killed on small instances
sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile
sudo mkswap /swapfile && sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

## 3. Clone the repo

```bash
# Deploy key so the server can pull from GitHub
ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub
```
Add that public key on GitHub: repo → Settings → **Deploy keys** → Add (read-only is enough).

```bash
sudo mkdir -p /var/www/taskly && sudo chown ubuntu:ubuntu /var/www/taskly
git clone -b production git@github.com:vinayagowda7676/managements-sotware.git /var/www/taskly
cd /var/www/taskly
```

## 4. Configure the app

```bash
cd /var/www/taskly
cp .env.example .env 2>/dev/null || nano .env   # create/edit .env
```

Production `.env` essentials:

```dotenv
APP_NAME=Taskly
APP_ENV=production
APP_DEBUG=false
APP_URL=https://management.shopwellvia.in
ASSET_URL=https://management.shopwellvia.in

DB_CONNECTION=mysql
DB_HOST=13.204.184.41
DB_PORT=3306
DB_DATABASE=managementsoftware_prod   # see WARNING below
DB_USERNAME=admin
DB_PASSWORD="<the admin MySQL password>"   # never commit the real password to git

SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=false
QUEUE_CONNECTION=sync
MAIL_MAILER=smtp
```

> **WARNING — database choice.** The MySQL server also hosts the LIVE `managementsoftware`
> database and `managementsoftware1` (local dev). Do NOT point this deployment at either:
> the deploy script runs `php artisan migrate --force` on every push. Create a fresh DB as
> root: `CREATE DATABASE managementsoftware_prod; GRANT ALL ON managementsoftware_prod.* TO 'admin'@'%';`
> Also add the EC2 Elastic IP to the DB server's inbound rules for port 3306.

First-time app setup:

```bash
php artisan key:generate
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan db:seed          # first deploy only — creates roles/permissions/owner
php artisan storage:link
sudo chown -R www-data:www-data storage bootstrap/cache
```

Allow the deploy script's two sudo commands without a password:

```bash
echo 'ubuntu ALL=(ALL) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm, /usr/bin/chown -R www-data\:www-data storage bootstrap/cache' \
  | sudo tee /etc/sudoers.d/deploy
```

## 5. Nginx + SSL

```bash
sudo tee /etc/nginx/sites-available/taskly <<'EOF'
server {
    listen 80;
    server_name management.shopwellvia.in;
    root /var/www/taskly/public;
    index index.php;
    client_max_body_size 50M;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
EOF
sudo ln -s /etc/nginx/sites-available/taskly /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx

# SSL certificate (auto-renews; also adds the 80→443 redirect)
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d management.shopwellvia.in --redirect
```

The app already trusts the proxy headers and forces https URLs in production
(`bootstrap/app.php` trustProxies + `AppServiceProvider` forceScheme).

## 6. Connect GitHub Actions (the auto-deploy)

Generate a key pair FOR GITHUB ACTIONS (separate from the deploy key):

```bash
ssh-keygen -t ed25519 -f ~/actions_key -N ""
cat ~/actions_key.pub >> ~/.ssh/authorized_keys
cat ~/actions_key        # copy the PRIVATE key
```

On GitHub: repo → Settings → Secrets and variables → **Actions** → New repository secret:

| Secret | Value |
|---|---|
| `EC2_HOST` | the Elastic IP |
| `EC2_USER` | `ubuntu` |
| `EC2_SSH_KEY` | the full private key contents (`-----BEGIN OPENSSH PRIVATE KEY-----` …) |

Then delete the local copy on the server: `rm ~/actions_key ~/actions_key.pub`

## 7. Test the pipeline

```bash
# from your Mac, in the project
git checkout production
git commit --allow-empty -m "test deploy"
git push origin production
```

Watch it run: GitHub repo → **Actions** tab. When green, verify:

```bash
curl -I http://management.shopwellvia.in    # expect 301 → https
curl -I https://management.shopwellvia.in/login   # expect 200, Set-Cookie ... secure
```

## Troubleshooting

- **Action fails at SSH**: check the 3 secrets; the security group must allow port 22 from
  `0.0.0.0/0` *or* add GitHub's IP ranges (simplest: allow 22 from anywhere but key-only auth).
- **npm build killed**: swap not enabled (step 2) or instance too small.
- **500 after deploy**: `tail -50 /var/www/taskly/storage/logs/laravel.log`
- **Migrate fails**: DB server security group must allow port 3306 from the EC2 Elastic IP.
- **Manual deploy**: `ssh ubuntu@<IP> 'bash /var/www/taskly/scripts/deploy.sh'`

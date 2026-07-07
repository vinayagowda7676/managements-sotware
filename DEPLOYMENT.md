# CI/CD — GitHub Actions → AWS EC2

This project deploys automatically with GitHub Actions.

- **`.github/workflows/ci.yml`** — runs tests + Pint + frontend build on every
  pull request and on pushes to non-`main` branches.
- **`.github/workflows/deploy.yml`** — on every push to `main` (e.g. merging a
  PR), runs the tests again and, if they pass, SSHes into the EC2 instance and
  releases the new code.
- **`deploy.sh`** — the release script that runs *on the server*.

```
push to main ──► [test job] ──► [deploy job] ──SSH──► EC2: git pull + ./deploy.sh
                    │                                        │
                fails → stop                    composer install --no-dev
                                                 npm ci && npm run build
                                                 php artisan migrate --force
                                                 rebuild caches + reload php-fpm
```

---

## 1. One-time EC2 server setup

SSH into your instance and install the runtime. Example for **Ubuntu 22.04**
(adjust for Amazon Linux). Nginx + PHP-FPM + MySQL is assumed.

```bash
# System packages
sudo apt update
sudo apt install -y nginx git unzip curl

# PHP 8.3 + extensions
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring \
  php8.3-xml php8.3-bcmath php8.3-curl php8.3-zip php8.3-gd php8.3-intl

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Node 22 (for `npm run build`)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs
```

### Clone the repo

```bash
sudo mkdir -p /var/www/app
sudo chown -R $USER:www-data /var/www/app
git clone https://github.com/<your-org>/<your-repo>.git /var/www/app
cd /var/www/app
```

> If the repo is private, add a **read-only deploy key** to the server
> (`ssh-keygen` on the server, add the public key under the repo's
> *Settings → Deploy keys*), and clone via SSH (`git@github.com:...`).

### Create the production `.env`

`.env` is **not** committed. Create it once on the server with real secrets:

```bash
cp .env.example .env
php artisan key:generate
nano .env          # set APP_URL, DB_*, MAIL_*, AWS_*, payment keys, etc.
```

### First install

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan storage:link
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

### Nginx site (point web root at `public/`)

`/etc/nginx/sites-available/app`:

```nginx
server {
    listen 80;
    server_name your-domain.com;      # or the EC2 public IP
    root /var/www/app/public;

    index index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/app /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

### Allow the deploy script to reload PHP-FPM without a password

`deploy.sh` runs `sudo systemctl reload php8.3-fpm` to clear OPcache. Give the
deploy user passwordless sudo for **only** that command:

```bash
echo "$USER ALL=(ALL) NOPASSWD: /bin/systemctl reload php8.3-fpm" | \
  sudo tee /etc/sudoers.d/deploy-php-fpm
```

---

## 2. AWS Security Group

Open these inbound ports on the instance's security group:

| Port | Source          | Purpose                        |
|------|-----------------|--------------------------------|
| 22   | Your IP / GitHub | SSH (deploy)                  |
| 80   | 0.0.0.0/0       | HTTP                           |
| 443  | 0.0.0.0/0       | HTTPS (after you add TLS)      |

> GitHub-hosted runners use a **wide, changing IP range**. Easiest options:
> allow SSH from anywhere (`0.0.0.0/0`) but require key-only auth (no
> passwords), or use a self-hosted runner / AWS SSM. For production, prefer a
> bastion or SSM over opening 22 to the world.

---

## 3. GitHub repository secrets

In GitHub: **Settings → Secrets and variables → Actions → New repository secret**.
Add these five:

| Secret name     | Value                                                                 |
|-----------------|-----------------------------------------------------------------------|
| `EC2_HOST`      | Public IP or DNS of the instance, e.g. `13.234.56.78`                 |
| `EC2_USER`      | SSH user, e.g. `ubuntu` (or `ec2-user` on Amazon Linux)              |
| `EC2_SSH_KEY`   | The **private** SSH key (full contents, incl. BEGIN/END lines)       |
| `EC2_PORT`      | SSH port, usually `22`                                                |
| `EC2_APP_PATH`  | Absolute path to the app on the server, e.g. `/var/www/app`          |

### Generating the SSH key for `EC2_SSH_KEY`

On your machine (or reuse the instance's `.pem`):

```bash
ssh-keygen -t ed25519 -C "github-deploy" -f github_deploy_key
# Append the PUBLIC key to the server's authorized_keys:
ssh-copy-id -i github_deploy_key.pub ubuntu@<EC2_HOST>
# Paste the PRIVATE key file contents into the EC2_SSH_KEY secret:
cat github_deploy_key
```

---

## 4. How a deploy runs

1. You merge a PR (or push) to `main`.
2. `deploy.yml` runs the **test** job (PHP 8.3, Pint, `npm run build`, Pest).
3. If green, the **deploy** job SSHes in, does `git reset --hard origin/main`,
   then runs `deploy.sh`.
4. The app goes into maintenance mode, dependencies + assets rebuild, migrations
   run, caches rebuild, queue workers + PHP-FPM restart, app comes back up.

You can also trigger a deploy manually: **Actions → Deploy to AWS EC2 → Run workflow**.

---

## 5. Recommended next steps

- **HTTPS**: `sudo apt install certbot python3-certbot-nginx && sudo certbot --nginx`
- **Queue worker as a service**: create a `systemd` unit or Supervisor program
  running `php artisan queue:work`; `deploy.sh` already calls `queue:restart`.
- **Scheduler**: add `* * * * * cd /var/www/app && php artisan schedule:run >> /dev/null 2>&1`
  to the `www-data` crontab.
- **Zero-downtime**: for atomic releases, switch to a symlinked
  `releases/` + `current` layout (e.g. Deployer / Envoyer) later on.

---

## 6. Troubleshooting

| Symptom | Fix |
|---------|-----|
| `Permission denied (publickey)` in deploy | Public key not in server `~/.ssh/authorized_keys`, or wrong `EC2_USER`. |
| `sudo: a password is required` | Add the sudoers rule in step 1 (PHP-FPM reload). |
| 500 error after deploy | `tail -f storage/logs/laravel.log`; check `.env` and `storage`/`bootstrap/cache` permissions. |
| Old code still served | OPcache not cleared — confirm the `php-fpm reload` line ran. |
| `git reset` fails | Uncommitted changes on the server; the deploy user must own the repo files. |

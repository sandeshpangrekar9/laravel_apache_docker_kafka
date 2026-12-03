# Laravel 12 + Docker (PHP 8.4 / Apache / MySQL 8 / phpMyAdmin)

A Docker-based development environment for a **Laravel 12** application, running on **PHP 8.4 with Apache**, **MySQL 8.0** and **phpMyAdmin**.

---

## Table of Contents

1. [Tech Stack](#1-tech-stack)
2. [Project Structure](#2-project-structure)
3. [Prerequisites](#3-prerequisites)
4. [Services, Ports and Credentials](#4-services-ports-and-credentials)
5. [Quick Start (clone and run)](#5-quick-start-clone-and-run)
6. [Building This Setup From Scratch](#6-building-this-setup-from-scratch)
7. [Configuration Files Explained](#7-configuration-files-explained)
8. [Environment Variables (.env)](#8-environment-variables-env)
9. [Daily Docker Commands](#9-daily-docker-commands)
10. [Laravel Artisan Commands](#10-laravel-artisan-commands)
11. [Composer and NPM Commands](#11-composer-and-npm-commands)
12. [Database Commands](#12-database-commands)
13. [Testing](#13-testing)
14. [Permissions](#14-permissions)
15. [Troubleshooting](#15-troubleshooting)
16. [Production Notes](#16-production-notes)

---

## 1. Tech Stack

| Component    | Version / Image          |
|--------------|--------------------------|
| Laravel      | 12.x                     |
| PHP          | 8.4 (`php:8.4-apache`)   |
| Web server   | Apache 2 (`mod_rewrite` enabled) |
| Database     | MySQL 8.0 (`mysql:8.0`)  |
| DB admin UI  | phpMyAdmin (`phpmyadmin/phpmyadmin`) |
| Composer     | 2.x (copied from `composer:2` image) |
| Frontend     | Vite (`vite.config.js`, `package.json`) |
| Kafka        | Confluent Kafka 7.7.1 (KRaft, no ZooKeeper) |
| Kafka UI     | Kafka UI (provectuslabs) |
| PHP Kafka    | mateusjunges/laravel-kafka + php-rdkafka 6.0 |

**PHP extensions installed:** `pdo_mysql`, `mysqli`, `mbstring`, `bcmath`, `exif`, `pcntl`, `zip`, `intl`, `gd` (with FreeType and JPEG support).

---

## 2. Project Structure

```
laravel_apache_docker_kafka/            <- project root
├── app/
├── bootstrap/
├── config/
├── database/
├── docker/
│   ├── apache/
│   │   └── 000-default.conf      <- Apache virtual host (DocumentRoot = public/)
│   └── php/
│       ├── Dockerfile            <- PHP 8.4 + Apache + Composer image
│       └── php.ini               <- Custom PHP settings
├── public/
├── resources/
├── routes/
├── storage/
├── tests/
├── vendor/
├── .dockerignore
├── .editorconfig
├── .env
├── .env.example
├── .gitattributes
├── .gitignore
├── artisan
├── composer.json
├── composer.lock
├── docker-compose.yml            <- Defines php, mysql, phpmyadmin services
├── package.json
├── phpunit.xml
├── README.md
└── vite.config.js
```

---

## 3. Prerequisites

- **Docker** (Docker Desktop on Windows/macOS, or Docker Engine on Linux)
- **Docker Compose v2** (the `docker compose` command, bundled with recent Docker)
- **Git**
- Free ports on the host: **8000**, **8080**, **3306**
- *(Optional)* Node.js and npm on the host, if you want to build frontend assets (see [section 11](#11-composer-and-npm-commands))

Verify your installation:

```bash
docker --version
docker compose version
git --version
```

> **Windows users:** use Docker Desktop with the WSL 2 backend. Keep the project inside the WSL filesystem (e.g. `~/projects/...`) for much faster file performance.

---

## 4. Services, Ports and Credentials

| Service      | Container name             | Host port | URL / Connection                  |
|--------------|----------------------------|-----------|-----------------------------------|
| Laravel app (PHP + Apache) | `ladk_php_container`        | `8000`    | http://localhost:8000             |
| MySQL 8.0    | `ladk_mysql_container`      | `3306`    | `127.0.0.1:3306` (from host)      |
| phpMyAdmin   | `ladk_phpmyadmin_container` | `8080`    | http://localhost:8080             |
| Kafka broker | `ladk_kafka_container`     | `9092`    | `127.0.0.1:9092` (host) / `kafka:29092` (Docker) |
| Kafka UI     | `ladk_kafka_ui_container`  | `8081`    | http://localhost:8081             |

> `ladk` is short for **l**aravel **a**pache **d**ocker **k**afka.

### Database credentials (development only)

| Setting       | Value           |
|---------------|-----------------|
| Database      | `test_db`       |
| User          | `sandesh_mysql` |
| Password      | `Sandesh@123`   |
| Root password | `root`          |

**Host name depends on where you connect from:**

- From **inside Docker** (Laravel `.env`, phpMyAdmin): host is `mysql` (the service name)
- From **your machine** (MySQL Workbench, DBeaver, CLI): host is `127.0.0.1`, port `3306`

### phpMyAdmin login

Open http://localhost:8080. Because `PMA_ARBITRARY: 1` is set, the login page shows a **Server** field:

- Server: `mysql`
- Username: `sandesh_mysql` (or `root`)
- Password: `Sandesh@123` (or `root`)

---

## 5. Quick Start (clone and run)

Use this if the project already exists in a repository and you just want to run it.

```bash
# 1. Clone the repository
git clone <your-repository-url> laravel_apache_docker_kafka
cd laravel_apache_docker_kafka

# 2. Create the environment file
cp .env.example .env
```

Open `.env` and set the database section to match Docker:

```env
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=test_db
DB_USERNAME=sandesh_mysql
DB_PASSWORD=Sandesh@123
```

Also set `APP_URL=http://localhost:8000`.

```bash
# 3. Check that the resolved Docker configuration is valid
docker compose config

# 4. Build the image and start all containers in the background
docker compose up -d --build

# 5. Install PHP dependencies (vendor/ is not committed to git)
docker compose exec php composer install

# 6. Generate the application key
docker compose exec php php artisan key:generate

# 7. Fix permissions for writable folders
docker compose exec php chown -R www-data:www-data storage bootstrap/cache
docker compose exec php chmod -R 775 storage bootstrap/cache

# 8. Run database migrations
docker compose exec php php artisan migrate
```

Now open **http://localhost:8000**.

> **Note:** the MySQL container needs 10 to 30 seconds on first start to initialise. If `migrate` fails with *Connection refused*, wait a moment and run it again.

---

## 6. Building This Setup From Scratch

This is how the project was originally created. Follow it to recreate the environment on a new project.

### Step 1: Create the root folder

```bash
mkdir laravel_apache_docker_kafka
cd laravel_apache_docker_kafka
```

### Step 2: Create the Docker files

Create these four files and one more compose file inside the root folder:

```bash
mkdir -p docker/php docker/apache
touch docker/php/Dockerfile docker/php/php.ini docker/apache/000-default.conf
touch docker-compose.yml .dockerignore
```

Fill each file with the contents shown in [Section 7](#7-configuration-files-explained).

### Step 3: Build and start the containers

```bash
docker compose up -d --build
```

At this point Apache will show a 403/404 because there is no Laravel app yet. That is expected.

### Step 4: Install Laravel into a temporary subfolder

`composer create-project` refuses to install into a non-empty directory (the root already contains the Docker files), so Laravel 12 is installed into a temporary subfolder first:

```bash
docker compose exec php composer create-project laravel/laravel temp-laravel "12.*"
```

### Step 5: Move the Laravel files into the project root

Run this on the **host** (Linux, macOS or WSL / Git Bash). `dotglob` makes the `*` wildcard include hidden files like `.env`, `.gitignore`, `.editorconfig`.

```bash
shopt -s dotglob
mv temp-laravel/* .
rmdir temp-laravel
shopt -u dotglob
```

> If you hit a conflict for `.gitignore`, `.gitattributes` or `.dockerignore`, review which version you want to keep before overwriting. This project keeps its own `.dockerignore`.

### Step 6: Fix ownership (Linux/WSL only)

Files created inside the container are owned by `root`. Give them back to your user so you can edit them in your editor:

```bash
sudo chown -R $USER:$USER .
```

### Step 7: Configure `.env`

Update the database block (see [Section 8](#8-environment-variables-env)), then generate the key if `.env` has none:

```bash
docker compose exec php php artisan key:generate
```

### Step 8: Set storage permissions

```bash
docker compose exec php chown -R www-data:www-data storage bootstrap/cache
docker compose exec php chmod -R 775 storage bootstrap/cache
```

### Step 9: Run migrations

```bash
docker compose exec php php artisan migrate
```

Open http://localhost:8000 and the Laravel welcome page should appear.

---

## 7. Configuration Files Explained

### `docker/php/Dockerfile`

```dockerfile
# Start with PHP 8.4 and Apache already included.
FROM php:8.4-apache

# Install operating-system tools and PHP extensions used by Laravel.
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libzip-dev \
    libonig-dev \
    libicu-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mysqli \
        mbstring \
        bcmath \
        exif \
        pcntl \
        zip \
        intl \
        gd \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Copy Composer into this image from the official Composer image.
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Add custom PHP settings.
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini

# Copy the Apache configuration that serves Laravel from its public folder.
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf

# The project files are mounted into this folder by docker-compose.yml.
WORKDIR /var/www/html

# Apache listens on port 80 inside the container.
EXPOSE 80
```

What it does:

- Starts from the official PHP 8.4 + Apache image.
- Installs system libraries needed to compile the PHP extensions, plus `git` and `unzip` (required by Composer).
- Enables Apache `mod_rewrite` (required for Laravel's pretty URLs).
- Copies the Composer binary from the official Composer image.
- Applies the custom `php.ini` and Apache virtual host.

### `docker-compose.yml`

```yaml
# The .env file supplies the values used below.
services:
  php:
    build:
      context: .
      dockerfile: docker/php/Dockerfile

    container_name: ${PHP_CONTAINER_NAME:-ladk_php_container}

    # Share the project folder with /var/www/html in the container.
    volumes:
      - .:${PHP_WORKDIR:-/var/www/html}

    # Format: host_port:container_port
    ports:
      - "${PHP_HOST_PORT:-8000}:${APACHE_CONTAINER_PORT:-80}"

    restart: unless-stopped
    depends_on:
      - mysql
    networks:
      - app-network

  mysql:
    # Existing Laravel database variables are reused for MySQL.
    image: ${MYSQL_IMAGE:-mysql:8.0}
    container_name: ${MYSQL_CONTAINER_NAME:-ladk_mysql_container}
    restart: unless-stopped
    environment:
      MYSQL_ROOT_PASSWORD: ${MYSQL_ROOT_PASSWORD:-root}
      MYSQL_DATABASE: ${DB_DATABASE:-test_db}
      MYSQL_USER: ${DB_USERNAME:-sandesh_mysql}
      MYSQL_PASSWORD: ${DB_PASSWORD:-Sandesh@123}
    ports:
      - "${MYSQL_HOST_PORT:-3306}:${DB_PORT:-3306}"
    volumes:
      - mysql_data:/var/lib/mysql
    networks:
      - app-network

  phpmyadmin:
    image: ${PHPMYADMIN_IMAGE:-phpmyadmin/phpmyadmin}
    container_name: ${PHPMYADMIN_CONTAINER_NAME:-ladk_phpmyadmin_container}
    restart: unless-stopped
    environment:
      PMA_HOST: ${DB_HOST:-mysql}
      PMA_ARBITRARY: 1
    ports:
      - "${PHPMYADMIN_HOST_PORT:-8080}:80"
    depends_on:
      - mysql
    networks:
      - app-network

  kafka:
    image: ${KAFKA_IMAGE:-confluentinc/cp-kafka:7.7.1}
    container_name: ${KAFKA_CONTAINER_NAME:-ladk_kafka_container}
    restart: unless-stopped
    environment:
      KAFKA_NODE_ID: 1
      KAFKA_PROCESS_ROLES: broker,controller
      KAFKA_CONTROLLER_QUORUM_VOTERS: 1@kafka:29093
      KAFKA_LISTENERS: PLAINTEXT://0.0.0.0:29092,CONTROLLER://0.0.0.0:29093,PLAINTEXT_HOST://0.0.0.0:9092
      KAFKA_ADVERTISED_LISTENERS: PLAINTEXT://kafka:29092,PLAINTEXT_HOST://localhost:9092
      KAFKA_LISTENER_SECURITY_PROTOCOL_MAP: PLAINTEXT:PLAINTEXT,CONTROLLER:PLAINTEXT,PLAINTEXT_HOST:PLAINTEXT
      KAFKA_INTER_BROKER_LISTENER_NAME: PLAINTEXT
      KAFKA_CONTROLLER_LISTENER_NAMES: CONTROLLER
      KAFKA_OFFSETS_TOPIC_REPLICATION_FACTOR: 1
      KAFKA_TRANSACTION_STATE_LOG_REPLICATION_FACTOR: 1
      KAFKA_TRANSACTION_STATE_LOG_MIN_ISR: 1
      KAFKA_GROUP_INITIAL_REBALANCE_DELAY_MS: 0
      CLUSTER_ID: MkU3OEVBNTcwNTJENDM2Qk
    ports:
      - "${KAFKA_HOST_PORT:-9092}:9092"
    volumes:
      - kafka_data:/var/lib/kafka/data
    healthcheck:
      test: ["CMD-SHELL", "kafka-broker-api-versions --bootstrap-server localhost:29092 >/dev/null 2>&1"]
      interval: 10s
      timeout: 5s
      retries: 12
      start_period: 20s
    networks:
      - app-network

  kafka-ui:
    image: ${KAFKA_UI_IMAGE:-provectuslabs/kafka-ui:latest}
    container_name: ${KAFKA_UI_CONTAINER_NAME:-ladk_kafka_ui_container}
    restart: unless-stopped
    environment:
      KAFKA_CLUSTERS_0_NAME: local
      KAFKA_CLUSTERS_0_BOOTSTRAPSERVERS: kafka:29092
    ports:
      - "${KAFKA_UI_HOST_PORT:-8081}:8080"
    depends_on:
      kafka:
        condition: service_healthy
    networks:
      - app-network

# Keep MySQL data even after containers are removed.
volumes:
  mysql_data:
  kafka_data:

# Allow containers to communicate by service name.
networks:
  app-network:
    driver: bridge
```

Key points:

- The project root is **bind-mounted** to `/var/www/html`, so code changes on your machine appear instantly in the container (no rebuild needed).
- `mysql_data` and `kafka_data` are **named volumes**, so database and Kafka data survive container restarts and removal (they are only deleted with `docker compose down -v`).
- All three services share the `app-network` bridge network, which is why Laravel can reach MySQL by the hostname `mysql`.
- `MYSQL_DATABASE`, `MYSQL_USER` and `MYSQL_PASSWORD` are applied **only on the first initialisation** of the volume. They come from `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`. Changing them later has no effect unless you remove the volume.

### `docker/apache/000-default.conf`

```apache
<VirtualHost *:80>
    # Server administrator
    ServerAdmin webmaster@localhost

    # If you are using it for a core php project, you can change this to /var/www/html
    # If you are using it for laravel, make sure to set the DocumentRoot to /var/www/html/public
    DocumentRoot /var/www/html/public

    # Directory permissions and Laravel routing.
    # If you are using it for a core php project, you can change this to /var/www/html
    # If you are using it for laravel, make sure to set the DocumentRoot to /var/www/html/public
    <Directory /var/www/html/public>
        Options FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php
    </Directory>

    # Error and access logs
    ErrorLog ${APACHE_LOG_DIR}/error.log
    CustomLog ${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
```

- `DocumentRoot` points at Laravel's `public/` folder. This is essential for security: it keeps `.env`, `app/`, `vendor/` etc. out of the web root.
- `AllowOverride All` lets Laravel's `public/.htaccess` handle URL rewriting.
- For a plain PHP project, change both paths to `/var/www/html`.

### `docker/php/php.ini`

```ini
date.timezone = Asia/Kolkata

memory_limit = 256M
upload_max_filesize = 40M
post_max_size = 40M
max_execution_time = 120

display_errors = On
error_reporting = E_ALL
```

> `display_errors = On` is fine for development, but must be turned **Off** in production.

> **Important:** the Dockerfile copies `php.ini` into the image at build time. After editing `php.ini`, `000-default.conf` or the Dockerfile, rebuild: `docker compose up -d --build`.

### `.dockerignore`

```
.git
.env
.env.*
vendor/
node_modules/
```

Keeps the Docker build context small and prevents secrets and dependencies from being sent to the Docker daemon. Since the project folder is bind-mounted at runtime, `.env` and `vendor/` are still available to the running container.

---

## 8. Environment Variables (.env)

The most important Laravel and Docker values:

```env
APP_NAME=Laravel
APP_ENV=local
APP_KEY=                      # generated by: php artisan key:generate
APP_DEBUG=true
APP_URL=http://localhost:8000

# These existing Laravel variables are reused by Docker Compose and MySQL.
DB_CONNECTION=mysql
DB_HOST=mysql                 # Docker service name, not localhost
DB_PORT=3306
DB_DATABASE=test_db
DB_USERNAME=sandesh_mysql
DB_PASSWORD=Sandesh@123

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=database
MAIL_MAILER=log

# Docker-only settings
PHP_HOST_PORT=8000
APACHE_CONTAINER_PORT=80
PHP_WORKDIR=/var/www/html
PHP_CONTAINER_NAME=ladk_php_container
MYSQL_HOST_PORT=3306
MYSQL_CONTAINER_NAME=ladk_mysql_container
MYSQL_ROOT_PASSWORD=root
MYSQL_IMAGE=mysql:8.0
PHPMYADMIN_HOST_PORT=8080
PHPMYADMIN_CONTAINER_NAME=ladk_phpmyadmin_container
PHPMYADMIN_IMAGE=phpmyadmin/phpmyadmin
KAFKA_HOST_PORT=9092
KAFKA_CONTAINER_NAME=ladk_kafka_container
KAFKA_IMAGE=confluentinc/cp-kafka:7.7.1

# Kafka settings
KAFKA_BROKER=kafka:29092
KAFKA_BROKERS=kafka:29092
KAFKA_TOPIC=laravel-events
KAFKA_CONSUMER_GROUP_ID=laravel-consumer
KAFKA_SECURITY_PROTOCOL=PLAINTEXT
KAFKA_MECHANISMS=
KAFKA_USERNAME=
KAFKA_PASSWORD=
KAFKA_AUTO_COMMIT=true
KAFKA_OFFSET_RESET=earliest
KAFKA_PRODUCER_ASYNC=true
```

Things to remember:

- **`DB_HOST` must be `mysql`**, not `127.0.0.1` or `localhost`. Inside the PHP container, `localhost` refers to the container itself, not the MySQL container.
- Docker Compose reuses `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_HOST`, and `DB_PORT` instead of defining duplicate database variables.
- `APP_URL` should include the port (`:8000`) so generated links work.
- Docker-only variables in `.env` control container names, images, work folders, and host ports.
- Change host ports by updating `PHP_HOST_PORT`, `MYSQL_HOST_PORT`, or `PHPMYADMIN_HOST_PORT`, then recreate containers with `docker compose up -d --build`.
- `QUEUE_CONNECTION=database` requires the `jobs` table (created by the default migrations). To process queued jobs run `php artisan queue:work` (see [Section 10](#10-laravel-artisan-commands)).
- `MAIL_MAILER=log` writes emails to `storage/logs/laravel.log` instead of sending them.
- After changing Laravel `.env` values, clear cached config: `docker compose exec php php artisan config:clear`.
- **Never commit `.env`** to git. Commit `.env.example` only.
- Kafka is reachable from Laravel as `kafka:29092`. From a host application, use `127.0.0.1:9092`.
- `KAFKA_TOPIC` is the default topic used by `KafkaProducerService` and `KafkaConsumerCommand`.
- `KAFKA_CONSUMER_GROUP_ID` is the default consumer group.
- Set `KAFKA_AUTO_COMMIT=false` for manual offset commits and `KAFKA_OFFSET_RESET=earliest` to consume existing messages.
- Open Kafka UI at <http://localhost:8081> to inspect topics, partitions, groups and messages.

### Kafka usage

The project provides `App\Services\KafkaProducerService`, `App\Services\KafkaConsumerService`, and the `kafka:consume` Artisan command.

```bash
# Start consuming the default topic in the foreground
docker compose exec php php artisan kafka:consume

# Consume a specific topic/group and stop after one message
docker compose exec php php artisan kafka:consume --topic=laravel-events --group-id=laravel-consumer --max-messages=1

# Publish a test message with Tinker
docker compose exec php php artisan tinker --execute="app(App\\Services\\KafkaProducerService::class)->publish(['hello' => 'world']);"
```

The default Docker setup uses Confluent Kafka in KRaft mode. Kafka data is persisted in the `kafka_data` volume. Reset Kafka with:

```bash
docker compose down
docker volume rm laravel_apache_docker_kafka_kafka_data
docker compose up -d --build
```

---

## 9. Daily Docker Commands

Run all of these from the project root (where `docker-compose.yml` lives).

### Start, stop and rebuild

```bash
# Start containers in the background (builds the image if missing)
docker compose up -d

# Build (or rebuild) the image and start
docker compose up -d --build

# Rebuild the image from scratch without cache
docker compose build --no-cache

# Stop containers (keeps them and their data)
docker compose stop

# Start previously stopped containers
docker compose start

# Restart everything or a single service
docker compose restart
docker compose restart php

# Stop and remove containers and network (database volume is kept)
docker compose down

# Stop and remove containers, network AND volumes (DELETES THE DATABASE)
docker compose down -v
```

### Status and logs

```bash
# List running containers of this project
docker compose ps

# List all Docker containers on the machine
docker ps -a

# View logs of all services
docker compose logs

# Follow logs live
docker compose logs -f

# Logs of a single service
docker compose logs -f php
docker compose logs -f mysql

# Apache logs from inside the container
docker compose exec php tail -f /var/log/apache2/error.log
docker compose exec php tail -f /var/log/apache2/access.log

# Laravel application log
docker compose exec php tail -f storage/logs/laravel.log
```

### Shell access

```bash
# Open a bash shell inside the PHP/Apache container
docker compose exec php bash

# Open the MySQL client inside the MySQL container
docker compose exec mysql mysql -u sandesh_mysql -p test_db
# (password: Sandesh@123)

# MySQL shell as root
docker compose exec mysql mysql -u root -p
# (password: root)
```

Using container names directly also works:

```bash
docker exec -it ladk_php_container bash
docker exec -it ladk_mysql_container bash
```

### Cleaning up Docker

```bash
# Remove stopped containers, unused networks and dangling images
docker system prune

# List and remove volumes
docker volume ls
docker volume rm <volume_name>

# List images
docker images

# Remove an image
docker rmi <image_id>
```

---

## 10. Laravel Artisan Commands

Run Artisan **inside the PHP container**. Prefix every command with:

```bash
docker compose exec php php artisan <command>
```

> Tip: to avoid typing the long prefix, open a shell once with `docker compose exec php bash` and then use `php artisan ...` directly, or add an alias on your host:
> ```bash
> alias art='docker compose exec php php artisan'
> ```

### General

```bash
php artisan list                  # List all available commands
php artisan about                 # Show app, environment and driver info
php artisan --version             # Laravel version
php artisan key:generate          # Generate APP_KEY
php artisan serve                 # NOT needed here, Apache serves the app
php artisan tinker                # Interactive REPL
php artisan route:list            # List all routes
php artisan env                   # Show current environment
```

### Make (code generators)

```bash
php artisan make:controller UserController
php artisan make:controller PostController --resource
php artisan make:controller Api/PostController --api
php artisan make:model Post
php artisan make:model Post -mfsc        # + migration, factory, seeder, controller
php artisan make:model Post --all        # model with everything
php artisan make:migration create_posts_table
php artisan make:migration add_status_to_posts_table --table=posts
php artisan make:seeder PostSeeder
php artisan make:factory PostFactory
php artisan make:request StorePostRequest
php artisan make:middleware CheckAdmin
php artisan make:policy PostPolicy --model=Post
php artisan make:resource PostResource
php artisan make:rule Uppercase
php artisan make:job ProcessPodcast
php artisan make:event OrderShipped
php artisan make:listener SendShipmentNotification
php artisan make:mail WelcomeMail
php artisan make:notification InvoicePaid
php artisan make:command SendEmails
php artisan make:test PostTest
php artisan make:test PostTest --unit
```

### Cache and optimisation

```bash
php artisan optimize              # Cache config, routes, events, views
php artisan optimize:clear        # Clear all of the above
php artisan config:cache
php artisan config:clear
php artisan route:cache
php artisan route:clear
php artisan view:cache
php artisan view:clear
php artisan cache:clear
php artisan event:cache
php artisan event:clear
```

> If something "doesn't pick up" a change to `.env` or config, run `php artisan optimize:clear`.

### Storage

```bash
php artisan storage:link          # Link public/storage -> storage/app/public
```

### Queues

```bash
php artisan queue:table           # Create jobs table migration (already in a fresh Laravel app)
php artisan queue:work            # Process queued jobs (keep running)
php artisan queue:work --tries=3
php artisan queue:listen
php artisan queue:failed          # List failed jobs
php artisan queue:retry all       # Retry all failed jobs
php artisan queue:flush           # Delete all failed jobs
```

### Scheduler

```bash
php artisan schedule:list
php artisan schedule:run          # Needs a cron entry/loop to run every minute
php artisan schedule:work         # Run the scheduler locally in the foreground
```

### Maintenance mode

```bash
php artisan down
php artisan down --secret="my-secret-token"
php artisan up
```

---

## 11. Composer and NPM Commands

### Composer (runs inside the PHP container)

```bash
docker compose exec php composer install              # Install from composer.lock
docker compose exec php composer update                # Update dependencies
docker compose exec php composer require vendor/package
docker compose exec php composer require --dev vendor/package
docker compose exec php composer remove vendor/package
docker compose exec php composer dump-autoload
docker compose exec php composer show                  # List installed packages
docker compose exec php composer outdated
docker compose exec php composer validate
```

Common packages for Laravel 12:

```bash
docker compose exec php composer require laravel/breeze --dev
docker compose exec php php artisan breeze:install
docker compose exec php composer require laravel/sanctum
docker compose exec php composer require barryvdh/laravel-debugbar --dev
```

### NPM / Vite (frontend assets)

The `php:8.4-apache` image **does not include Node.js or npm**. The project contains `package.json` and `vite.config.js`, so you have two options:

**Option A: run Node on your host machine (simplest)**

```bash
npm install
npm run dev       # Vite dev server with hot reload
npm run build     # Production build into public/build
```

**Option B: run Node in a throw-away container (no local install)**

```bash
docker run --rm -it -v "$(pwd)":/app -w /app -p 5173:5173 node:22 npm install
docker run --rm -it -v "$(pwd)":/app -w /app -p 5173:5173 node:22 npm run dev -- --host
docker run --rm -it -v "$(pwd)":/app -w /app node:22 npm run build
```

> If the page loads without styling and you see an error like *"Vite manifest not found"*, run `npm install && npm run build` once (or keep `npm run dev` running).

**Option C: add Node.js to the Dockerfile** (permanent solution)

Add this before the `WORKDIR` line, then rebuild with `docker compose up -d --build`:

```dockerfile
RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y nodejs \
    && rm -rf /var/lib/apt/lists/*
```

For hot reload to work from a container you must also expose port `5173` in `docker-compose.yml` and run `npm run dev -- --host`.

---

## 12. Database Commands

### Migrations

```bash
docker compose exec php php artisan migrate                  # Run pending migrations
docker compose exec php php artisan migrate --force          # Run without prompt (production)
docker compose exec php php artisan migrate:status           # Show migration status
docker compose exec php php artisan migrate:rollback         # Undo the last batch
docker compose exec php php artisan migrate:rollback --step=2
docker compose exec php php artisan migrate:reset            # Roll back everything
docker compose exec php php artisan migrate:refresh          # Reset and re-run
docker compose exec php php artisan migrate:fresh            # Drop all tables and re-run
docker compose exec php php artisan migrate:fresh --seed     # Fresh + seed
```

### Seeding

```bash
docker compose exec php php artisan db:seed
docker compose exec php php artisan db:seed --class=PostSeeder
```

### Inspecting

```bash
docker compose exec php php artisan db:show                  # Database overview
docker compose exec php php artisan db:table users           # Show a table's structure
docker compose exec php php artisan db:monitor
```

### Backup and restore (MySQL)

```bash
# Backup
docker compose exec mysql mysqldump -u root -proot test_db > backup.sql

# Restore
docker compose exec -T mysql mysql -u root -proot test_db < backup.sql
```

### Resetting the database completely

This deletes **all** data, because it removes the `mysql_data` volume:

```bash
docker compose down -v
docker compose up -d
docker compose exec php php artisan migrate
```

### Connecting from a desktop client (DBeaver, TablePlus, Workbench)

| Field    | Value           |
|----------|-----------------|
| Host     | `127.0.0.1`     |
| Port     | `3306`          |
| User     | `sandesh_mysql` |
| Password | `Sandesh@123`   |
| Database | `test_db`       |

---

## 13. Testing

```bash
docker compose exec php php artisan test
docker compose exec php php artisan test --filter=PostTest
docker compose exec php php artisan test --parallel
docker compose exec php php artisan test --coverage      # requires Xdebug/PCOV

# Using PHPUnit directly
docker compose exec php ./vendor/bin/phpunit
```

By default, `phpunit.xml` in a fresh Laravel app uses an in-memory SQLite database for tests. This image does not install `pdo_sqlite` explicitly, but the official PHP image ships with it enabled, so tests should run out of the box. If you prefer testing against MySQL, create a separate database (e.g. `test_db_testing`) and update the `DB_*` values in `phpunit.xml`.

### Code style (Laravel Pint)

```bash
docker compose exec php ./vendor/bin/pint
docker compose exec php ./vendor/bin/pint --test        # check only
```

---

## 14. Permissions

Laravel must be able to write to `storage/` and `bootstrap/cache/`. Apache runs as the `www-data` user inside the container.

```bash
docker compose exec php chown -R www-data:www-data storage bootstrap/cache
docker compose exec php chmod -R 775 storage bootstrap/cache
```

If you also want to edit files from the host without `sudo`, on Linux/WSL:

```bash
sudo chown -R $USER:$USER .
sudo chmod -R 775 storage bootstrap/cache
sudo chgrp -R www-data storage bootstrap/cache      # may need adding your user to www-data group
```

> On Windows and macOS (Docker Desktop), ownership is handled automatically in most cases, so permission errors are rare.

---

## 15. Troubleshooting

### Page shows 403 Forbidden or "Index of /"
- Confirm `DocumentRoot /var/www/html/public` in `docker/apache/000-default.conf`.
- Make sure Laravel files are in the **project root** (not inside `temp-laravel/`).
- Rebuild and restart: `docker compose up -d --build`.

### 404 on every route except `/`
- `mod_rewrite` must be enabled (done in the Dockerfile via `a2enmod rewrite`).
- `AllowOverride All` must be set, and `public/.htaccess` must exist.

### `SQLSTATE[HY000] [2002] Connection refused` or `getaddrinfo failed`
- `DB_HOST` in `.env` must be `mysql`.
- MySQL may still be starting. Check: `docker compose logs mysql`, wait for *"ready for connections"*.
- Clear cached config: `docker compose exec php php artisan config:clear`.

### `SQLSTATE[HY000] [1045] Access denied for user`
- The DB user/password in `.env` must match `docker-compose.yml`.
- The MySQL credentials are only applied the first time the volume is created. If you changed them later, either update the user manually via root, or recreate the volume:
  ```bash
  docker compose down -v
  docker compose up -d
  ```

### `SQLSTATE[HY000] [1049] Unknown database`
- Make sure `DB_DATABASE=test_db`, or create the database via phpMyAdmin / MySQL client.

### `The stream or file "storage/logs/laravel.log" could not be opened` / Permission denied
- See [Section 14](#14-permissions).

### `No application encryption key has been specified`
```bash
docker compose exec php php artisan key:generate
docker compose exec php php artisan config:clear
```

### `Vite manifest not found at: public/build/manifest.json`
- Run `npm install && npm run build` (see [Section 11](#11-composer-and-npm-commands)).

### `Class "..." not found` after pulling or adding a package
```bash
docker compose exec php composer install
docker compose exec php composer dump-autoload
```

### Apache warning: "Could not reliably determine the server's fully qualified domain name"
- Harmless. To silence it, add `ServerName localhost` to `000-default.conf` and rebuild.

### Port already in use (`bind: address already in use`)
- Something else is using 8000, 8080 or 3306 (often a local MySQL on 3306).
- Stop the other service, or change `PHP_HOST_PORT`, `MYSQL_HOST_PORT`, or `PHPMYADMIN_HOST_PORT` in `.env`, for example `PHP_HOST_PORT=8001` or `MYSQL_HOST_PORT=3307`.
- Recreate the containers after changing `.env`: `docker compose up -d --force-recreate`.

### Changes to `php.ini` or Apache config are not applied
- Those files are copied into the image during build. Rebuild: `docker compose up -d --build`.

### Slow performance on Windows/macOS
- Keep the project inside the WSL 2 filesystem (Windows) and avoid mounting from `/mnt/c/...`.

### Starting over completely
```bash
docker compose down -v --rmi local
docker compose up -d --build
```

---

## 16. Production Notes

This setup is intended for **local development**. Before deploying, change at least the following:

- Set `APP_ENV=production` and `APP_DEBUG=false` in `.env`.
- Use strong, unique passwords for MySQL (`MYSQL_ROOT_PASSWORD`, `DB_PASSWORD`) and keep them out of version control (use environment variables or Docker secrets).
- Set `display_errors = Off` in `php.ini`.
- Remove the MySQL host port by removing or disabling `MYSQL_HOST_PORT` from the `ports` configuration so MySQL is not exposed publicly.
- Remove the `phpmyadmin` service, or put it behind authentication/VPN.
- Remove `PMA_ARBITRARY: 1`.
- Do not bind-mount the source code. Instead `COPY` the code into the image and run `composer install --no-dev --optimize-autoloader`.
- Run `php artisan optimize` and `npm run build`.
- Use HTTPS (reverse proxy such as Nginx, Traefik or Caddy, or a load balancer).

---

## Quick Reference Cheat Sheet

```bash
# Start / stop
docker compose up -d --build
docker compose down

# Shell into app container
docker compose exec php bash

# First-time Laravel setup
docker compose exec php composer install
docker compose exec php php artisan key:generate
docker compose exec php php artisan migrate

# Everyday
docker compose exec php php artisan migrate
docker compose exec php php artisan optimize:clear
docker compose exec php php artisan route:list
docker compose logs -f php

# URLs
# App:        http://localhost:8000
# phpMyAdmin: http://localhost:8080
# MySQL:      127.0.0.1:3306
# Kafka UI:   http://localhost:8081
```

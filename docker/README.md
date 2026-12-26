# Chyrp in Docker

[Chyrp](https://github.com/chyrp/chyrp) is a blogging engine designed to be lightweight while retaining functionality. Its Feathers let one blog hold text, photos, quotes, links, audio, video and files, and its modules add comments, tags, categories, likes and more. It runs on MySQL, MariaDB, PostgreSQL or SQLite.

This folder builds the image. It isn't on a registry yet; build it first:

    docker build -t chyrp docker/apache
    docker build -t chyrp:fpm docker/fpm

## Variants

- **`apache`** (also `chyrp`, `chyrp:latest`): Apache with mod_php. One container serves the whole site, clean URLs included. Start here.
- **`fpm`**: PHP-FPM on port 9000, for running behind nginx or another web server of your own. That server needs the site's files too: share the volume with it, as in [`examples/fpm-nginx`](examples/fpm-nginx).

Both use the official `php` image on Debian, with PHP 8.6 and the extensions Chyrp needs for every database it supports.

## Start a site

With SQLite, no database server is needed:

    docker run -d --name blog -p 8080:80 \
        -e CHYRP_URL=http://localhost:8080 \
        -e CHYRP_DB_TYPE=sqlite \
        -e CHYRP_ADMIN_USER=admin \
        -e CHYRP_ADMIN_EMAIL=you@example.com \
        -e CHYRP_ADMIN_PASSWORD=a-long-password \
        -v chyrp:/var/www/html -v chyrp-db:/var/www/db \
        chyrp

Open http://localhost:8080 and log in at `/?action=login`.

The [`examples`](examples) folder has a `compose.yaml` for each database:

| Example | Database |
|---|---|
| [`mariadb`](examples/mariadb/compose.yaml) | MariaDB 11.8 |
| [`mysql`](examples/mysql/compose.yaml) | MySQL 8.4 |
| [`postgres`](examples/postgres/compose.yaml) | PostgreSQL 19, with the passwords as Docker secrets |
| [`sqlite`](examples/sqlite/compose.yaml) | SQLite |
| [`fpm-nginx`](examples/fpm-nginx/compose.yaml) | SQLite, with the `fpm` variant behind nginx |

    cd docker/examples/mariadb
    CHYRP_ADMIN_PASSWORD=a-long-password docker compose up -d

## Installing

When `CHYRP_DB_TYPE` is set, the container installs Chyrp on its first start, without the browser: it waits for the database server, creates the tables and the first administrator. Without it, open `/install.php` and fill in the form as usual; the database server's host is the name of its service, such as `db`.

Either way, the container deletes `install.php` once the site is installed; after the browser step, on its next start.

| Variable | Meaning | Default |
|---|---|---|
| `CHYRP_URL` | The site's address, as visitors see it, without a path: `https://blog.example.com`. Required. | |
| `CHYRP_DB_TYPE` | `mariadb`, `mysql`, `pgsql` (or `postgres`) or `sqlite`. Turns the installation on start on. | |
| `CHYRP_DB_HOST` | The database server, on its standard port. Not for SQLite. | |
| `CHYRP_DB_NAME` | The database; for SQLite, the path of its file. | `chyrp`; `/var/www/db/chyrp.db` for SQLite |
| `CHYRP_DB_USER` | The database user. Not for SQLite. | `chyrp` |
| `CHYRP_DB_PASSWORD` | Its password. Not for SQLite. | |
| `CHYRP_DB_PREFIX` | A prefix for Chyrp's table names, for a database shared with other software. | none |
| `CHYRP_DB_WAIT` | How many seconds to wait for the database server. | `60` |
| `CHYRP_SITE_NAME` | The site's name. | `Chyrp` |
| `CHYRP_SITE_DESCRIPTION` | Its description. | none |
| `CHYRP_TIMEZONE` | Its time zone, such as `Europe/Berlin`. | `TZ`, or `UTC` |
| `CHYRP_ADMIN_USER` | The first administrator's username. Required. | |
| `CHYRP_ADMIN_EMAIL` | Their e-mail address. Required. | |
| `CHYRP_ADMIN_PASSWORD` | Their password. Required. | |

These are only read when the site is installed; afterwards Chyrp keeps its settings in `includes/config.yaml.php` and in the database, and the admin changes them.

`CHYRP_DB_PASSWORD` and `CHYRP_ADMIN_PASSWORD` can be read from a file instead, for [Docker secrets](https://docs.docker.com/compose/how-tos/use-secrets/): set `CHYRP_DB_PASSWORD_FILE` or `CHYRP_ADMIN_PASSWORD_FILE` to its path.

## Where the data is

- **`/var/www/html`**: the site. On the first start the container copies Chyrp into it, and the configuration, uploads, caches and any modules, feathers and themes you add stay there. Keep it on a volume.
- **`/var/www/db`**: the SQLite database, when you use SQLite. Keep it on its own volume, outside the web root.

With a database server, its own volume holds the content. Back up both.

## Upgrading

Pull or build the newer image and recreate the container:

    docker compose pull && docker compose up -d

On start, the container sees that the site's files are older than the image's. It replaces Chyrp's own files with the new ones, deletes the files the new version no longer has, and runs the upgrader (`upgrade.php`) without the browser. The configuration, uploads and the modules, feathers and themes you added stay as they are; the bundled ones are replaced, so copy a bundled theme under a new name before changing it. The results are in the container's log. If the upgrader fails, the container stops, and it runs the upgrader again on its next start.

Read the [changelog](https://github.com/chyrp/chyrp/blob/main/CHANGELOG.md) first: some releases ask for extra steps. To run the upgrader yourself, set `CHYRP_AUTO_UPGRADE=false` and run it when you're ready:

    docker compose exec -u www-data chyrp chyrp-upgrade

An image older than the site doesn't start, so a site is never downgraded by accident.

## Behind a proxy, with HTTPS

Put the container behind a proxy that holds the certificate (Caddy, Traefik, nginx) and set `CHYRP_URL` to the `https://` address. The `apache` variant takes the visitor's address from `X-Forwarded-For` when the request comes from a private network, so comments and logs show it instead of the proxy's.

## PHP settings

| Variable | Default |
|---|---|
| `PHP_MEMORY_LIMIT` | `256M` |
| `PHP_UPLOAD_LIMIT` | `64M`, the largest upload |

For anything else, mount an `.ini` file into `/usr/local/etc/php/conf.d/`.

## Running as another user

The container starts as root, copies the files as `www-data` and runs Apache's or PHP-FPM's workers as `www-data`. To run it entirely as another user, pass `--user` (`user:` in Compose), such as `--user www-data` or `--user 1000:1000`; the volume must then belong to that user.

## Modules, feathers and themes

Copy them into the volume, into `modules/`, `feathers/` or `themes/`, then enable them in the admin under Extend. They stay through upgrades. A module with an `upgrades.php` has it run by the upgrader when it is enabled.

The EmailBlog module needs PHP's `imap` extension, which PHP no longer ships; it isn't in the image.

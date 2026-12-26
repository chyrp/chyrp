# Chyrp in Docker

[Chyrp](https://github.com/chyrp/chyrp) is a blogging engine designed to be lightweight while retaining functionality. Its Feathers let one blog hold text, photos, quotes, links, audio, video and files, and its modules add comments, tags, categories, likes and more. It runs on MySQL, MariaDB, PostgreSQL or SQLite.

The image is `chyrp/chyrp` on Docker Hub and `ghcr.io/chyrp/chyrp` on GitHub, for amd64 and arm64.

## Tags

- **`latest`**, **`apache`**, and the version, such as `2`, `2.23` or `2.23.0` (each also with `-apache`): Apache with mod_php. One container serves the whole site, clean URLs included. Start here.
- **`fpm`**, and the version, such as `2-fpm`, `2.23-fpm` or `2.23.0-fpm`: PHP-FPM on port 9000, for running behind nginx or another web server of your own. That server needs the site's files too: share the volume with it, as in [the `fpm-nginx` example](https://github.com/chyrp/chyrp/tree/main/docker/examples/fpm-nginx).

`2` and `2.23` follow the newest release of that line; `2.23.0` stays on that release. Both variants use the official `php` image on Debian, with PHP 8.6 and the extensions Chyrp needs for every database it supports.

## Start a site

With SQLite, no database server is needed:

    docker run -d --name blog -p 8080:80 \
        -e CHYRP_SITE_URL=http://localhost:8080 \
        -e CHYRP_DB_ADAPTER=sqlite \
        -e CHYRP_ADMIN_EMAIL=you@example.com \
        -e CHYRP_ADMIN_PASSWORD=generate \
        -v chyrp:/var/www/html -v chyrp-db:/var/www/db \
        chyrp/chyrp

`generate` makes a password for the first administrator, `admin`, and prints it once in the container's log (`docker logs blog`). Open http://localhost:8080 and log in at `/?action=login`.

The [`examples`](https://github.com/chyrp/chyrp/tree/main/docker/examples) folder has a `compose.yaml` for each database:

| Example | Database |
|---|---|
| [`mariadb`](https://github.com/chyrp/chyrp/tree/main/docker/examples/mariadb/compose.yaml) | MariaDB 11.8 |
| [`mysql`](https://github.com/chyrp/chyrp/tree/main/docker/examples/mysql/compose.yaml) | MySQL 8.4 |
| [`postgres`](https://github.com/chyrp/chyrp/tree/main/docker/examples/postgres/compose.yaml) | PostgreSQL 19, with the passwords as Docker secrets |
| [`sqlite`](https://github.com/chyrp/chyrp/tree/main/docker/examples/sqlite/compose.yaml) | SQLite |
| [`fpm-nginx`](https://github.com/chyrp/chyrp/tree/main/docker/examples/fpm-nginx/compose.yaml) | SQLite, with the `fpm` variant behind nginx |

Save one as `compose.yaml` in a folder of its own, and in that folder:

    CHYRP_ADMIN_PASSWORD=a-long-password docker compose up -d

## Installing

When `CHYRP_DB_ADAPTER` is set, the container installs Chyrp on its first start, without the browser: `chyrp-install` waits for the database server, then runs Chyrp's command line installer, `php install.php`, as the web server's user. It creates the tables and the first administrator. Without `CHYRP_DB_ADAPTER`, open `/install.php` and fill in the form as usual; the database server's host is the name of its service, such as `db`.

Either way, the container deletes `install.php` once the site is installed; after the browser step, on its next start.

The variables are the installer's own: each option of `php install.php --help` as `CHYRP_` and its name in capitals.

| Variable | Meaning | Default |
|---|---|---|
| `CHYRP_SITE_URL` | The site's address, as visitors see it, without a path: `https://blog.example.com`. Required. | |
| `CHYRP_DB_ADAPTER` | `mariadb`, `mysql`, `pgsql` or `sqlite`. Turns the installation on start on. | |
| `CHYRP_DB_HOST` | The database server. Not for SQLite. | `localhost` |
| `CHYRP_DB_PORT` | Its port. | the database's usual port |
| `CHYRP_DB_NAME` | The database; for SQLite, the path of its file. Required, except for SQLite. | `/var/www/db/chyrp.db` for SQLite |
| `CHYRP_DB_USER` | The database user. Not for SQLite. | |
| `CHYRP_DB_PASSWORD` | Its password. Not for SQLite. | |
| `CHYRP_DB_PREFIX` | A prefix for Chyrp's table names, for a database shared with other software. | none |
| `CHYRP_SITE_NAME` | The site's name. | `My Awesome Site` |
| `CHYRP_SITE_DESCRIPTION` | Its description. | none |
| `CHYRP_SITE_EMAIL` | The site's e-mail address. | `CHYRP_ADMIN_EMAIL` |
| `CHYRP_TIMEZONE` | Its time zone, such as `Europe/Berlin`. | `TZ`, or `UTC` |
| `CHYRP_ADMIN_LOGIN` | The first administrator's username. | `admin` |
| `CHYRP_ADMIN_EMAIL` | Their e-mail address. Required, unless `CHYRP_SITE_EMAIL` is set. | `CHYRP_SITE_EMAIL` |
| `CHYRP_ADMIN_PASSWORD` | Their password, or `generate` to make one that is printed once in the log. Required. | |
| `CHYRP_DB_WAIT` | How many seconds `chyrp-install` waits for the database server. Only the image reads it. | `60` |

These are only read when the site is installed; afterwards Chyrp keeps its settings in `includes/config.yaml.php` and in the database, and the admin changes them. On later starts the container sees the configuration and doesn't run the installer again.

`CHYRP_DB_PASSWORD` and `CHYRP_ADMIN_PASSWORD` can be read from a file instead, for [Docker secrets](https://docs.docker.com/compose/how-tos/use-secrets/): set `CHYRP_DB_PASSWORD_FILE` or `CHYRP_ADMIN_PASSWORD_FILE` to its path. The container reads the file as root, so it may be readable by root only.

If the installer stops, so does the container, with the installer's exit status: 2 for a missing or wrong variable, 4 when PHP or the folder doesn't meet the requirements, 5 when the database server can't be reached, 1 when the install stopped part way. The reason is in the log. The next start tries again.

To install by hand instead, leave `CHYRP_DB_ADAPTER` out and run `chyrp-install` with the installer's options:

    docker exec blog chyrp-install --db-adapter=sqlite --site-url=http://localhost:8080 \
        --admin-email=you@example.com --admin-password=generate

## Where the data is

- **`/var/www/html`**: the site. On the first start the container copies Chyrp into it, and the configuration, uploads, caches and any modules, feathers and themes you add stay there. Keep it on a volume.
- **`/var/www/db`**: the SQLite database, when you use SQLite. Keep it on its own volume, outside the web root.

With a database server, its own volume holds the content. Back up both.

## Upgrading

Pull the newer image and recreate the container:

    docker compose pull && docker compose up -d

On start, the container sees that the site's files are older than the image's. It replaces Chyrp's own files with the new ones, deletes the files the new version no longer has, and runs `chyrp-upgrade`: Chyrp's command line upgrader, `php upgrade.php`, as the web server's user. It runs the same tasks as `upgrade.php` in the browser, those of the enabled modules and feathers included. The configuration, uploads and the modules, feathers and themes you added stay as they are; the bundled ones are replaced, so copy a bundled theme under a new name before changing it. The results are in the container's log. If the upgrader fails, the container stops, and it runs the upgrader again on its next start.

Read the [changelog](https://github.com/chyrp/chyrp/blob/main/CHANGELOG.md) first: some releases ask for extra steps. To run the upgrader yourself, set `CHYRP_AUTO_UPGRADE=false` and run it when you're ready:

    docker compose exec chyrp chyrp-upgrade

An image older than the site doesn't start, so a site is never downgraded by accident.

## Behind a proxy, with HTTPS

Put the container behind a proxy that holds the certificate (Caddy, Traefik, nginx) and set `CHYRP_SITE_URL` to the `https://` address. The `apache` variant takes the visitor's address from `X-Forwarded-For` when the request comes from a private network, so comments and logs show it instead of the proxy's.

## PHP settings

| Variable | Default |
|---|---|
| `PHP_MEMORY_LIMIT` | `256M` |
| `PHP_UPLOAD_LIMIT` | `64M`, the largest upload |

For anything else, mount an `.ini` file into `/usr/local/etc/php/conf.d/`.

## Running as another user

The container starts as root, copies the files as `www-data`, runs the installer and the upgrader as `www-data`, and runs Apache's or PHP-FPM's workers as `www-data`. To run it entirely as another user, pass `--user` (`user:` in Compose), such as `--user www-data` or `--user 1000:1000`; the volume must then belong to that user.

## Modules, feathers and themes

Copy them into the volume, into `modules/`, `feathers/` or `themes/`, then enable them in the admin under Extend. They stay through upgrades. A module with an `upgrades.php` has it run by the upgrader when it is enabled.

The EmailBlog module needs PHP's `imap` extension, which PHP no longer ships; it isn't in the image.

## Building the image

The Dockerfiles are in [`docker/`](https://github.com/chyrp/chyrp/tree/main/docker) in Chyrp's repository. From a clone:

    docker/build.sh

That builds `chyrp/chyrp` and `chyrp/chyrp:fpm` from the release the Dockerfiles name, in place of the ones from Docker Hub. `docker/build.sh --checkout` builds them from your checkout instead, with the files a release would have, to try code that isn't released yet. `docker/test.sh` smoke-tests an example with them.

## Questions and problems

Report them in [Chyrp's issues](https://github.com/chyrp/chyrp/issues).

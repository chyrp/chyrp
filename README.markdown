Chyrp
=====

Chyrp is a blogging engine designed to be lightweight while retaining functionality. It runs on PHP with MySQL, MariaDB, PostgreSQL or SQLite, has a clean standard theme and a robust module engine, and you can personalize and modify it any way you want.

All of your content is powered by a unique Feathers system that lets Chyrp be whatever you want it to be. You can post anything and everything, or just stick to the default Text feather and run a regular blog. Chyrp blurs the line between a blog and a tumblelog.

What's new in each release is in the [changelog](CHANGELOG.md).

Requirements
============

* **PHP 8.3 or newer.** Chyrp is tested on PHP 8.6.
  * The extension for your database: MySQLi for MySQL/MariaDB, PDO with `pdo_pgsql` for PostgreSQL, or PDO with `pdo_sqlite` for SQLite.
  * The GD extension, for photo thumbnails.
* **A database:** MySQL or MariaDB, PostgreSQL, or SQLite 3. Every change is tested on MariaDB 11.8 (in its default SQL mode and in a strict one like MySQL 8's), MySQL 8.4, PostgreSQL 19 and SQLite. On MySQL and MariaDB, Chyrp stores text as utf8mb4, so emoji and other 4-byte characters work.
* **A web server** such as Apache or nginx. For clean URLs (`/2026/12/12/my-post/` instead of `/?action=view&url=my-post`):
  * **Apache:** enable `mod_rewrite`; the installer writes the `.htaccess` file for you.
  * **nginx:** send unknown paths to `index.php`:

        location / {
            try_files $uri $uri/ /index.php?$args;
        }

    nginx doesn't read `uploads/.htaccess`, so add its rules to the server block too. Use `/blog/uploads/` instead if Chyrp is in a `/blog/` subfolder; the block takes precedence over the location that runs PHP wherever you put it:

        location ^~ /uploads/ {
            add_header X-Content-Type-Options "nosniff" always;
            location ~* \.(php\d*|pht|phtm|phtml|phar|phps|pgif|shtml|shtm|stm|cgi|fcgi|pl|py|rb|sh|asp|aspx|jsp)(\.|$) {
                deny all;
            }
        }

Internet Explorer isn't supported.

Installation
============

1. Download the latest `chyrp-X.Y.Z.zip` (or `.tar.gz`) from the [releases page](https://github.com/chyrp/chyrp/releases). Each archive has a `.sha256` file you can use to check the download.
2. Create a database and a user that can access it. For SQLite, pick a folder outside the web root that the web server can write to; the installer creates the database file there, and SQLite keeps two more files next to it, ending in `-wal` and `-shm`.
3. Unzip Chyrp and upload its contents to your web server.
4. Make sure the web server can write to `includes/` (for the configuration file) and `uploads/` (for uploaded files).
5. Open `install.php` in your browser, for example `https://example.com/install.php`, and fill in the form.
6. Delete `install.php` once the installer says it's done.

With [Composer](https://getcomposer.org), steps 1 and 3 are one command on the server:

    composer create-project chyrp/chyrp blog

It puts the latest release into a new folder, `blog`. Make it your site's web root, or move its contents there, then go on with step 2.

The installer refuses to run on a site that's already installed. To start over on purpose, delete `includes/config.yaml.php` first and use an empty database.

## From the command line

`php install.php` installs Chyrp without a browser, with the same steps and the same result as the form. Run it in Chyrp's folder as the user the web server runs as, so that the web server can change the files it writes:

    sudo -u www-data php install.php \
        --db-adapter=mysql --db-host=localhost --db-name=chyrp --db-user=chyrp --db-password-file=/run/secrets/db \
        --site-url=https://example.com --site-name="My Blog" --admin-email=you@example.com --admin-password=generate

* `--db-adapter` is `mysql`, `mariadb`, `pgsql` or `sqlite`. For SQLite, `--db-name` is the path of the database file.
* `--admin-password=generate` makes a password and prints it once. No other password is ever printed.
* Every option can be an environment variable instead: `CHYRP_` and the option's name in capitals with underscores, such as `CHYRP_DB_HOST`. Options win over environment variables. The two passwords can also come from files, with `--db-password-file` and `--admin-password-file` or `CHYRP_DB_PASSWORD_FILE` and `CHYRP_ADMIN_PASSWORD_FILE`.
* `php install.php --help` lists every option and its default.

It exits with 0 when Chyrp is installed, 2 when an option is missing or wrong, 3 when Chyrp is already installed, 4 when PHP or the folder doesn't meet the requirements, 5 when the database can't be reached, and 1 when the install stopped part way. The reason is on stderr.

Upgrading
=========

Keeping Chyrp up to date keeps your blog safe. Read the upgrade notes in the [changelog](CHANGELOG.md) first; some releases need extra steps (for example, reCAPTCHA keys in 2.6).

1. Back up your database and your Chyrp folder.
2. Download the latest release from the [releases page](https://github.com/chyrp/chyrp/releases).
3. Copy your config files<sup>1</sup> and the `uploads/` folder somewhere safe, and your own `favicon.ico` if you have one.
4. Disable any modules and feathers that didn't come with Chyrp.
5. Replace your Chyrp files with the new ones, then put your config files back into `includes/` and your uploaded files back into `uploads/`, keeping the `uploads/.htaccess` that comes with the release. Put your own `favicon.ico` back too.
6. Open `upgrade.php` in your browser and run the upgrader. It asks for the `secure_hashkey` value from `includes/config.yaml.php`. A site from before Chyrp 1.1.3 has no key yet: the upgrader shows "Add a key first" and which line to add to the config file. Add it, then enter the same text.
7. Re-enable your modules and feathers, then run the upgrader again; it runs their upgrade tasks too.
8. Delete `install.php` again; it came back with the new files.

To run steps 6 and 7 from the command line, run `php upgrade.php` in Chyrp's folder as the user the web server runs as. It runs the same tasks as the browser, modules' and feathers' included, without asking for the key, and prints each result. It exits with 1 if a task failed, and running it again changes nothing that is done already.

<sup>1</sup> Depending on the version you're upgrading from, any of these in `includes/`: `config.yaml.php`, `database.yaml.php`, `config.yml.php`, `database.yml.php`, `config.php`, `database.php`.

Extensions
==========

Extensions add functionality to Chyrp. There are four kinds: *feathers* (post types), *modules* (features), *themes* and *localizations* (translations).

Chyrp comes with:

* **Feathers:** Text, Photo, Quote, Link, Video, Audio, Chat and File.
* **Modules:** Aggregator, Attachments, Cacher, Categorize, Comment System, EmailBlog, Likes, Markdown, Paging, Read More, reCAPTCHA, Sitemap, SmartyPants, Submission, Tagginator, Textilize, Theme Editor and WordPress Post Types Importer.
* **Theme:** Stardust+.

## Feathers

Feathers add new *post types*, which determine what kind of media you can post.

1. Download and unzip the feather, and upload it to the `feathers/` folder.
2. In the administration panel, go to *Extend* → *Feathers*.
3. Drag it from the Disabled pane to the Enabled pane.

You can now choose the feather on the *Write* tab.

## Modules

Modules add extra features.

1. Download and unzip the module, and upload it to the `modules/` folder.
2. In the administration panel, go to *Extend* and drag it from the Disabled pane to the Enabled pane.

Some modules conflict with each other because they do similar things; the Modules page marks them with red lines between them.

### Sitemap

The Sitemap module serves an XML sitemap for search engines at `/sitemap.xml`, or at `/?action=sitemap` if your site doesn't use clean URLs. It lists the site's address, your public posts and the public pages shown in the page list, and nothing a guest can't see. A site with more than 50,000 addresses gets a sitemap index that points to numbered files.

Chyrp doesn't ship a `robots.txt`. To tell search engines where the sitemap is, add a line such as `Sitemap: https://example.com/sitemap.xml` to your own, or submit the address in their webmaster tools.

Other modules can add or remove addresses with the `sitemap_urls` filter. It receives the list of entries, each an array with a `loc` (the full address, not escaped) and optionally a `lastmod` (a [W3C date](https://www.w3.org/TR/NOTE-datetime)).

## Themes

1. Download and unzip the theme, and upload it to the `themes/` folder, in its own folder.
2. In the administration panel, go to *Extend* → *Themes*.
3. Click the theme's screenshot to apply it, or *Preview* to see it first without anyone else seeing it.

## Localization

Chyrp is multilingual. To use it in another language:

1. Download and unzip the localization.
2. Upload the `.mo` file to `includes/locale/`. Feathers, modules and themes keep their own translations in their `locale/` folders.
3. In the administration panel, go to *Settings* and choose the language.

Development
===========

You need only PHP to run Chyrp. To work on it, you also need [Composer](https://getcomposer.org) and [Node.js](https://nodejs.org) with npm. Third-party libraries come from Composer and npm, and the parts Chyrp needs are built into `includes/lib/` and committed, so that running Chyrp never needs either tool.

## Local environment

The repository includes a [DDEV](https://ddev.com) configuration (PHP 8.6, nginx and MariaDB 11.8):

    ddev start
    composer install --working-dir=tools && npm ci --ignore-scripts

Then open the site DDEV shows (for example `https://chyrp-legacy.ddev.site`) and run the installer with database host `db`, user `db`, password `db` and database `db`.

To fill the site with sample content for development, run:

    ddev exec php tools/seed.php --fresh

This enables every feather and the modules that work without outside services, and adds a small group blog: posts of every type, pages and sub-pages, drafts, private, members-only and scheduled posts, several authors, categories, tags, threaded comments and likes. `--fresh` deletes all posts, pages, comments and likes first; without it the seed refuses to run on a site that already has posts. The sample users' password is in `tools/seed.php`. `--date=2026-12-01` dates everything as if that day were today, so that two runs on different days give the same dates, for example to compare screenshots.

DDEV also runs PostgreSQL 19 (host `postgres`, user, password and database `db`) and keeps a SQLite database outside the web root. To switch the site to another database:

    ddev chyrp-db pgsql      # or sqlite, or mysql to go back
    ddev chyrp-db            # show the active database

The first switch to PostgreSQL or SQLite installs Chyrp there with the login `admin` / `admin`. Each database keeps its own configuration (`includes/config.<adapter>.yaml.php` while it isn't active), so switching back and forth keeps each site as it was. `--fresh` reinstalls on an empty PostgreSQL or SQLite database.

## Commands

| Command | What it does |
|---|---|
| `composer run build` | Copy the PHP packages' code into `includes/lib/packages/`. |
| `npm run build` | Build the browser libraries (jQuery, jQuery UI, the Tiptap editor, Pico CSS) into `includes/lib/`, and the Theme Editor's code editor (CodeMirror) into its module. |
| `composer test` | Run the unit tests, and the HTTP tests against a running site (see below). |
| `ddev chyrp-test` | Run the HTTP tests on a new site that's deleted afterwards (see below). |
| `composer run whitespace` | Check for whitespace problems; add `-- --fix` to fix them. |
| `composer run style` | Check PHP against [STYLE](STYLE); add `-- --diff=develop` to check only your changes, and `--fix` to fix what can be fixed automatically. CI checks the lines a pull request adds. |
| `composer run gettext` | Regenerate the translation templates (`locale/en_US.pot`). |
| `composer run triggers` | Regenerate `triggers_list`, the list of triggers and filters. |
| `composer run seed` | Fill the site with sample content (see above; run it where the database is reachable, e.g. `ddev composer run seed -- --fresh`). |
| `composer release` | Build and verify the release archives in `dist/`. |
| `composer publish` | Release a new version on GitHub (see below). |

To update a library, change its version in `tools/composer.json` or `package.json`, run the update (`composer update <package> --working-dir=tools` or `npm install`), rebuild and commit the result.

## Tests

There are two kinds of tests, both run by `composer test` (they need PHP 8.4 or newer):

* **Unit tests** (`tests/unit/`) check Chyrp's own PHP code directly, without a database, a running site or the network. Run only these with `composer test -- --testsuite unit`.
* **HTTP tests** (`tests/http/`) send real requests to a running Chyrp site. With DDEV, run them on a new site, set up as in CI and deleted afterwards, so your own site stays as it is:

      ddev chyrp-test                               # on MariaDB; or add pgsql or sqlite
      ddev chyrp-test sqlite --filter SearchTest    # PHPUnit's options work too

  To run them on an existing site instead, by default the DDEV one:

      CHYRP_TEST_LOGIN=admin CHYRP_TEST_PASSWORD=… composer test

  Set `CHYRP_TEST_URL` to test another site. Without a login, only the tests for visitors run. The tests delete the posts and pages they create, but some switch modules on and off or change settings, and a test that fails can leave things behind. Some also expect a site set up as in CI. Don't run them on a site you care about.

## Releasing

Add what changed under an `## Unreleased` heading in [CHANGELOG.md](CHANGELOG.md) as you go. To release:

    composer publish -- minor --dry-run   # check everything first
    composer publish -- minor             # then do it

This bumps the version (`major`, `minor`, `patch` or an exact version like `2.7.0`), dates the changelog section, regenerates the translation templates, commits "Chyrp X.Y.Z", builds and verifies the archives, pushes the commit and the tag `vX.Y.Z`, and creates the GitHub release with the changelog section as its notes. It then brings the release into `main`: it opens a pull request from `develop` (or reuses an open one), waits for the required CI checks, merges it with a merge commit, and fast-forwards `develop` to `main`.

Once the release is on `main`, it sends a `chyrp-release` [repository dispatch](https://docs.github.com/rest/repos/repos#create-a-repository-dispatch-event), with the tag as `client_payload.tag`, to each repository you list in the `chyrp.notify` git setting (`git config --add chyrp.notify OWNER/REPO`), so a site or fork built on Chyrp can bring the release in.

It asks you to type the version before publishing; `--yes` skips that. `--no-merge` stops after the release, `--draft` creates a draft release you publish on GitHub yourself (and doesn't merge), and `--merge-only` finishes the merge for an existing release, for example after fixing a failed check. See `tools/publish.sh --help` for all options.

Contributing
============

Contributions are welcome: fork the repository, make your changes on a branch from `develop`, and open a pull request against `develop`. Please follow the [coding style](STYLE) and read [CONTRIBUTING.md](CONTRIBUTING.md).

Open work is tracked on the public [Chyrp 2.x project board](https://github.com/orgs/chyrp/projects/1). Issues in **Ready** have acceptance criteria and are good to pick up. Report security problems privately; see [SECURITY.md](SECURITY.md).

Credits
=======

- **Alex Suraci** founded Chyrp.
- **Aaron MacDonald** designed the Stardust theme in 2008.

License
=======

Chyrp is free software under the MIT license; see [COPYING](COPYING).

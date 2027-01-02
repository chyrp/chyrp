### Contribute to the core

Chyrp is developed using a community approach and we encourage participation. If you are interested in
contributing please take a second to read our [Coding Style](STYLE). Any contributions that do not meet these guidelines will not be accepted. Otherwise:
fork, commit &amp; make pull-request. If you don't know how, see GitHub's guide to [forking a repository](https://docs.github.com/en/pull-requests/how-tos/work-with-forks/fork-a-repo).

To set up a local copy, run the tests and use the other developer tools, see the [Development section of the README](README.markdown#development). `php tools/seed.php --fresh` fills a development site with sample content; add `--date=2026-12-01` to date it as if that day were today, so that two runs on different days give the same dates.

### Find something to work on

Work on Chyrp 2.x is tracked on the public project board, [Chyrp 2.x](https://github.com/orgs/chyrp/projects/1). Each card is an issue, and its column says where it stands:

- **Backlog**: reported, but not worked out yet. Comments that help reproduce the problem or pin down its cause are welcome.
- **Ready**: the issue says what's wrong and why, and has an **Acceptance criteria** checklist. These are good to pick up.
- **In Progress** and **In Review**: someone is working on it, or its pull request is being reviewed.
- **Done**: merged into `develop`. It ships in the next release.

Every issue has a type (**Bug**, **Feature** or **Task**) and labels for the part of Chyrp it touches: `core`, `module`, `feather`, `theme`, `helper` or `library`. Bugs also carry the `bug` label.

Before you start on an issue, leave a comment on it, so that two people don't work on the same thing. To report something new, open an issue; it starts in Backlog.

Security problems don't go on the board or in public issues. Report them privately, as [SECURITY.md](SECURITY.md) describes.

### Pull requests

- Branch from `develop`, and open the pull request against `develop`. `main` only receives releases.
- Put `Fixes #123` in the description, and meet the issue's acceptance criteria.
- Keep to one change per pull request. Add a unit test where the code can be tested without a running site, and add an entry under `## Unreleased` in [CHANGELOG.md](CHANGELOG.md) for anything users would notice.
- CI must pass: PHP lint, whitespace, [STYLE](STYLE) on the lines you add, unit tests and HTTP tests. `composer run style -- --diff=develop --fix` fixes most style problems before you push; it lists the ones to fix by hand.
- Say in the description what you checked: which tests you ran, on which database, and what you couldn't check.
- Change only what the issue asks for. Reformatting or renaming code around it makes the pull request harder to review.
- A change to how data is stored (settings, the database, YAML, uploads) affects every site and every module. Agree on the approach in the issue before you write it.
- Contributors are credited in the changelog and the release notes.

### Using AI tools

AI coding tools are welcome. You are still the author of what you send:

- Read every line before you open the pull request, and answer the review yourself.
- Run the tests on your own machine, and say which ones ran. CI doesn't replace that.
- Check what the tool claims: that a test fails without the fix, that a function exists, that the bug happens the way it says.
- Keep the change as small as the issue needs, even when the tool offers to improve the code around it.
- Leave generated footers out of commits and the description. A line saying you used a tool is fine.

### Debug mode

Chyrp runs with `DEBUG` off, and releases ship that way (`tools/release.sh` checks it). To switch it on while you work, set the environment variable `CHYRP_DEBUG=1` for PHP instead of changing `includes/common.php`:

- PHP's built-in server: `CHYRP_DEBUG=1 php -S localhost:8080`
- DDEV: add `web_environment: [CHYRP_DEBUG=1]` to `.ddev/config.local.yaml` (not committed), then `ddev restart`
- Apache: `SetEnv CHYRP_DEBUG 1`; nginx with PHP-FPM: `fastcgi_param CHYRP_DEBUG 1;`

A script that loads `includes/common.php` can also define `DEBUG` itself before it. With debug on, the Stardust theme shows the Admin group the database queries and the load time of each page, the admin's templates are compiled on every request instead of cached, deprecated functions raise notices for logged-in users and the Cacher module logs what it does. The tests and CI run with it off, as releases do.

### Git the Source

You can also run Chyrp from its Git repository and stay up to date with its development. You need Git installed.

- First copy: `git clone https://github.com/chyrp/chyrp.git`
- Updates: `git pull`, then run `upgrade.php`

### Contribute a module/feather/theme

Do you have something that might be of interest to other Chyrp users? The documentation explains [how a module is built](https://github.com/chyrp/chyrp/wiki/Anatomy-of-a-Module). If it follows our [Coding Style](STYLE), you can list it on [Extend](https://chyrp.net/extend/), and if it helps most Chyrp users it may be bundled with a future release.

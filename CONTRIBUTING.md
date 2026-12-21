### Contribute to the core

Chyrp is developed using a community approach and we encourage participation. If you are interested in
contributing please take a second to read our [Coding Style](STYLE). Any contributions that do not meet these guidelines will not be accepted. Otherwise:
fork, commit &amp; make pull-request. If you don't know how, see GitHub's guide to [forking a repository](https://docs.github.com/en/pull-requests/how-tos/work-with-forks/fork-a-repo).

To set up a local copy, run the tests and use the other developer tools, see the [Development section of the README](README.markdown#development).
		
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
- Contributors are credited in the changelog and the release notes.

### Debug mode

Chyrp runs with `DEBUG` off, and releases ship that way (`tools/release.sh` checks it). To switch it on while you work, set the environment variable `CHYRP_DEBUG=1` for PHP instead of changing `includes/common.php`:

- PHP's built-in server: `CHYRP_DEBUG=1 php -S localhost:8080`
- DDEV: add `web_environment: [CHYRP_DEBUG=1]` to `.ddev/config.local.yaml` (not committed), then `ddev restart`
- Apache: `SetEnv CHYRP_DEBUG 1`; nginx with PHP-FPM: `fastcgi_param CHYRP_DEBUG 1;`

A script that loads `includes/common.php` can also define `DEBUG` itself before it. With debug on, the Stardust theme shows the Admin group the database queries and the load time of each page, the admin's templates are compiled on every request instead of cached, deprecated functions raise notices for logged-in users and the Cacher module logs what it does. The tests and CI run with it off, as releases do.

### Git the Source

Another method of grabbing Chyrp and staying up to date with its development, is to use our Git repository. 
            To do this you must have Git installed.

* Initial clone:
            <pre><code>git clone git@github.com:chyrp/chyrp.git</code></pre>
* Stay updated:
            <pre><code>git pull # and then run upgrade.php</code></pre>

### Contribute a module/feather/theme

Do you have something that might be of interest to other Chyrp users? Create a [module](https://github.com/chyrp/chyrp/wiki/Anatomy-of-a-Module) maybe?


If it's properly coded, and it complies with our [Coding Style](STYLE), you can add it to the Extend section, we can publish it on this page and maybe even bundle it with Chyrp future releases if it adds benefit for Chyrp users.
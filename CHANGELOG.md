# Changelog

## Unreleased

### Fixes

- A setting saved as an empty text or as a text of digits, such as `''`, `'0'`
  or `'5'`, comes back as that text. Before, `''` came back as `null` and
  `'0'` as the number 0. A whole float such as `2.0` comes back as a float, not
  as the number 2. Settings saved before the update read as they did
  ([#736](https://github.com/chyrp/chyrp/issues/736)).
- Addresses such as `/?action=context` and `/admin/?action=head` show the 404
  page. They ran code of modules that isn't a page, and some ended in a PHP
  error
  ([#678](https://github.com/chyrp/chyrp/issues/678)).
- Other sites can't show the admin, the login form or the account pages in a
  frame
  ([#714](https://github.com/chyrp/chyrp/issues/714)).
- Installing Chyrp again over an existing database keeps the default group and
  the guest group. Both were set to 0, and visitors weren't allowed to view
  the site
  ([#719](https://github.com/chyrp/chyrp/issues/719)).
- You can log in when clean URLs are on and the server has no URL rewriting.
  The login form and the links to it use `/?action=login`; `/login/` still
  works where it did
  ([#728](https://github.com/chyrp/chyrp/issues/728)).
- A post's address typed without its last slash leads to the post. It gave a
  404 page
  ([#733](https://github.com/chyrp/chyrp/issues/733)).
- With `(url)/` as Post View URL, a new or edited post whose slug is the name
  of one of Chyrp's folders, such as `admin` or `themes`, gets a number after
  it, because the web server answers for the folder at that address
  ([#733](https://github.com/chyrp/chyrp/issues/733)).
- Route Settings refuses a Post View URL whose posts could have the address of
  one of Chyrp's folders, such as `admin/(url)/`. A saved one stays as it is
  ([#733](https://github.com/chyrp/chyrp/issues/733)).
- The installer and the upgrader no longer advise CHMOD 777. They say to make
  the folder writable by the web server's user and link to the documentation
  ([#746](https://github.com/chyrp/chyrp/issues/746)).
- The installer has a field for the database's port
  ([#749](https://github.com/chyrp/chyrp/issues/749)).
- An exception that nothing catches, such as from a module's own database
  code, shows Chyrp's error page with status 500, without the details unless
  debugging is on. They're in the server's error log
  ([#794](https://github.com/chyrp/chyrp/issues/794)).

### For authors of themes and modules

- `Config::set()` keeps the type of the value it's given, so a number typed
  into a settings form is saved as text unless it's converted first.
  `form_number()` turns `'5'` into 5 and an empty field into `null`, as the
  settings file did before; the number fields of core and the bundled modules
  use it. `YAML::dump()` writes values with their types when it's given the
  option `types`, and as before without it
  ([#736](https://github.com/chyrp/chyrp/issues/736)).
- The `frame_headers` filter changes or takes out the headers that keep other
  sites from showing the admin and the account pages in a frame
  ([#714](https://github.com/chyrp/chyrp/issues/714)).
- `customFilter()` in a feather uses its priority. Filters with a lower number
  run first
  ([#749](https://github.com/chyrp/chyrp/issues/749)).

## 2.23.0 — 2026-12-26

### Features

- Chyrp installs and upgrades from the command line, for hosting control
  panels, containers and server images. `php install.php` takes the database,
  the site's address, name and e-mail address and the first user as options
  or `CHYRP_…` environment variables, passwords also from files, and
  `--admin-password=generate` prints a new password once. It writes the same
  settings and tables as the form, and its exit status says why it stopped:
  an option missing or wrong, Chyrp already installed, requirements not met,
  or the database out of reach. `php upgrade.php` runs every task of the
  browser's upgrader, modules' and feathers' included, without asking for the
  key, prints each result and exits with an error when a task fails. Neither
  can be reached through the web server. The README explains the options
  ([#929](https://github.com/chyrp/chyrp/issues/929)).
- An official Docker image, `chyrp/chyrp` on Docker Hub and
  `ghcr.io/chyrp/chyrp`, for amd64 and arm64: Apache (`latest`, `X.Y.Z`,
  `X.Y`, `X`) or PHP-FPM (the same tags with `-fpm`). Examples in `docker/`
  run it with MySQL, MariaDB, PostgreSQL or SQLite. A new container installs
  Chyrp on its first start from the same `CHYRP_…` variables as
  `php install.php`, and runs the upgrader on the first start after the image
  is updated ([#930](https://github.com/chyrp/chyrp/pull/930)).

### Fixes

- A `port` in the database settings works on MySQL and MariaDB too. It was
  used only on PostgreSQL.
- A page that isn't found no longer logs "Calling http_response_code() after
  header('HTTP/...') has no effect" on PHP 8.6 when the theme has no 404 page.
  Chyrp's core leaves the status line, with its protocol, to the web server
  ([#814](https://github.com/chyrp/chyrp/issues/814)).
- A module or feather with an unquoted colon in its `info.yaml`, as in
  `description: Two parts: one, two`, no longer makes the Extend pages log
  "Array to string conversion". A name, version, address, description or help
  that isn't plain text is left out, and an extension without a name is listed
  under its folder's name
  ([#811](https://github.com/chyrp/chyrp/issues/811)).
- Updating a File post with a form that leaves out the caption keeps the
  caption. Before, it was cleared, and PHP logged a warning
  ([#850](https://github.com/chyrp/chyrp/issues/850)).
- In New User and Edit User, clicking the "Login" label goes to the Login
  field; both text fields had the same id. Previewing a theme no longer
  keeps its compiled templates in `includes/caches/`
  ([#734](https://github.com/chyrp/chyrp/issues/734)).
- The Photo feather accepts WebP, and takes the same file types when a post is
  added and edited; TIFF, which most browsers don't show, is no longer taken
  when editing. A photo that's larger than the server allows gets a message
  with the largest size, also when editing, where it was ignored before.
  `includes/thumb.php` resizes WebP images, and sends the original of one it
  can't read, such as an animated one
  ([#721](https://github.com/chyrp/chyrp/issues/721)).
- A Movable Type import no longer stops with a database error when an author's
  login belongs to another user of the site. The author gets the same login
  with a number, like `anna-2`, and the message after the import names it
  ([#590](https://github.com/chyrp/chyrp/issues/590)).
- A database error before Chyrp has started the session, as on a site whose
  database is empty, shows the database error page in every case. When the
  page needed the main controller, it stopped with `Undefined constant
  "PREVIEWING"`
  ([#931](https://github.com/chyrp/chyrp/issues/931)).
- Stardust's site description is easy to read in light mode too. The header
  is near-black in both modes, so the description uses the lighter plum in
  both, where light mode had the dark one
  ([#935](https://github.com/chyrp/chyrp/issues/935)).
- The arrows beside the admin lists' sortable column headers are drawn as
  images instead of text characters. On Linux the up-and-down arrow could show
  as a grey emoji square
  ([#937](https://github.com/chyrp/chyrp/issues/937)).
- The Default admin theme's preview in Extend → Themes shows the current
  Manage page instead of the one before 2.22
  ([#938](https://github.com/chyrp/chyrp/issues/938)).
- A task of the upgrader that fails shows only its own database error, in the
  browser and with `php upgrade.php`. When posts shared an address, the
  message about them was followed by an unrelated error left by a check for an
  old column: a syntax error near `SHOW` on SQLite and PostgreSQL, or
  `Unknown column 'groups.permissions'` on MySQL and MariaDB
  ([#660](https://github.com/chyrp/chyrp/issues/660)).
- Child pages keep their parent when a Chyrp export is imported, also when the
  pages get new ids. The pages export now writes each page's own id, as
  `chyrp:id` beside `chyrp:parent_id`. A page whose parent isn't in the file,
  or comes from an export older than this version, is imported at the top
  level instead of under whichever page has that id on the new site
  ([#585](https://github.com/chyrp/chyrp/issues/585)).
- Manage → Export writes each group's permissions, and the list of
  permissions, in alphabetical order, so two exports of the same groups give
  the same `groups.yaml`. The order changed from one export to the next
  ([#856](https://github.com/chyrp/chyrp/issues/856)).
- Importing from Tumblr works with what Tumblr sends today. Its post types,
  such as `Regular`, are read in any letter case, where every post became an
  empty, hidden post of a feather named after its type. Audio posts and posts
  of types Chyrp has no feather for are skipped: the first audio post ended
  the import, and a post of an unknown type was saved with the content of the
  post before it. Video posts fill the Video feather's Video field, so they
  can be edited, and conversations in Tumblr's current format keep their
  lines. Fetching stops when a request brings no new posts, where it could
  go on forever
  ([#584](https://github.com/chyrp/chyrp/issues/584),
  [#750](https://github.com/chyrp/chyrp/issues/750)).

### Contributors

Thanks to [Shivansh Gautam](https://github.com/lucifer-135) for #924, #926, #928,
#933, #934 and #941.

## 2.22.0 — 2026-12-26

### Features

- The Import and Export pages are easier to read. Import lists the sources as
  rows that open one at a time, and shows an import's error or success inside
  its own row. Export groups what it can include, folds each filter away, and
  lists the chosen files beside the button. The labels say plainly what each
  field wants. Importing from Chyrp or WordPress without a file, or
  exporting with nothing chosen, now says so instead of doing nothing. A
  module's importer from `import_choose` shows once instead of twice
  ([#809](https://github.com/chyrp/chyrp/issues/809)).
- Import → Chyrp takes the .zip that Export makes, as it is, as well as the
  separate files. It reads groups, users, posts and pages from the .zip in
  that order and skips a part the .zip doesn't hold; other files in it are
  ignored. A .zip that is damaged or encrypted, that holds more than 1,000
  files, or whose posts, pages, users or groups file is larger than the
  upload limit is refused with a message, and so is a separate file larger
  than the upload limit. The message after an import says how many groups,
  users, posts and pages came in
  ([#845](https://github.com/chyrp/chyrp/issues/845)).
- Manage sorts its pages into groups: Content, People, Modules and Data. With
  the tab row, Spam is a tab of Comments and Groups a tab of Users, and
  Comments shows how much spam is waiting; the side column lists them on their
  own. A new setting, Settings → General → Admin Menu, picks the layout.
  **Tab row**, the default for new and updated sites, shows the groups as one
  row of tabs above the page, which stays centered as before, while Write and
  Extend keep their menus. **Side column** lists the groups in a column beside
  the page on every section: Write's column lists the feathers, which can be
  dragged into a new order there, and Page. Pages then start right at the
  column, with form labels above the fields, and forms and text keep a
  readable width, so writing a post puts the editor in the same place as
  editing one. Import and Export are in Manage's Data group in both layouts,
  so someone who may change settings but not manage content now finds them
  under Manage ([#818](https://github.com/chyrp/chyrp/issues/818),
  [#820](https://github.com/chyrp/chyrp/issues/820),
  [#830](https://github.com/chyrp/chyrp/issues/830),
  [#847](https://github.com/chyrp/chyrp/issues/847)).
- The Manage lists sort by their column headers: click once to sort, again to
  reverse. Sorting keeps the search, and works without JavaScript. Each list
  starts with one row: the search, a "?" with the search syntax, "1–25 of 37"
  and the main button. The same "1–25 of 37" with its arrows replaces the Next
  and Previous buttons under a list. Clicking into the search lists the filters it takes, such
  as `status:draft`, `group:Admin`, `author:june`, `feather:photo` or a month
  as `year:2026 month:12`, and typing narrows them. What is active shows as
  chips you can remove one by one or all at once. The month, author and type
  fields are gone; the search does what they did. An empty list says whether there is nothing yet or
  nothing matches, and offers to clear the search. Groups are a table with
  their members and role. Each list starts in date order, the date's header
  marked, so Manage → Posts no longer puts a pinned post first. This covers
  Posts, Pages, Users, Groups, Comments, Spam, Tags, Categories, Attachments
  and Aggregates. Manage → Spam's search stays on Spam instead of going to
  Comments ([#827](https://github.com/chyrp/chyrp/issues/827)).
- The searches of Manage → Categories and Manage → Aggregates take name:value
  pairs too, with suggestions and the "?": `home:no` or `url:boats` for
  categories, `feather:video`, `status:draft` or `author:june` for aggregates.
  Categories show 25 a page. Post Tags under Manage → Tags is a table that
  sorts by post and date, with Toggle All and bulk tagging as before, and a
  tag in it searches for `tags:` and its name. All Tags above it is a plain
  cloud in five sizes, in name order, with each tag's count; clicking a tag
  lists its posts, and rename and delete appear over a tag when you point at
  it, or beside it on touch screens. Spam suggests `day:today` and
  the comment types. The "?" lists the date pairs only on lists with dates,
  the placeholder names the list's own first filter, and the search field is
  320 px wide on every list ([#838](https://github.com/chyrp/chyrp/issues/838)).

- Import → Ghost reads the JSON file that Ghost exports, from Ghost 0.x to
  5.x. Posts become Text posts and Ghost's pages become pages, with their
  titles, addresses, dates and status; featured posts are pinned. Posts for
  members become posts for registered users, or drafts if they were
  scheduled. Tags go to the Tags module, without Ghost's internal `#` tags.
  Authors are matched to you or to a user with the same e-mail address, or
  added as new users. A post's or page's feature image goes at the top, with
  its alt text and caption, unless Ghost hid it. Ghost leaves its own address
  out of exported posts, and Ghost 1 to 3 point to their images and files as
  `/content/…`; the form asks for the old address and puts it back, so links
  and images keep working. Other links starting with `/` stay as they are
  ([#890](https://github.com/chyrp/chyrp/issues/890),
  [#914](https://github.com/chyrp/chyrp/issues/914)).

### Fixes

- `/?action=random` works on SQLite and PostgreSQL, where it was a database
  error, and goes to a random text post when no feather is given. It only
  picks posts the visitor may view. A feather without such posts, or one
  that isn't enabled, is a 404 page; before, it went to the site's address
  with a doubled slash and showed PHP warnings
  ([#894](https://github.com/chyrp/chyrp/issues/894)).
- Stardust shows the label of the button that hides a message as text. A
  translation with `<` or `&` in it became markup
  ([#887](https://github.com/chyrp/chyrp/issues/887)).
- With clean URLs, the IDs of comments in the comment feeds have a single slash
  before the comment's part, not two. The IDs are new, so feed readers may show
  existing comments as new once
  ([#900](https://github.com/chyrp/chyrp/issues/900)).
- Extend → Modules draws the lines between modules that conflict and between a
  module and the ones it depends on again. They hadn't been drawn since 2.6.0,
  which moved to jQuery 3. The side menu stays clickable under them, and on
  narrow screens, where the two lists are stacked, they aren't drawn
  ([#879](https://github.com/chyrp/chyrp/issues/879)).
- `/?action=cookies_notification` is a 404 page like other unknown addresses.
  It was an empty page, because the function that shows the cookie notice
  could be called as an action
  ([#893](https://github.com/chyrp/chyrp/issues/893)).
- When enabling or disabling an extension by dragging it on Extend fails, it
  goes back to the list it came from. Before, it always went to Disabled, even
  when it was still enabled, and on Modules copies of it were left in the
  other modules' hidden dependency lists
  ([#880](https://github.com/chyrp/chyrp/issues/880)).
- Submission refuses an article when the Terms of Submission weren't accepted.
  Before, only the browser checked the box, so a script could leave it out. A
  theme with its own `forms/post/submit` has to send `confirm_tos` too
  ([#886](https://github.com/chyrp/chyrp/issues/886)).
- Stardust's canonical link names the page's real address, which search
  engines take as the one to show. With clean URLs, a post's link was its
  bare slug and a page's its slug and a space, and every other page named
  the home page. Now posts and pages name their own address with clean and
  with dirty URLs, and other pages name their own clean address, always
  ending in `/`. A page whose address isn't clear (one with a query string,
  any list with dirty URLs, or a page that isn't found) has no canonical link
  ([#905](https://github.com/chyrp/chyrp/issues/905)).
- The Tags module's page of all tags says that there aren't any tags yet on a
  site where nothing is tagged. Before, it was empty
  ([#899](https://github.com/chyrp/chyrp/issues/899)).
- Author pages (`/author/name/`) work on Stardust. They answered an error
  page since Stardust became the default theme. They show the author's name,
  bio and website, and their posts that the visitor may see, a page at a time.
  Users who haven't been approved yet have no author page
  ([#898](https://github.com/chyrp/chyrp/issues/898)).
- Chyrp installs and runs on MySQL 8 without a table prefix. Every query quotes
  the names of Chyrp's tables now, since MySQL 8 reserves the word `groups`
  ([#752](https://github.com/chyrp/chyrp/issues/752)).
- `/admin/?action=update_post` without a post's ID answers "No ID Specified",
  like the other edit actions. Before, it logged a PHP warning and went to
  Manage → Posts
  ([#855](https://github.com/chyrp/chyrp/issues/855)).
- With clean URLs, the links to other pages of a list end in `/`, like the
  rest of Chyrp's addresses: `/page/2/`, `/tag/name/page/2/`,
  `/search/word/page/2/` and `/author/name/page/2/`. They left it out before,
  so each page had two addresses. The addresses without the `/` still work
  ([#904](https://github.com/chyrp/chyrp/issues/904)).

### Other changes

- Posts and comments with many tags use far less memory when emoticons are
  replaced, because `emote()` makes one pass over the text instead of building
  an array of its pieces: a megabyte of tags needed about 45 MB and now needs
  about 1.5 MB. Text without tags is unchanged. A single very long tag no
  longer stops the page; that text is shown without emoji.
- Marking up a comment, or a post by a guest or from a feed, uses at most a
  fixed margin more memory than the request already uses: 16 MB, plus 32 bytes
  for each byte of the text. Ordinary texts need far less and are shown as
  before. A text that would need more is shown without markup, as when its
  markup fails, and PHP's own memory limit is given back afterwards. A lower
  limit set by the host is kept.
- Buttons, text fields and menus in the admin are all the same height, 40 px,
  with the same text size. Only the approve, deny, spam and delete buttons in
  the comment list are smaller ([#834](https://github.com/chyrp/chyrp/issues/834)).
- The Back link on Chyrp's own error page still goes back in the browser's
  history, so a refused comment keeps its text. Without scripts it links to the
  page you came from, if that's on this site, or to the site
  ([#865](https://github.com/chyrp/chyrp/issues/865)).
- `upgrade.php` clears the pages Cacher kept, so that none of them still links
  a script this version deleted. If Cacher keeps them in Memcached, it says to
  use Clear Cache on Cacher's settings page
  ([#865](https://github.com/chyrp/chyrp/issues/865)).
- Submission's form asks for the Terms of Submission box the way the browser
  asks for any required field, instead of with an alert
  ([#865](https://github.com/chyrp/chyrp/issues/865)).

### For authors of themes and modules

- Stardust's canonical link is in a `canonical` block of
  `layouts/default.twig`, so a page template can replace it or leave it out.
  `pages/404.twig` leaves it out.
- `Route` has the request's query string, without the `?`, in `$query`
  (`route.query` in templates). `$request` drops it except on the home page.
  Both are what the visitor sent, so escape them before printing them.
- `pages/author` gets the author's posts as `posts`, a `Paginator` like the
  index's, beside `author`. The page title is the author's full name, or the
  login if that's empty.

- Importing from Ghost calls `import_ghost_post` and `import_ghost_page` with
  Ghost's post, which has its public tags' names in `tags`, the new post or
  page, and the whole export.

- Core has a class autoloader, `Autoloader` in `includes/class/Autoloader.php`,
  registered right after the package autoloader. `Captcha`, `Feather`,
  `Listing`, `Markup`, `Paginator`, `Sorting`, `Update`, `WordPressImport` and
  `Zip` now load when first used, so a module no longer needs to require their
  files; `require_once` still works, and `class_exists()` loads them
  ([#851](https://github.com/chyrp/chyrp/issues/851)).
- The admin's pages are no longer all in `AdminController`: their code is in
  eight classes in `includes/controller/admin/` (`AdminPosts`, `AdminPages`,
  `AdminUsers`, `AdminGroups`, `AdminImport`, `AdminExport`, `AdminSettings`
  and `AdminExtend`), which the autoloader loads. Every action is still a
  public method of `AdminController` with the same name, the `admin_…` and
  `route_…` triggers still get `AdminController`, and
  `AdminController::current()`, its `display()` and its `$context` work as
  before, so modules that use them need no change
  ([#851](https://github.com/chyrp/chyrp/issues/851)).
- Core's own classes, such as `Config`, `SQL`, the models, `Theme`, `Trigger`,
  `Route`, `MainController` and `AdminController`, are autoloaded too instead
  of being required at startup, so `class_exists('Route')` now loads the class
  instead of saying whether startup has reached it. A module that asks this to
  find out how far startup has got should pass `false`:
  `class_exists('Route', false)`
  ([#889](https://github.com/chyrp/chyrp/issues/889)).
- The `XMLRPC` class has moved from `includes/xmlrpc.php` to
  `includes/class/XMLRPC.php` and is autoloaded. The address
  `includes/xmlrpc.php` stays and answers as before, so blogging apps and
  sites that send pingbacks need no change.
- On the Import page, what `import_choose` returns goes into a "More sources"
  row, so a module's import form posts to its own action instead of landing
  inside Chyrp's, and `import_wordpress_enhancement` stays inside the
  WordPress form. On
  the Export page, what `export_choose` returns goes under "From your modules".
  The field names and form addresses are unchanged. An admin theme of its own
  can show an import's messages inside its source: the page gets `import_from`
  (`chyrp`, `wordpress`, `tumblr`, `textpattern` or `movabletype`) and
  `flash_inline`, and the layout leaves those messages out when `flash_inline`
  is set ([#809](https://github.com/chyrp/chyrp/issues/809)).
- The editor uploads images to `admin/?action=upload_image` and lists them
  from `admin/?action=uploaded_images`, two new admin actions in `AdminPosts`
  with the same checks and answers as before. `includes/uploader.php` and
  `includes/uploaded.php` still answer for admin themes that use them, until
  Chyrp 2.24.
- Items from `manage_nav` and `settings_nav` may say which group they belong
  to with `"group"`: `content`, `people`, `modules` or `data` in Manage, and
  `site` or `modules` in Settings. Without one they go under Modules.
  `"tab_of"` names the page an item is a tab of with the tab row; the
  side column lists it as an item of its own. `"waiting"` is a number the
  menu shows on the item, or on its parent page if it is a tab.
  `manage_nav_groups` and `settings_nav_groups` filter the groups (name =>
  title). Modules that add nothing keep working as before, and so do
  `import_choose`, `export_choose` and the `export` filter
  ([#818](https://github.com/chyrp/chyrp/issues/818)).
- A module's admin pages should work in both layouts of Settings → General →
  Admin Menu: centered in the full width with the tab row, and in the
  narrower space beside the side column. The admin's `<body>` has the class
  `layout-row` or `layout-side` for styles that differ, and the setting is
  `Config::current()->admin_menu` (`row` or `side`)
  ([#818](https://github.com/chyrp/chyrp/issues/818)).
- **Admin list pages.** A module's list in Manage gets the same row as the
  core lists from `Sorting` and `Listing`
  ([#827](https://github.com/chyrp/chyrp/issues/827),
  [#838](https://github.com/chyrp/chyrp/issues/838)):
  - `new Sorting($columns, $default, $dir)` takes the columns that sort:
    key => `array("sql" => ...)` for rows read from the database, then
    `$sort->placeholders(array($rows, "Model"), "table")`, or
    `array("value" => fn($item) => ...)` for a list in memory, then
    `$sort->items($items)`. `"first" => "desc"` sorts a column in that
    direction first. Only these keys are read from `sort=` and `dir=`.
  - `keywords()` turns a search into SQL as before. For a list in memory,
    `Listing::filter($items, $query, $fields, $text)` does the same:
    `$fields` is name => a function returning the value, or values, a pair is
    compared with, and `$text` returns the text words are found in. A name
    the list doesn't have matches nothing.
  - `Listing::build()` takes the action, the `Paginator`, the `Sorting`, a
    title, the count, the search label, `help`, `dates`, `actions` (the main
    button), `keywords` (the suggestions, each a token and a label) and
    `empty`. The page gets its result as `listing` and the `Sorting` as `sort`.
  - The template includes `partials/list_top.twig` before the table, uses
    `${ sort.th("key", "Title") }` for each header that sorts, includes
    `partials/list/empty.twig` in the empty row and `partials/list_bottom.twig`
    after the table. The admin loads the suggestions' script by itself on a
    page with `listing`.
  - `list_keywords` (with the action) filters the suggestions of any list,
    and `manage_posts_sorting` the columns of Manage → Posts. With
    `keyword_search` they add a filter to a core list. `Post::sorting()`
    returns Manage → Posts' columns for other lists of posts.
  - On Chyrp 2.20 and earlier `class_exists("Listing")` is false: keep the
    old page there.
- Every public and admin page has a data block, `<script type="application/json"
  id="chyrp-data">`, printed by `$theme.javascripts` and by the admin's layout
  before the scripts. Scripts read it as `Chyrp.data`, from `plugins.js`: the
  site's `chyrp_url` and `url`, and the page's `action`. Modules add their own
  values with the `script_data` filter, which gets `"site"` or `"admin"` as its
  second argument. Only put values there that are the same for every visitor,
  because a cached page is sent to every guest
  ([#865](https://github.com/chyrp/chyrp/issues/865)).
- The Likes module's script is a plain file, `modules/likes/javascript.js`,
  instead of `javascript.php`, which `upgrade.php` deletes if it's as Chyrp
  shipped it. The `likes_javascript` trigger still works but is deprecated: what
  a module prints for it now comes from `includes/hooks.js.php`, which pages link
  after the modules' scripts only while Likes is on and a module responds to it.
  Add a script of your own with the `scripts` filter instead
  ([#865](https://github.com/chyrp/chyrp/issues/865)).
- Stardust's script is a plain file, `themes/stardust/javascripts/theme.js`,
  instead of `theme.js.php`, which `upgrade.php` deletes if it's as Chyrp
  shipped it. The texts it shows are attributes in the theme's templates:
  `data-hide` on `<body>`, `data-replying` and `data-cancel` on the comment form,
  and the search field's `placeholder`. A theme's `X.js.php` is no longer linked
  when `X.js` is beside it, so a theme can make the same move without both
  scripts running ([#865](https://github.com/chyrp/chyrp/issues/865)).
- The Comments module's script is a plain file, `modules/comments/javascript.js`,
  instead of `javascript.php`, which `upgrade.php` deletes if it's as Chyrp
  shipped it. The settings and texts it uses are in the page's data block as
  `Chyrp.data.comments`: `reload` (seconds, 0 when off), `nested`, `per_page`
  and `strings`; whether AJAX is on is core's `Chyrp.data.ajax`. The
  `comments_javascript` trigger still works but is deprecated, like
  `likes_javascript`: what a module prints for it now comes from
  `includes/hooks.js.php` ([#865](https://github.com/chyrp/chyrp/issues/865)).
- Chyrp's own script on public pages is a plain file, `includes/javascript.js`,
  which pages link without the page's address in its query string. It reads the
  page's values from the data block: `ajax`, `load_more` and the texts it shows
  as `strings`. The globals `Route`, `site_url`, `Post` and `LoadMore` stay.
  `includes/javascript.php` still answers for pages that link it, until Chyrp
  2.24. The `javascript` trigger still works but is deprecated. Code for the
  `ajax_post_edit_form_javascript` trigger, also deprecated, now runs on the
  `chyrp:post_edit_form` event, which `Post.edit` fires with the post's id once
  its form is shown: listen for that event instead
  ([#865](https://github.com/chyrp/chyrp/issues/865)).
- The Tags module's script is a plain file, `modules/tags/tags.js`, loaded on
  public pages and in the admin instead of being printed into both
  ([#865](https://github.com/chyrp/chyrp/issues/865)).
- Chyrp's own admin script is a plain file, `includes/admin.js`, which the
  admin layout links without the page's action in its query string. It reads
  the page's values from the data block: `wysiwyg` and the texts it shows as
  `strings`. The globals `Route`, `site_url`, `Admin` and `togglers` stay.
  `includes/admin.js.php` still answers for admin themes that link it, until
  Chyrp 2.24. The `admin_javascript` trigger still works but is deprecated: what
  a module prints for it now comes from `includes/hooks.js.php?area=admin`,
  linked after `admin.js` and before the admin theme's script
  ([#865](https://github.com/chyrp/chyrp/issues/865)).
- The default admin theme's script is a plain file,
  `admin/themes/default/javascript.js`, instead of `javascript.php`, which
  `upgrade.php` deletes if it's as Chyrp shipped it. The texts it showed are in
  the theme's templates: the "(drag)" hints and the feathers tip as hidden
  elements it shows, and the error messages as `data-enable-error` and
  `data-disable-error` on the Extend lists. The feathers tip can now be
  translated ([#865](https://github.com/chyrp/chyrp/issues/865)).
- Core's own pages have no inline scripts, `on…` attributes or `javascript:`
  links left, so a Content-Security-Policy of `script-src 'self'` works on
  them. The saved light or dark choice comes from
  `admin/themes/default/color_scheme.js` in the admin and from the top of
  Stardust's `javascripts/theme.js`. The bookmarklet page uses
  `admin/themes/default/bookmarklet.js`, and the built-in error page uses
  `includes/error.js`. Load More no longer runs the inline scripts of the page
  it fetches; scripts inside the posts it adds run as before. A theme that
  printed inline scripts for Load More to run should move them into its
  scripts ([#865](https://github.com/chyrp/chyrp/issues/865)).
- The bundled modules' pages have no inline scripts or `javascript:` links
  left either. Tags' write-form links carry the tag in `data-tag` and Likes'
  links the post in `data-post`, both with `href="#"`; reCAPTCHA's script is
  `modules/recaptcha/recaptcha.js` and reads the site key from `data-sitekey`
  on its field. A strict policy still has to allow Google's reCAPTCHA
  addresses when that module is on, and the bookmarklet link stays a
  `javascript:` address, since that's how a bookmarklet works
  ([#865](https://github.com/chyrp/chyrp/issues/865)).

### Contributors

Thanks to [Shivansh Gautam](https://github.com/lucifer-135) for #908, #909, #910,
#911 and #912.
Thanks to @Henry-lge for #913, their first contribution to Chyrp, and #920.

## 2.21.0 — 2026-12-25

### Fixes

- Importing from Movable Type no longer takes an author for the person running
  the import because a field, such as the website or the full name, is empty on
  both sides. Such an author is now imported and keeps their posts
  ([#589](https://github.com/chyrp/chyrp/issues/589)).
- With emoji on, emoticons no longer turn into emoji inside addresses,
  pictures, links, `alt` and `title` texts or code. A picture at
  `http://localhost:3000/` and a link to `chyrp:develop` stay as written, and
  emoticons follow their case, so `:D` is an emoji and `:d` isn't. Emoji look the
  same in every browser, and a request without a User-Agent no longer logs a
  warning ([#832](https://github.com/chyrp/chyrp/issues/832),
  [#807](https://github.com/chyrp/chyrp/issues/807)).
- A decimal or exponent ID, such as `/?action=id&id=1.5`, answers 404 instead
  of ending in a database error on PostgreSQL
  ([#791](https://github.com/chyrp/chyrp/issues/791)).
- With the Categorize module on, Manage → Categories starts like the other
  Manage pages, with a search and the Add Category button. It shows each
  category's address and translates its column headers. Saving a category
  without a name says so and keeps what was typed. Before, Add redisplayed
  the form without a word, and Edit lost the category and logged a warning
  ([#812](https://github.com/chyrp/chyrp/issues/812)).
- With the Aggregator module on, Manage → Aggregates starts like the other
  Manage pages too, with a search over names and addresses and the Add
  Aggregate button. Add and Edit refuse an aggregate without a name, source
  URL or attributes, or with another one's name, and keep what was typed.
  Before, Add showed a blank page, and Edit saved an empty name or replaced
  the other aggregate. The New form keeps the chosen feather and offers group
  statuses, and deleting an aggregate without its posts no longer logs a
  warning ([#824](https://github.com/chyrp/chyrp/issues/824)).
- The search and filter fields on every Manage page have labels, so screen
  readers name them, and "Search…" on Manage → Categories is no longer bold
  ([#824](https://github.com/chyrp/chyrp/issues/824)).
- A quoted value in a YAML file that starts with `&` or `*`, such as a site
  description beginning with `&lt;`, is read as written instead of losing its
  first word ([#574](https://github.com/chyrp/chyrp/issues/574)).
- A comment from a browser with a User-Agent longer than 255 characters is
  saved on PostgreSQL and strict MariaDB instead of ending in a database error
  ([#793](https://github.com/chyrp/chyrp/issues/793)).
- With the Comments module on, a request to `includes/ajax.php` without an
  action no longer logs an "Undefined array key" warning
  ([#798](https://github.com/chyrp/chyrp/issues/798)).
- A request to `includes/ajax.php` with an array as its action no longer logs
  an "Array to string conversion" warning
  ([#799](https://github.com/chyrp/chyrp/issues/799)).
- With the Likes module on, `/?action=like` without a `post_id`, or with an
  array as its `post_id`, no longer logs a warning
  ([#800](https://github.com/chyrp/chyrp/issues/800)).
- Searching for `year:today`, `day:yesterday` and the like finds that day's
  posts on PostgreSQL instead of ending in a database error
  ([#792](https://github.com/chyrp/chyrp/issues/792)).

### Other changes

- Importing from WordPress keeps link, quote, video and image posts as Link,
  Quote, Video and Photo posts while those feathers are on; before, this
  needed the Wordpress Post Types Importer module. A link post needs a link
  to a web address, a video post an address the Video feather has a player
  for, and an image post a picture that the import copied with "Old address
  of uploaded files". Anything else, and posts whose feather is off, become
  Text posts as before. The Import page says which formats keep their type.
  The module is gone: the upgrader turns it off and deletes its folder, and a
  site that used it imports the same posts without it
  ([#842](https://github.com/chyrp/chyrp/issues/842)).
- SQLite databases run in WAL mode: a page can be read while another request
  saves something, and requests that save wait for each other instead of
  failing. SQLite keeps two more files next to the database, ending in `-wal`
  and `-shm`, in the same folder, which the web server must be able to write
  to. An existing database switches on the first request after the update
  that finds no other request reading it. Until then it keeps working as
  before. The upgrader says whether the switch has happened
  ([#804](https://github.com/chyrp/chyrp/issues/804),
  [#816](https://github.com/chyrp/chyrp/issues/816)).

### For authors of themes and modules

- The Wordpress Post Types Importer module (`wordpresstypeimport`) is
  removed; `WordPressImport::post()` maps WordPress's link, quote, video and
  image formats in core. `import_wordpress_post_<format>` and
  `import_wordpress_post` still run, and a module's filter goes first: the
  importer only maps a post whose feather the filters left as Text
  ([#842](https://github.com/chyrp/chyrp/issues/842)).
- Columns in Manage → Categories come from `manage_categories_column_header`
  and `manage_categories_column` (with the category) instead of Comments'
  `manage_comments_column_header`
  ([#812](https://github.com/chyrp/chyrp/issues/812)).
- `SQL::select()` with an offset works on PostgreSQL too, instead of ending in
  a database error ([#829](https://github.com/chyrp/chyrp/issues/829)).

### Contributors

Thanks to @enezmeric for #796 and #797, their first contributions to Chyrp,
and for #826 and #844.
Thanks to [Shivansh Gautam](https://github.com/lucifer-135) for #808, their first
contribution to Chyrp, and for #837.

## 2.20.0 — 2026-12-23

### For authors of themes and modules

- The new `update_latest` filter lets a module answer Chyrp's check for a new
  release instead of GitHub: return the release as GitHub's API gives it, or
  `false` for no answer. Chyrp's HTTP tests use it, so they no longer depend on
  GitHub or on the latest release
  ([#766](https://github.com/chyrp/chyrp/issues/766)).
- `error()` takes the HTTP status to send as an optional fourth parameter.
  Without one, it keeps an error status that was already set, or sends 500
  ([#718](https://github.com/chyrp/chyrp/issues/718)).

### Fixes

- Comments by groups that may use HTML in comments keep HTML for text, lists,
  quotes, code, tables, links and images, with only harmless attributes and
  web or mail addresses, as in other comments. Other tags are shown as their
  text.
- When the database can't answer, the error page no longer shows the query,
  its values, the database's user or the server's folders. The server's error
  log gets the database's message, and everything is shown only with
  `CHYRP_DEBUG` on. A like that can't be saved no longer sends these details
  either, and a visitor can no longer switch on the old tester mode, which
  showed the server's folders in PHP warnings.
- A request to `includes/ajax.php` without an action no longer logs a PHP
  warning ([#759](https://github.com/chyrp/chyrp/issues/759)).
- An admin address with an action that doesn't exist answers with a 404
  instead of a "Template Missing" page with status 200
  ([#760](https://github.com/chyrp/chyrp/issues/760)).
- "Allow everyone to view?" starts ticked when you write a new page, so new
  pages are public unless you untick it
  ([#738](https://github.com/chyrp/chyrp/issues/738)).
- Preview in the admin shows the formatted post instead of its HTML source
  ([#739](https://github.com/chyrp/chyrp/issues/739)).
- Error pages answer with an error status instead of 200: 404 when something
  isn't found, 403 when it isn't allowed, and 500 otherwise
  ([#718](https://github.com/chyrp/chyrp/issues/718)).
- A search such as `pinned:abc` or `year:abc`, with text where the field holds
  a number or a date, finds nothing. On PostgreSQL it showed a database error,
  and on MySQL and MariaDB `pinned:abc` listed every post that isn't pinned
  ([#778](https://github.com/chyrp/chyrp/issues/778)).
- Comments posted in the same second are always listed in the order they were
  added. On PostgreSQL their order could change between visits
  ([#779](https://github.com/chyrp/chyrp/issues/779)).
- Errors caused by the request answer 400, 403 or 404 instead of 500: refused
  input and missing details, things that don't exist, and what the visitor
  can't do while logged in or out
  ([#776](https://github.com/chyrp/chyrp/issues/776)).
- An address with extra parts after a post's address or after `/feed/`
  answers 404 instead of showing the post or the feed again
  ([#756](https://github.com/chyrp/chyrp/issues/756)).
- Searches find text in any letter case on PostgreSQL, and on SQLite also
  for letters beyond A to Z, as they do on MariaDB
  ([#768](https://github.com/chyrp/chyrp/issues/768)).
- Video posts with embed code that has a width but no height no longer show
  PHP warnings, and a width of 0 no longer stops the page
  ([#755](https://github.com/chyrp/chyrp/issues/755)).
- The first upgrade after a new install no longer adds a second set of
  rewrite rules to `.htaccess`
  ([#744](https://github.com/chyrp/chyrp/issues/744)).
- Bundled modules, feathers and themes show their whole version, such as
  v1.0 instead of v1
  ([#737](https://github.com/chyrp/chyrp/issues/737)).
- Closing the admin bar in a browser without JavaScript keeps it closed
  ([#745](https://github.com/chyrp/chyrp/issues/745)).
- The TextPattern and Movable Type importers say they couldn't connect when
  the database details are wrong, instead of stopping with an error
  ([#751](https://github.com/chyrp/chyrp/issues/751)).

### Contributors

Thanks to @fazal-bhinder for #772 and #773, their first contributions to Chyrp.

## 2.19.0 — 2026-12-22

### Features

- Chyrp can be installed with Composer:
  `composer create-project chyrp/chyrp blog` puts the latest release into the
  folder `blog`. Then run the installer as usual
  ([#762](https://github.com/chyrp/chyrp/issues/762)).

### For developers

- The PHP packages bundled in `includes/lib/packages/` are listed in
  `tools/composer.json`. Install them with
  `composer install --working-dir=tools` before `composer run build`. The
  root `composer.json` requires only PHP, and release archives include it.

### Fixes

- E-mail addresses with long domain endings, such as `.photography` or
  `.museum`, are accepted when registering, adding a user, or changing an
  account's address. Before, endings longer than four letters were refused
  as invalid ([#732](https://github.com/chyrp/chyrp/issues/732)).

### Contributors

Thanks to @GeorgeShaijuu for #758, their first contribution to Chyrp.

## 2.18.0 — 2026-12-21

### Security

- On a site served over HTTPS, the session cookie is marked Secure, so browsers
  send it only over HTTPS. Chyrp goes by the web server's `HTTPS` setting or
  port 443, as for the site's own addresses; behind a proxy, the web server has
  to pass that on. Sites on plain HTTP work as before
  ([#712](https://github.com/chyrp/chyrp/issues/712)).
- The upgrader shows the names of the settings it changes, not their values,
  and asks for the site's key on every run. A site from before Chyrp 1.1.3 has
  no key yet: the upgrader says which line to add to its configuration first.
- When the upgrader can't put a table's rows back, it saves them in a file in
  `includes/` that can't be opened in a browser, and says where it is.
- The upgrader points out `_users.bak.txt` and `_posts.bak.txt` if an older
  upgrader left them in the site's folder, so they can be deleted.
- On MySQL and MariaDB, a value that looks like a number is sent to the
  database as text, so it matches only the same text, as on PostgreSQL and
  SQLite.
- Chyrp accepts only session cookies of the form PHP gives session IDs, and
  replaces any other with a new one (PHP's `session.use_strict_mode`).
- The Likes module ignores a `likes_sh` cookie that isn't of the form it
  sets.

### Fixes

- Editing an account that hasn't been activated yet selects the default group
  for new users, and approving it puts it there, as its activation link would.
  Before, nothing was selected, so the browser sent the first group, Admin
  ([#729](https://github.com/chyrp/chyrp/issues/729)).
- Chyrp no longer runs in debug mode: the Stardust theme stops showing the Admin
  group the database queries and load time under each page, and the admin's
  templates are cached ([#713](https://github.com/chyrp/chyrp/issues/713)).
- The activation link in the welcome e-mail works on a site that guests aren't
  allowed to view ([#730](https://github.com/chyrp/chyrp/issues/730)).
- The translation templates name the copyright holder as COPYING does
  ([#705](https://github.com/chyrp/chyrp/issues/705)).
- The Lost Password e-mails come from the site's e-mail address, as Chyrp's
  other e-mails do. Before, they had no From header, so many hosts refused them
  or sent them from the server's own address
  ([#720](https://github.com/chyrp/chyrp/issues/720)).
- The installer and the upgrader say so when they can't reach a MySQL or
  MariaDB server, and the upgrader skips its database tasks. Before, they
  stopped with a PHP error.
- When an upgrade task fails, the upgrader shows the database's message without
  the stack trace.
- On MySQL and MariaDB, text that looks like a number, such as a title `007`
  or a tag `1e3`, is saved as written. Before, it was saved as the number
  (`7`, `1000`).

### For developers

- Debug mode is switched on with the environment variable `CHYRP_DEBUG=1`, or by
  defining `DEBUG` before `includes/common.php` loads, instead of by editing that
  file; see CONTRIBUTING.md ([#713](https://github.com/chyrp/chyrp/issues/713)).
- `SQL::escape()` puts quotes around every string, including one that looks
  like a number; only integers, floats and booleans are left bare. Query
  parameters on MySQL and MariaDB go through it, so a module that writes a
  parameter where SQL needs a bare number, such as `LIMIT`, has to pass an
  integer, not a numeric string.

## 2.17.0 — 2026-12-21

### Removed

- The Contact module ([#695](https://github.com/chyrp/chyrp/issues/695)).

### Features

- Modules and feathers can be uninstalled together with their data without dragging:
  "Disable" on the Extend pages asks whether to keep or delete the data, for each one
  that has data to delete. It works on a phone, with the keyboard and without
  JavaScript. The Enable and Disable buttons are now also shown on wide screens
  ([#694](https://github.com/chyrp/chyrp/issues/694)).

### Fixes

- Long titles and upload names keep whole UTF-8 characters when shortened, so generated
  slugs and filenames stay valid ([#674](https://github.com/chyrp/chyrp/issues/674)).
- The archive overview and year pages no longer link to feeds that do not exist.
  The site, month and day feeds are still linked ([#672](https://github.com/chyrp/chyrp/issues/672)).
  The same goes for static pages, the list of tags, the login and account forms and
  the 404 page ([#701](https://github.com/chyrp/chyrp/issues/701)).
- Feeds have as many posts as "Feed Posts Limit" allows. With Categorize on, the site's
  feed had as many as "Posts Per Page", and so did the feeds of categories, of tags and
  of most lists without clean URLs ([#702](https://github.com/chyrp/chyrp/issues/702)).
- Without clean URLs, the feed links of `/?action=index` and of addresses such as
  `/archive/2026/12/` lead to a feed ([#668](https://github.com/chyrp/chyrp/issues/668)).
- On a "not found" page inside a part of the site that a module runs, such as a forum,
  the links to log in, to the archive, to tags and to feeds lead to the site again
  ([#693](https://github.com/chyrp/chyrp/issues/693)).
- Updating a record now keeps a missing date or ID as NULL instead of writing an empty
  string, which could cause a database error ([#673](https://github.com/chyrp/chyrp/issues/673)).
- Passing `false` for `$updated_at` to `Post::update()` keeps the post's edit date
  ([#675](https://github.com/chyrp/chyrp/issues/675)).
- Logging in works on a site whose address has a port, such as `http://127.0.0.1:8080`
  or `http://[::1]:8080`. The session cookie had the port in its domain, and browsers
  refused it ([#688](https://github.com/chyrp/chyrp/issues/688)).
- Addresses such as `/?action=display` or `/resort/` show the 404 page instead of a
  PHP error, and a page can have the address `resort`
  ([#676](https://github.com/chyrp/chyrp/issues/676)).
- A comment that Markdown or Textile can't mark up is shown as plain text instead of an
  error. The same goes for posts by guests and posts from feeds. Marked up comments are
  now kept in `includes/caches/`; if PHP can't write to that folder, all comments are
  shown as plain text.
- Manage Comments and Manage Spam show comments as they were written, without Markdown
  or Textile.
- Comments can be up to 64 KB long. The form refuses longer ones and says how long the
  text is. Comments that are longer already stay as they are, and can be edited if they
  don't get longer. Imports keep comments of any length.
- A commenter's name can have up to 250 characters, their website and e-mail address up
  to 128, as many as the database has room for. The same goes for the name and address of
  a site that sends a trackback or pingback; its name is shortened, a longer address refused.
  A pingback's excerpt is shortened to 500 characters.
- Manage Comments opens with thousands of waiting comments, or with very long ones.

### For authors of themes and modules

- Modules can show notices on admin pages with the new `admin_notices` filter. It gets
  an array; add your notices to it as HTML, and return it. They are shown on the page
  being drawn, next to the notice of a new Chyrp version, and not kept for the next one.
  An admin theme with a `layout.twig` of its own has to print `theme.admin_notices`
  ([#692](https://github.com/chyrp/chyrp/issues/692)).
- The filters `markup_text` and `markup_comment_text` don't run for comments in the admin
  area, or for the comment that `add_comment`, `update_comment` and `delete_comment`
  get. `new Comment($id, array('markup' => true))` marks a comment up anywhere.
- A module with a markup library of its own can use `Markup::once()`, as Markdown does,
  to mark up each comment only once.

### Contributors

Thanks to @Tips4tripsapp for #697, #698, #699 and #700, their first contributions to
Chyrp.

## 2.16.0 — 2026-12-17

This release fixes upgrades from 2.5, page numbers and feeds, and replaces three
bundled libraries with Chyrp's own code.

### Upgrading

- **From 2.15:** follow the
  [steps in the README](https://github.com/chyrp/chyrp#upgrading). The database
  doesn't change, but run `upgrade.php` all the same.
- **From 2.5:** back up your database and your Chyrp folder first. Then:
  - Chyrp needs PHP 8.3 or newer now. It still runs on MySQL, MariaDB, PostgreSQL
    and SQLite.
  - Firecrest, the default theme of 2.5, is no longer part of Chyrp. If its folder
    is gone, the upgrade changes your blog to Stardust.
  - The upgrade turns off the modules Dropbox and Extension Manager, which Chyrp no
    longer has, and moves Cascade's setting to Settings → Content.
  - If two posts have the same address, the upgrade names them. Change one of the
    slugs and run `upgrade.php` again.
  - Read the notes under "Upgrading" of the versions in between too.
- `favicon.ico` is replaced with a new one. If you have your own, put it back after
  copying the new files. If you prefer Chyrp's old one, rename
  `favicon-classic.ico` to `favicon.ico`.
- If "View Scheduled Posts" or "View Pages" is new on your site, the upgrade gives
  it only to administrators' groups: those with Toggle Extensions, Edit Groups and
  View Private Posts. You can tick it for other groups under Manage → Groups.

### Fixes

- The feed of all comments shows the 20 newest ones. Before, new comments never
  appeared in it once a site had more than 20
  ([#571](https://github.com/chyrp/chyrp/issues/571)).
- Imports and thumbnails no longer lower PHP's memory limit. On some servers, large
  imports could run out of memory because of that
  ([#583](https://github.com/chyrp/chyrp/issues/583)).
- Posts in an export have an address of the site as their id. Before, it was an
  address in the admin ([#586](https://github.com/chyrp/chyrp/issues/586)).
- Page numbers that don't exist show the 404 page, for example `/page/999/` or
  `?page=abc`. Before, they showed an empty list or the first page, and `?page=abc`
  ended in an error. The admin shows the last page, or the first one for text
  ([#569](https://github.com/chyrp/chyrp/issues/569),
  [#661](https://github.com/chyrp/chyrp/issues/661)).
- With clean URLs, all pages of a list link to the feed of the whole list. Before,
  the feed linked on later pages left out the newest posts or was empty
  ([#665](https://github.com/chyrp/chyrp/issues/665)).
- With clean URLs on, addresses such as `/?action=tag&name=news` also link to the
  right feed ([#667](https://github.com/chyrp/chyrp/issues/667)).
- If the `/` route leads to a page of its own, the home address also shows it with a
  query string, such as the `?fbclid=…` other sites add to links. Before, it showed
  the blog. On such sites, `/?page=2`, `/?id=5` and `/index.php` now show that page
  too ([#662](https://github.com/chyrp/chyrp/issues/662)).
- The home address with only a question mark, `/?`, shows the home page instead of
  "No-Go!" ([#662](https://github.com/chyrp/chyrp/issues/662)).
- After changing the theme, pages no longer mix templates of the old and the new
  theme for a moment, or until PHP is restarted on servers where opcache never
  checks files for changes
  ([#643](https://github.com/chyrp/chyrp/issues/643)).
- Exporting posts works if there are none, or none that match the filter. Before,
  it ended in an error ([#644](https://github.com/chyrp/chyrp/issues/644)).
- Upgrading a 2.5 site works on SQLite and PostgreSQL. Before, the column for
  users' bios couldn't be added
  ([#652](https://github.com/chyrp/chyrp/issues/652)).
- Blogs that used Firecrest, the default theme of 2.5, have Stardust after
  upgrading. Before, every page said "Template Missing" until you chose a theme
  ([#653](https://github.com/chyrp/chyrp/issues/653)).
- Sites that were first installed with a version before 2.5 get the permission
  "View Scheduled Posts" when they're upgraded. Without it, not even
  administrators saw scheduled posts. Administrators also get "View Pages", which
  upgrades gave to no group
  ([#642](https://github.com/chyrp/chyrp/issues/642)).
- The Theme Editor module lists the theme's files only on its own page. Before, it
  did so on every page of the admin
  ([#640](https://github.com/chyrp/chyrp/issues/640)).
- The links in the Theme Editor's list of files are also right if the path of the
  site's folder contains the theme's name
  ([#640](https://github.com/chyrp/chyrp/issues/640)).

### Other changes

- Chyrp has a new `favicon.ico`, also sharp in larger sizes.
- Translations are read with a class of Chyrp's own instead of php-gettext, a bit
  faster and with less memory
  ([#638](https://github.com/chyrp/chyrp/issues/638)).
- The zip file of an export is written with a class of Chyrp's own instead of the
  one from phpMyAdmin ([#639](https://github.com/chyrp/chyrp/issues/639)).
- The Theme Editor's list of files is Chyrp's own code now. It works without
  JavaScript, and leaves out links that lead out of the theme
  ([#640](https://github.com/chyrp/chyrp/issues/640)).
- The package contains the full licence texts of Horde YAML, Twig, IXR, jQuery
  with its plugins and the Akismet client. Before, their files only named the
  licence ([#640](https://github.com/chyrp/chyrp/issues/640)).
- General Settings only saves languages that are installed.

### For authors of themes and modules

- The class `ZipFile` is gone, with `includes/lib/zip.php`. Exports use the new
  class `Zip`. The `export` filter works as before.
- The classes `gettext_reader`, `StringReader`, `FileReader` and
  `CachedFileReader` are gone, with the folder `includes/lib/gettext/`. `__()`,
  `_p()` and `load_translator()` work as before.
- `__()` also translates the singular of a text that has a plural form.
- Modules that ask for comments in an order of their own get it now. Before, the
  Comments module always sorted them by date on the site.
- On the blog, a `Paginator` shows the 404 page if the page number in the address
  doesn't exist. To choose the page yourself, pass it as `$page`. Controllers that
  read page numbers from the path can use the new `Paginator::numbers()`.
- The functions `php_file_tree()` and `php_file_tree_dir()` of the Theme Editor
  are gone.

## 2.15.0 — 2026-12-16

### Fixes

- Thumbnails are stored in one step, so nobody gets a picture that's still being
  written ([#630](https://github.com/chyrp/chyrp/issues/630)).
- The tabs in the admin open the first page that you may use, also if it belongs
  to a module. Before, people who could only moderate comments, for example, got
  "Access Denied" from Manage
  ([#625](https://github.com/chyrp/chyrp/issues/625)).
- The Likes module's cookie has a random value. Before, it was made from the
  visitor's IP address and the time
  ([#629](https://github.com/chyrp/chyrp/issues/629)).
- A post that's limited to other groups no longer disappears from the
  administrator's admin
  ([#622](https://github.com/chyrp/chyrp/issues/622)).
- Saving a post that you can't view afterwards says so.
- Deleting a user says how many of their posts aren't listed, because you can't
  view them or their feather is disabled.
- Shortened titles and texts are never cut inside a character, and their length
  counts characters. Before, a long title in Chinese or Japanese, for example,
  could be empty in the admin
  ([#626](https://github.com/chyrp/chyrp/issues/626)).

### Upgrading

- Administrators see posts in the admin that are limited to other groups, also in
  exports and over XML-RPC. This goes for everyone who has View Private Posts and
  also Edit Posts or Delete Posts. The site itself shows these posts to the same
  people as before.

### For authors of themes and modules

- In the admin, link to a post with `$post.admin_url` instead of `$post.url`. It's
  the same address, except for posts that the visitor can only open in the admin:
  it leads to the page for editing or deleting those.
- If none of core's pages in a tab of the admin is open to the visitor, the tab
  opens the first page that a module adds with `manage_nav`, `write_nav`,
  `settings_nav` or `extend_nav`. A module can choose another page with the
  `admin_determine_action` filter, which gets the tab's name.

## 2.14.0 — 2026-12-16

### Features

- New Contact module, switched off by default: a "Contact" link on every page
  opens a small form, also without JavaScript. Messages are e-mailed to you and
  saved under Manage → Messages. Spam is kept out with a hidden field, a
  minimum time, a limit per visitor and reCAPTCHA if it's on, and messages are
  deleted after 180 days unless you change that
  ([#623](https://github.com/chyrp/chyrp/issues/623)).
- The `delete_user_form` trigger passes the user that's about to be deleted.

### Security

- Thumbnails are limited to sensible sizes. Before, a request could make Chyrp
  create very large images, which takes a lot of memory, and store any number of
  them
  ([GHSA-9958-698v-pqp4](https://github.com/chyrp/chyrp/security/advisories/GHSA-9958-698v-pqp4)).

### Fixes

- An image that doesn't exist shows "Image Not Found" again if the theme asks for
  a width such as `250px`.
- A thumbnail of a very wide or tall image no longer ends in an error if its
  shorter side would be less than one pixel.

### Upgrading

- Thumbnails are stored under new names. `upgrade.php` removes the old ones.
- `no_cache=true` in the address of a thumbnail only skips the stored thumbnail
  and no longer deletes it. A thumbnail is renewed by itself when its original is
  newer.

## 2.13.2 — 2026-12-16

### Security

- The links to the next and previous post leave out drafts that the visitor
  can't view
  ([GHSA-g3c2-jm25-rmf6](https://github.com/chyrp/chyrp/security/advisories/GHSA-g3c2-jm25-rmf6)).
- Guests no longer count as the authors of posts and comments by other guests:
  articles sent in through the Submission module follow the same rules for them
  as any other post, and their comments on those articles wait for approval
  ([GHSA-838j-p9r4-h5xf](https://github.com/chyrp/chyrp/security/advisories/GHSA-838j-p9r4-h5xf)).
- XML-RPC shows, changes and deletes only posts that the user can view in the
  admin
  ([GHSA-m6x3-3783-7q8h](https://github.com/chyrp/chyrp/security/advisories/GHSA-m6x3-3783-7q8h)).
- Tags and categories that are used only on hidden posts aren't shown, and their
  pages say that they're invalid.
- New comments are emailed only to subscribers who can still view the post.
- On a site that guests can't view, trackback addresses no longer show the
  addresses of posts.
- The Cacher module clears its pages when a group's permissions change.

### Fixes

- A template with an `{% if %}` that isn't closed shows an error with its line.
  Before, pages that use it didn't finish loading (#618).
- The edit page of a draft shows its title (#620).
- Adding a post with tags no longer ends in a database error if its author can't
  view it, such as a private post by someone without View Private Posts.
- Subscribers are emailed about a comment even if the moderator who approves it
  can't view the post.

### Upgrading

- Permissions for "own" posts, drafts and comments, such as Edit Own Comments,
  no longer do anything for the guest group. Chyrp can't tell one guest from
  another, so they covered what every guest had sent in. People who should be
  able to change what they wrote need an account.
- Editors that use XML-RPC can only open posts that their user can view in the
  admin. Authors need View Own Drafts to open their drafts.

## 2.13.1 — 2026-12-16

### Security

- Requests for some addresses made Chyrp use all the memory PHP allows. They now
  show the "not found" page
  ([GHSA-r8gf-76v6-vg34](https://github.com/chyrp/chyrp/security/advisories/GHSA-r8gf-76v6-vg34)).
- Error pages in the admin no longer use the public theme's pages
  ([GHSA-qgx6-m9hg-7c5x](https://github.com/chyrp/chyrp/security/advisories/GHSA-qgx6-m9hg-7c5x)).

### Fixes

- The admin on phones: the menu shows which page you're on and its arrow turns
  when it's open. The bookmarklet no longer covers the menu; it's left out on
  phones, where it can't be dragged to a bookmarks bar.
- Modules and feathers on phones: the Enable and Disable buttons are beside the
  name, descriptions use the full width, the details icon is easier to tap, and
  the list of disabled ones is only as long as it needs to be.
- The manage pages on phones: the search field and the list of months fill the
  width of the screen. In the tables, which scroll sideways, titles and names
  wrap only when they'd hide the next column, and dates, authors and other short
  texts stay on one line.
- A very long word in a title no longer makes the manage pages wider than the
  screen.
- The feed of a post that doesn't exist, or that the visitor can't see, shows the
  "not found" page. With the Comments module enabled, it ended in a PHP error
  (#609).
- Two dots in a row in an address or a search, such as `wait...`, no longer show
  a page with only "GTFO." (#613).
- Visits at the same moment, right after the template cache was emptied, for
  example by `upgrade.php`, no longer end in an error (#572).

## 2.13.0 — 2026-12-16

**After updating, run `upgrade.php`, then delete `install.php`.** Updating puts
`install.php` back on your server. Before this version, that could let a
stranger take over your site, see below. If you use the Cacher module, clear its
cache too.

### Security

- `install.php` doesn't run on a site that's already installed. Before, if the
  file was still on the server, anyone could install Chyrp again over a site
  without an `.htaccess` file, as is normal with nginx and Caddy, and choose a
  new administrator's password. If you can't update yet, delete `install.php`
  ([GHSA-qjhc-c8hm-6327](https://github.com/chyrp/chyrp/security/advisories/GHSA-qjhc-c8hm-6327)).
- `includes/lib/gz.php` only serves Chyrp's own scripts and the `.js` files of
  this site's themes. Before, anyone could use it to make the server fetch files
  from FTP addresses, also inside its own network, and to read files in other
  folders named `themes` on the same server if they knew the full path
  ([GHSA-gcpq-2fm7-c7q4](https://github.com/chyrp/chyrp/security/advisories/GHSA-gcpq-2fm7-c7q4)).
- A page's slug can't choose a template outside the theme's `pages` folder.
  This only concerned themes without a `pages/page.twig`.
- Changing a post's category over XML-RPC needs the permission to edit that
  post. Before, the permission to delete it was checked instead.

### Features

- Stylesheets and scripts get a new address when their file changes, so visitors
  don't see an updated site with the old styles. Modules and themes that print
  their own tags can use `asset_url()`, also as a filter in templates (#602).
- The admin has a new design, built on Pico CSS. It follows the system's light
  or dark mode, and a button next to Log Out switches between them. All pages
  fit phones (#255).
- A group's permissions are sorted by what they are about, with columns for
  viewing, adding, editing and deleting (#255).
- Manage Pages shows whether a page is public or private, and the tables in the
  admin show short dates, with the exact time when you point at them (#255).
- The Theme Editor has syntax highlighting, also for Chyrp's template tags, line
  numbers, undo and search (CodeMirror). It uses the full width and marks the
  file you're editing in the list. Folders without files to edit are left out.

### Fixes

- XML-RPC only lists methods that Chyrp has (#595).
- Stardust: the heart below a photo post doesn't get the photo's black frame.
- Posts, pages, comments, settings and all other forms keep backslashes, such as
  in `C:\notes` or `\frac{1}{2}`. Before, one was removed each time you saved.
  Logins and passwords with a backslash keep working, also those set before this
  version
  (#558).
- Every text can be used in a setting. One that ended in `}`, such as a
  description of `frac{1}{2}`, stopped the whole site, and texts such as
  `"quoted"`, `[text]` or `true` came back changed (#606).
- Saving a setting keeps what another request saved at the same time, and
  nobody can read a half-written settings file (#607).
- An empty or damaged `includes/config.yaml.php` gives a message that says so.
- `upgrade.php` works for sites with `?>` in a setting.
- The Theme Editor saves files exactly as they are. Before, saving removed
  backslashes, for example from `"\t"` in a script or `content: "\201C"` in a
  stylesheet, and changed all line endings to the Windows kind. Only a file that
  mixes kinds of line endings gets a single one.
- The Theme Editor doesn't save a file into another theme that was enabled in the
  meantime.
- The list of tags on the write page works with tags such as `C++` or `C:\notes`.
- Like Settings shows texts with quotation marks in full.
- Posts sent by e-mail (EmailBlog) keep their title. The subject password is
  taken out of it in any letter case, also from encoded subjects (#539).
- The text of a new pingback keeps the space between two lines of the page it
  comes from (#596).
- A post with the address `feed` has its own feed, like every other post (#597).
- Cancel no longer asks whether you want to delete your own group (#598).
- Templates can use conditional expressions, such as
  `${ post.pinned ? "Pinned" : "" }` (#600).
- The page that deletes a user also counts and names their drafts, and asks
  what happens to posts, drafts and pages instead of suggesting to delete them.
  A user who only had drafts was deleted without that question, and the drafts
  stayed without an author (#599).
- Saving General Settings keeps a time zone that isn't in the list, such as
  `US/Eastern`, and `UTC` can be chosen (#601).
- The File form starts with the title, like Audio and Photo, and the bookmarklet
  fills in the page's title and a link to the page.
- The bookmarklet's link to a page keeps characters such as `&` and `<` in the
  page's title as they are.
- The permission "Submit Articles" (Submission) is spelled correctly. `upgrade.php`
  corrects it on existing sites.

### For authors of themes and modules

- Themes that print their own `<link>` and `<script>` tags can pass the address
  through `asset_url`, so visitors get changed files straight away. Tags printed
  by `$theme.stylesheets` and `$theme.javascripts` already have it.
- The admin's icons are now elements such as `<span class="icon icon-edit">`
  instead of images. Admin themes from elsewhere keep working, but show only the
  text on the modules' pages until they have styles for `.icon`. You can copy
  them from `admin/themes/default/style.css`. The old images are still there.

## 2.12.1 — 2026-12-16

### Security

- An address can only show the pages that belong to the theme and the enabled
  extensions. Before, on some web servers, anyone could use a prepared address
  to make Chyrp run other PHP files on the server. All versions since 2.5.0
  are affected. With their default settings, Apache refuses such addresses,
  and so does nginx for a site that isn't in a subfolder. Update first if your
  site runs on Caddy, or on a server or proxy that allows encoded slashes in
  addresses. If you can't update yet, have your web server refuse addresses
  with an encoded slash or backslash
  ([GHSA-5v9f-6pp7-fw6c](https://github.com/chyrp/chyrp/security/advisories/GHSA-5v9f-6pp7-fw6c)).

### Fixes

- Links to pages work when another site adds a parameter after the slash, as in
  `/about/?fbclid=abc`. Before, they showed a 404. Addresses like
  `/search/?query=theme` and the links to the next and previous page work with
  parameters too (#592).

## 2.12.0 — 2026-12-16

**Run `upgrade.php` after updating.** It adds a column to the comments and the
two new settings described below. Until you run it, your site doesn't accept
trackbacks or pingbacks.

### Security

- Trackbacks and pingbacks wait for your approval in Manage Comments, where
  they're marked as "Trackback" or "Pingback". Before, anyone could put text
  and a link on your posts this way, also where guests may not comment. Now
  they're refused there. Those already published stay published. To show them
  straight away again, turn off "Hold trackbacks and pingbacks for approval"
  in the comment settings. Edit Comment has one "Approved" status for all of
  them, and exports say which type each comment is
  ([GHSA-6q98-wm5p-6mc6](https://github.com/chyrp/chyrp/security/advisories/GHSA-6q98-wm5p-6mc6)).
- EmailBlog saves posts sent by email as drafts, and keeps only harmless
  HTML. Before, anyone who knew the address and the subject could publish a
  post with scripts in it. To publish them straight away again, turn off
  "Save posts sent by email as drafts" in EmailBlog's settings. These posts
  now belong to the site's first user instead of whoever visited the site
  when the email was fetched, and their addresses no longer contain spaces.
  The settings no longer show the saved password
  ([GHSA-qjh8-rgpv-4f38](https://github.com/chyrp/chyrp/security/advisories/GHSA-qjh8-rgpv-4f38)).
- Importing from WordPress, Movable Type and Textpattern no longer publishes
  what wasn't public. If you imported a site before, check it once:
  1. Open Manage → Posts and look for posts you had in the trash, as drafts,
     scheduled or with a password. Set them to draft or private, or delete
     them.
  2. Open Manage → Pages and look for pages that weren't public on the old
     site. Pages have no setting to hide them, so delete them, after copying
     what you want to keep into a draft.
  3. If you imported from Movable Type with Chyrp 2.7.6 or later, open Manage
     → Users and check the group of the imported authors. Those who could
     create blogs in Movable Type got the same group as the person who ran
     the import, usually Admin. Now they get the default group
  ([GHSA-p674-969p-g28c](https://github.com/chyrp/chyrp/security/advisories/GHSA-p674-969p-g28c)).
- The Theme Editor only opens and saves text files of the current theme.
  Before, someone who may change settings could reach other files
  ([GHSA-mfr2-pp67-8565](https://github.com/chyrp/chyrp/security/advisories/GHSA-mfr2-pp67-8565)).
- The names of a post's options are checked before they're saved. Before, an
  author could add elements to the export of their own post.
- Permissions from an imported groups file need a plain id, links imported
  from WordPress need a web address, and a prepared comment in a WordPress
  export can't get itself approved during the import.
- Names of categories, groups and permissions are shown as text, and
  categories imported from WordPress get a plain address.
- Manage Tags leaves out the tags of posts you may not see.
- Textile can't add styles to text from feeds, submissions and emails.
- Deleting a post from the site, previewing a theme and clearing the cache
  need the security key. Scripts in themes that send `delete_post` to
  `includes/ajax.php` themselves have to send `hash` too, with the value from
  the page's `chyrp-hash` meta tag.
- Error messages no longer name the folders on the server.
- Akismet is asked over an encrypted connection.

### Fixes

- Denying, approving or marking several comments as spam clears their posts
  from Cacher's cache.
- The Photo feather no longer looks up Flickr pages for the bookmarklet, which
  had stopped working. Pictures opened by their own address still work.
- A failed write to Memcache no longer ends the page, and a link to an
  aggregate that doesn't exist shows an error.
- Sites on MySQL or MariaDB with a table prefix show their pages again when
  Categorize is enabled. Since 2.7.8 they showed a database error
  ([#567](https://github.com/chyrp/chyrp/issues/567)).
- The comments feeds are sent as feeds instead of web pages, also from
  Cacher's cache, so services that add scripts to web pages leave them
  alone. A feed without comments no longer dates from 1970
  ([#576](https://github.com/chyrp/chyrp/issues/576)).
- New installs leave XML-RPC support off. If you write with an external
  blog editor such as MarsEdit, turn on "Enable XML-RPC Support" in the
  content settings. Existing sites keep their setting, and pingbacks from
  other sites don't depend on it
  ([#578](https://github.com/chyrp/chyrp/issues/578)).
- Stardust's link for external blog editors (`rel="EditURI"`) is only there
  when XML-RPC support is on, and `includes/rsd.php` answers 404 when it's
  off. Theme authors can do the same by putting the link between
  `{% if site.enable_xmlrpc %}` and `{% endif %}`. The `pingback` link
  stays, because pingbacks don't depend on the setting
  ([#581](https://github.com/chyrp/chyrp/issues/581)).

## 2.11.3 — 2026-12-16

### Security

- XML-RPC only takes a number for how many recent posts to return. Before,
  anyone who may add posts or drafts could read the whole database. If you
  can't update yet, turn off XML-RPC support in the settings
  ([GHSA-hpv2-3m85-cfhr](https://github.com/chyrp/chyrp/security/advisories/GHSA-hpv2-3m85-cfhr)). Errors in XML-RPC requests are logged instead of
  being sent with file paths and queries.
- The feed of all comments leaves out comments on posts the visitor can't
  see, approving, denying and marking comments as spam needs the Edit
  Comments permission, and Cacher no longer shows a guest's comment to
  others while it awaits moderation
  ([GHSA-jf62-xrrj-ccjv](https://github.com/chyrp/chyrp/security/advisories/GHSA-jf62-xrrj-ccjv)).
- The form for editing a comment on the site shows the commenter's name,
  website and e-mail address as text. Before, a prepared name could run a
  script for the moderator who clicked Edit
  ([GHSA-8m5p-v38g-x2m8](https://github.com/chyrp/chyrp/security/advisories/GHSA-8m5p-v38g-x2m8)).
- Submission saves only harmless HTML, always as a draft Text post, and
  takes nothing but the title, the text, the name and the e-mail address
  from the form. Before, a submission could contain scripts. Look through
  drafts that came in through Submission before opening them on the site
  ([GHSA-4rff-vmjx-4x23](https://github.com/chyrp/chyrp/security/advisories/GHSA-4rff-vmjx-4x23)).
- The Theme Editor no longer prints part of the page's address. Before, a
  prepared link could run a script in the admin area
  ([GHSA-h568-w2q2-38jq](https://github.com/chyrp/chyrp/security/advisories/GHSA-h568-w2q2-38jq)).
- Text shown as text in a post, such as `&lt;em&gt;`, stays text when the
  post is edited and saved, and in lists with both Read More and SmartyPants
  enabled. Before, it became HTML, which could bring back what had been made
  harmless in posts from feeds and submissions. The forms for pages,
  comments, bios, the site's description, aggregates and theme files keep
  their texts the same way
  ([GHSA-63qm-9mpv-2j3m](https://github.com/chyrp/chyrp/security/advisories/GHSA-63qm-9mpv-2j3m)).

### Fixes

- Submitting a post, or opening Write, for a feather that isn't enabled
  shows an error page instead of a fatal error
  ([#544](https://github.com/chyrp/chyrp/issues/544)).
- Write shows the first feather's own options after another feather was
  disabled ([#542](https://github.com/chyrp/chyrp/issues/542)).
- Cacher leaves out the pages listed under Exclude URLs, given as paths or
  as full addresses ([#546](https://github.com/chyrp/chyrp/issues/546)).
- A theme with a `style.css` in its main folder keeps the stylesheets that
  modules add ([#547](https://github.com/chyrp/chyrp/issues/547)).
- Categorize removes its categories from the database when you choose that
  while disabling it ([#549](https://github.com/chyrp/chyrp/issues/549)).
- Errors in templates no longer log two extra PHP warnings
  ([#550](https://github.com/chyrp/chyrp/issues/550)).
- Aggregator's image functions find pictures whatever the order of their
  attributes, and decode entities in their addresses
  ([#553](https://github.com/chyrp/chyrp/issues/553)).
- `Trigger::remove()` removes actions, so extensions can use it
  ([#548](https://github.com/chyrp/chyrp/issues/548)).
- Export writes posts, pages and comments so that importing them gives back
  exactly the same texts. Entities such as `&nbsp;` made the file impossible
  to import, and escaped text such as `&lt;i&gt;` came back as a tag
  ([#554](https://github.com/chyrp/chyrp/issues/554)).
- Submission's form works again: it sends the security key, and its heading
  and button have their texts ([#545](https://github.com/chyrp/chyrp/issues/545)).
- Feeds stay valid when a post, a title or a name contains entities such as
  `&nbsp;`, and text shown as text on the site, such as `&lt;i&gt;`, stays
  text in feed readers ([#551](https://github.com/chyrp/chyrp/issues/551)).
- The Theme Editor doesn't open files that aren't saved as UTF-8. Saving
  them damaged their accented characters.
- Lists keep typographic quotes before the Read More link when SmartyPants
  is enabled, and elements left open at that point are closed.

## 2.11.2 — 2026-12-16

### Security

- The addresses and texts filled into post forms, the Source in the links
  of Photo and Link posts, and post titles in links, images and feeds are
  always treated as text, and the addresses in Chat posts can't be scripts.
  Before, a prepared link to the bookmarklet's window, or the Source,
  Alt-Text, title or dialogue of a post, could run a script
  ([GHSA-g843-q93g-qxxc](https://github.com/chyrp/chyrp/security/advisories/GHSA-g843-q93g-qxxc)).
- Aggregator never reads the text of a feed as part of an aggregate's
  Post Attributes. Before, a feed could run PHP functions on the server if
  the attributes used `feed[...]`. Post Attributes can now only call the
  functions listed in their help; Manage → Aggregates shows which
  aggregates use others, whose values are left empty
  ([GHSA-766m-22rx-4379](https://github.com/chyrp/chyrp/security/advisories/GHSA-766m-22rx-4379)).
- Aggregator saves only harmless HTML from a feed: text, lists, quotes,
  code, tables, links and images. Before, a feed could put scripts into
  posts. Embedded players, styles and most classes are left out too. Posts
  already added from feeds aren't changed
  ([GHSA-5v26-2jm6-9wfx](https://github.com/chyrp/chyrp/security/advisories/GHSA-5v26-2jm6-9wfx)).
- Aggregator reads feeds only from public web addresses, also when a feed
  redirects. Feeds on a private network no longer work; Manage →
  Aggregates shows which feeds couldn't be read (GHSA-5v26-2jm6-9wfx).
- What a visitor sends with a form can't end up in posts added from feeds,
  and the names and addresses of aggregates are shown as text in the
  admin.

### Fixes

- `feed[...].attr[...]` and more than one `feed[...]` in a value work in
  Aggregator's Post Attributes.
- Settings → Like works again on PHP 8. The page stopped with an error
  before its Update button, so the Likes module's settings couldn't be
  changed (#536).
- Pages can be dragged into a new order, or under another page, on
  Manage → Pages again (#538).
- The bookmarklet's window opens on the first feather for ordinary pages,
  and on File or Photo only for files and images (#541).

## 2.11.1 — 2026-12-15

### Security

- Tags stored with a post are never taken for the path of a file. Before,
  a user who may write posts could make Chyrp show values from files on
  the server, such as its settings, as tags; and malformed tags could stop
  every page that loads them
  ([GHSA-9mcr-mrjj-vmjw](https://github.com/chyrp/chyrp/security/advisories/GHSA-9mcr-mrjj-vmjw)).

### Fixes

- Renaming a tag in Manage → Tags renames it on every post that has it.
  Before, most tags kept their old name although the page said "Tag
  renamed."; it now also says when no post has the tag (#521).
- Tags such as `a: b`, `#1` or `- dash` are no longer lost when a post is
  saved, and tags in quotes keep their quotes (#524).
- The file of an avatar is deleted when the avatar is removed or replaced,
  or when its user is deleted, unless another user, a post or a page still
  uses it. Before, the image stayed available at its old address (#532).

## 2.11.0 — 2026-12-15

### Security

- Related posts (`post.list_related`, which the bundled themes don't use)
  no longer put a post's tags into the database query as they are. A user
  who could tag posts could change the query that way. The list also
  leaves out drafts and private posts the visitor can't see, and matches
  any of the post's tags instead of only the last one.
- HTML is removed from tag names however a post is tagged, including by
  dragging tags, tagging several posts at once and renaming a tag, and from
  names stored earlier. Tag names and addresses are also escaped where
  they're shown. A user who could write or edit posts could run scripts in
  the browser of anyone who saw the tag, including administrators.
  If your own theme prints `$tag.name`, use `${ tag.name | escape }`.
- Liking and unliking a post need the Like Posts and Unlike Posts
  permissions, and a post the visitor can see. Anyone who could view the
  site could like any post, including drafts and private posts.

### Fixes

- The XML-RPC library no longer raises two deprecation notices on
  PHP 8.5 and later each time it's loaded (#495).
- XML-RPC requests and pingbacks no longer raise deprecation notices on
  PHP 8.4 and later while they're read, and messages over 256 KB no
  longer raise a warning (#496).
- Setting or changing a password, adding or editing a user without a
  name, bio or avatar, and database queries with an empty value no longer
  raise deprecation notices on PHP 8.1 and later (#497).
- XML-RPC responses and the pingbacks Chyrp sends no longer raise
  deprecation notices on PHP 8.2 and later (#499).
- Links to chyrp.net (Get More Feathers/Modules/Themes, the installer's
  and upgrader's help links, extension pages, and the generator of feeds,
  exports and RSD) use https. Exports keep their
  `http://chyrp.net/export/1.0/` namespace, so older exports still import
  (#478).
- A post's or comment's Edit and Delete links keep working inline after
  Cancel or Save in the inline editor, instead of going to the admin
  pages (#476).
- With Reload Comments on, new comments keep appearing after the inline
  comment editor is cancelled or fails to load. Before, they stopped until
  the page was reloaded (#510).
- New comments also keep appearing after a comment is deleted with its
  Delete link (#516).
- Editing or deleting a comment that doesn't exist says it wasn't found,
  instead of reporting that it was updated or deleted (#515).
- Deleting a user and choosing to delete their pages deletes them, without
  a PHP warning; it used to keep them all. Other users' pages that were
  under one of them move to the top level (#489).
- Deleting a user and choosing to move their posts or pages to another
  user moves them; they used to stay with the deleted user. The deleted
  user's comments and likes are also detached from the account, as
  intended (#507).
- A permalink to a post ID that doesn't exist, or that the visitor can't
  see (`/?action=id&id=…`), shows the 404 page instead of redirecting to
  `//` with two PHP warnings (#490).
- An ID that isn't a number, as in `/?action=id&id=abc`, finds nothing
  instead of the newest post, page, comment, user or group (#505).
- Adding a comment from a form without a `parent_id` field, and updating
  a comment without a `status` field, no longer raise PHP warnings
  (#491).
- Updating a comment without a timestamp, or with an empty one, keeps its
  date instead of moving it to the time of the update, and no longer
  raises a PHP warning (#503).

## 2.10.0 — 2026-12-15

### Fixes

- More Options in the inline post and comment editors opens and closes
  in a fifth of a second instead of more than half a second, and without
  animation for visitors who have reduced motion turned on. Clicking Reply
  on a comment scrolls to the comment form just as quickly, instead of
  taking a second (#477).
- A link to a post or page that doesn't exist shows the theme's 404 page
  with status 404, instead of an empty page with status 200 (#479).
- Saving User Controls in a theme whose form has no Bio, Full Name or
  Website field no longer raises a PHP warning, and keeps the stored
  value (#480).
- The theme's page list (Stardust's sidebar) leaves out private pages for
  visitors whose group can't view them, instead of listing a title that
  leads to "Access Denied" (#482).

### Features

- The bundled theme is now Stardust+ 2.0: Stardust rebuilt on Simple.css,
  keeping its look: the black header, Palatino headings, plum and navy
  accents and dark comment blocks. It follows the system's light or dark
  mode, and a button in the header switches between them and remembers
  the choice. The layout fits phones without scrolling sideways, and the
  inline editors, comments and audio and video players fit both modes and
  all widths. Its footer reads "Stardust+ theme © (year) Chyrp". It stays
  in `themes/stardust`, so sites that use it keep it after upgrading
  (#475).
- Loading the next page of posts in place is built in: Settings → Content
  has a Next Page choice between separate pages, loading on click and
  loading on scroll. It replaces the Cascade module. `upgrade.php` keeps
  a site's choice (Cascade with Automatic on becomes loading on scroll,
  without it loading on click), then disables and deletes the module
  (#484).
- User Controls can remove an uploaded avatar: a `remove_avatar` field
  clears it, and the Gravatar shows again if it's turned on. Stardust's
  User Controls has an Avatar field to upload one, with a Remove this
  avatar box once there is one (#481).

### For developers

- Stardust's `screen.css` is replaced by `simple.css` (Simple.css, copied
  by `npm run build`) and `stardust.css`. Its templates use `header`,
  `main`, `aside`, `article` and `footer` with the same ids and classes as
  before. A copy of Stardust with changes to `screen.css` needs them moved
  to `stardust.css` (#475).
- Each Stardust page has one `h1` naming what it's about: the post title
  on a post's own page, the page heading elsewhere, and the site title on
  the front page and on posts without a title. Elsewhere the site title is
  a `p`, and the sidebar headings are `h2`. Styles attach to `.site_title`,
  `.site_description`, `.post .title` and `#sidebar h2`, so custom CSS that
  targets `body > header h1` or `#sidebar h1` needs updating (#475).
- When an inline edit is saved or cancelled, the redrawn post sees the
  page's `route.action`, so a feather template can tell whether it's on the
  post's own page, as it can when the page first loads (#475).
- `delete_dir()` is rewritten: the old version was GPLv2 code, which an
  MIT-licensed Chyrp can't include. It works as before, and returns `false`
  without a warning when the folder doesn't exist (#483).
- Files that only Chyrp's own code loads have moved: `includes/error.php`
  and `includes/feed.php` to `includes/pages/`,
  `includes/interface/Feather.php` to `includes/class/Feather.php`, and
  the template engine (`includes/class/Twig.php` and `includes/class/Twig/`)
  to `includes/lib/twig/`. An extension that `require`s one of them by path
  needs the new path. No URL changed (#486).
- `includes/helpers.php` is split by topic into `includes/helpers/`
  (`errors.php`, `i18n.php`, `time.php`, `text.php`, `content.php`,
  `security.php`, `http.php`, `pingbacks.php`, `uploads.php`,
  `extensions.php`). The functions are unchanged and `helpers.php` still
  loads them all. The database index functions (`add_index()`,
  `add_url_index()`, `shared_urls()` and the others the installer and
  upgrader use) are now in `includes/helpers/schema.php`, which
  `helpers.php` doesn't load: code that calls them outside `install.php`
  and `upgrade.php` needs to `require` it (#487).

## 2.9.0 — 2026-12-15

### Fixes

- Two posts, or two pages, never get the same slug. Before, a title such
  as "Foo 2" could get the slug of the second "Foo", and editing a slug to
  one already in use was accepted, which left one of them unreachable.
  A taken slug now gets the first free number (`-2`, `-3`, …), also when
  it's edited. `upgrade.php` adds unique indexes on the URLs of posts and
  pages; if some already share one, it lists them by ID instead, so that
  you can change their slugs and run it again (#464).
- Categorize: adding or editing a category whose URL another category
  already has (such as "Foo" next to "foo") shows a warning on the form
  instead of a database error (#465).
- Attachments: deleting an attachment, or a post or page with Clean Up on,
  keeps the file when another attachment still uses it. Before, the other
  attachment was left pointing to a missing file (#466).
- On PostgreSQL and SQLite, usernames work in any letter case, as they
  already did on MySQL: "Admin" can't be registered or added next to
  "admin", and logging in as "ADMIN" works. If two accounts already
  differ only in letter case, each still logs in with its exact username,
  and `upgrade.php` lists them so that you can rename one; it then adds
  indexes that keep usernames and e-mail addresses unique in any letter
  case (#467).
- On PostgreSQL and SQLite, the author page, the `author:` search keyword,
  the group search in the admin area and post URLs with the author's
  username also find a username in any letter case (#472).

### Features

- Logging in and Lost Password take the e-mail address as well as the
  username, in any letter case. The username is looked up first, so a
  username that contains `@` still works. XML-RPC clients can log in with
  the e-mail address too (#462).
- E-mail addresses are unique: registration, Controls and Add/Edit User
  refuse an address another account already uses, and a username that is
  another account's address. `upgrade.php` adds a unique index on the
  address. If accounts on your site share an address, it lists them
  instead; change or delete those accounts under Manage → Users and run
  `upgrade.php` again. A user imported with an address that's already
  taken is imported without one (Chyrp), or their posts go to the account
  that has it (MovableType) (#462).

### For developers

- `User::authenticate()` accepts an e-mail address as well as a username.
  A module that calls it and then loads the user by login should call
  `User::check()` instead, which returns the account the password matched
  (#462).
- On MySQL, a `null` value in a query's parameters is stored as `NULL`,
  as on PostgreSQL and SQLite. Before, it was stored as an empty string
  (#464).

## 2.8.0 — 2026-12-14

### Sitemap

- A new bundled module, Sitemap, serves an XML sitemap for search engines at
  `/sitemap.xml` (or `/?action=sitemap` without clean URLs). It lists the
  site's address, public posts and the public pages shown in the page list,
  whoever asks for it. Sites with more than 50,000 addresses get a sitemap
  index. Enable it under *Extend*; other modules add their own addresses
  with the `sitemap_urls` filter (#459).

## 2.7.11 — 2026-12-14

### Fixes

- Deleting a draft also deletes its comments, likes and uploaded files, as
  deleting a published post does (#445).
- Deleting a user with their posts deletes all of them, including their
  drafts and their posts of feathers that are now disabled, with their
  comments and likes (#448).
- A theme's links into a module (`{% url "..." in Module %}`) follow the
  module when it's enabled or disabled. Before, they kept pointing where
  they did when the template was cached, and disabling the module broke
  the page until the cache in `includes/caches/` was cleared. `upgrade.php`
  clears that cache, so templates cached by an older version are compiled
  again (#450).
- On a page of a module's own section of the site (a controller with a
  base path), the theme's link to the page's feed has the full address.
  Before, the section's path and a slash were missing from it (#452).
- An address that names an internal part of Chyrp's code instead of a page
  (such as `/key_regexp/`) shows the "Not Found" page. Before, it ended in
  a PHP error with status 200. Modules with their own section of the site
  get the same protection without keeping a list of their own (#453).

### For developers

- `valid_key($_POST)` (or `$_GET`) checks a request for the visitor's
  security key. Core and the bundled modules use it in place of comparing
  `$_POST['hash']` with `$config->secure_hashkey` themselves; modules that
  still do that keep working (#454).

## 2.7.10 — 2026-12-14

### Security

- An ID sent as a list (such as `id[0]=…` in a link or a form) can no longer
  become part of a database query. Anyone, without logging in, could run SQL
  through a post's permalink, a comment form and many other pages, and read
  any data in the database, including password hashes and the sessions of
  logged-in users. A list ID now finds nothing, unless it's a lookup by a
  single column, and deleting a post, page, user or comment deletes the one
  whose permissions were checked; before, a writer could delete other
  people's posts and comments that way.
- The preview on the Write and Edit pages is only available to users who
  may write or edit posts, pages or comments. Before, anyone who could view
  the site could use it, and with the Video feather on that let them make
  the server request any address (fixed in 2.7.9 by removing AutoEmbed).
- Reordering the feathers on the Write page needs permission to write
  posts, and only changes their order. Anyone could change which feathers
  were enabled that way. Moving and reordering pages needs Edit Pages, and
  Reorder Pages takes the security key and no longer saves the pages'
  formatted text over their own.
- XML-RPC's `metaWeblog.getPost` only returns posts the user may edit;
  anyone who could write posts could read other users' drafts and private
  posts with it. Showing a single comment over AJAX only shows comments the
  visitor may see, not spam, comments awaiting moderation or comments on
  drafts and private posts. `mt.getPostCategories` likewise only answers
  for posts the user may edit.
- Saving and deleting comments, the bulk comment actions, adding and
  editing categories, tagging posts by dragging tags and organizing pages
  by dragging them take the security key, like every other action that
  changes content.
- Manage Aggregates needs permission to add, edit or delete aggregates.
- Enabling and disabling extensions by dragging them on Extend needs
  Toggle Extensions and the security key, like the Enable and Disable
  links; Change Settings was enough before.
- A post loaded once with its drafts, or read from a search, is no longer
  handed to later code in the same request that may only see public posts.

### Fixes

- Comments sent for a post that doesn't exist are refused, instead of
  being stored without a post or failing with a database error.
- Enabling a module or feather gives the permissions it adds to the groups
  that may both enable extensions and edit groups, such as Admin, so the
  administrator can use it straight away instead of ticking them in
  Manage → Groups first (#439).
  Permissions of extensions you enabled earlier are left as they are;
  check them in Manage → Groups.
- Editing a comment no longer fails on MySQL and MariaDB in strict mode,
  and no longer turns off its author's notifications of replies. Edit
  Comment has a checkbox for them (#441).

## 2.7.9 — 2026-12-14

### Removed

- The Dropbox module (#410). Dropbox retired the API it used in 2017, so it
  couldn't connect or import posts. Run `upgrade.php`: it disables the
  module, removes its setting and deletes its folder.

### Fixes

- Video posts play YouTube and Vimeo links again, including `https://` and
  `youtu.be` ones, through the services' current players, which fill the
  content width at 16:9. Existing posts get the new player without being
  edited (#264).
- Video posts no longer embed Flash players for other sites, which no browser
  plays: a link to another site shows as a link, and older posts with such an
  embed link to their video instead of showing an empty box. To embed a video
  from another site, paste the embed code from its Share or Embed button. The
  bundled AutoEmbed library is removed (#432).
- The WordPress Post Types Importer no longer stops with a fatal error at a
  video post; it imports it as a Video post (#435).
- **PostgreSQL:** `upgrade.php` no longer destroys the groups, posts and
  users tables (#427). If you ran it on a PostgreSQL site before, restore
  those tables from a backup.
- On PostgreSQL and SQLite, a new site gets the index that finds due
  scheduled posts right away, and `upgrade.php` no longer reports adding it
  on every run (#428).
- Stardust shows a Reply link on comments when nested comments are on, so
  visitors can reply to a comment (#309).
- Fetching a remote address no longer raises a deprecation notice on
  PHP 8.5 and later, which `upgrade.php` showed while upgrading (#386).
- The last account that can manage users can no longer be deleted (#298).
  Before, an admin could delete their own account and leave the site with
  nobody able to manage users.
- The site also can't lose its last user manager by moving that account to
  another group, by taking Edit Users away from its group, or by deleting
  that group (#405).
- A group can be created or saved with no permissions ticked; before, that
  was an error (#423).
- Deleting a group removes its permissions too (#422). Run `upgrade.php` to
  clear those left by groups deleted before.
- Loading posts, pages, users, groups and attachments no longer raises
  "dynamic property" deprecation notices on PHP 8.2 and later (#336).
- Posts, pages and comments no longer raise "implicitly nullable"
  deprecation notices on PHP 8.4 and later (#409).
- Listing or deleting posts, pages, users, groups, comments and attachments
  no longer raises a `get_class()` deprecation notice on PHP 8.3 and later
  (#411).
- Pages no longer raise hundreds of "dynamic property" deprecation notices
  from settings, modules, feathers and the theme on PHP 8.2 and later (#407).
- Dates are formatted without `strftime()`, which PHP 8.1 deprecated
  (#414). They look the same; month and day names follow the site's
  language when PHP's intl extension is installed, and are in English
  otherwise.
- No more deprecation notices on PHP 8.1–8.6 from sessions (#415), the
  bundled php-gettext (#416), empty values in a few places (#417) and the
  Tags module's sorting (#418). The site's pages and the admin raise none.

## 2.7.8 — 2026-12-14

### Requirements

- Chyrp now needs PHP 8.3 or newer (#394). PHP 7.4 to 8.2 are no longer
  supported; on older PHP, the site, the installer and the upgrader say so.

### Fixes

- Chyrp works on PostgreSQL and SQLite again, with every bundled module and
  feather, and both are now tested on every change alongside MariaDB (#316).
  The fixes are listed below.
- Sessions work on SQLite and PostgreSQL (#369). Before, every request
  warned that session data couldn't be read, and logging in didn't stick.
- The Likes module can be enabled on SQLite (#368). Before, it failed with a
  database error.
- Installing on PostgreSQL no longer stops at the users table (#367).
- On PostgreSQL, modules with their own tables (Attachments, Comments,
  Categorize, Likes) can be enabled again after being disabled (#375).
- The Categorize module can be enabled on PostgreSQL (#376).
- Comments can be added on PostgreSQL, and on MySQL servers whose SQL mode
  rejects zero dates (#378).
- With the Categorize module enabled, pages load on PostgreSQL (#383).
- The Likes module can be enabled again on PostgreSQL after being disabled
  (#372).
- The archive's year and month list works on PostgreSQL and on MySQL with
  `ONLY_FULL_GROUP_BY`, MySQL's default (#201).
- The Dropbox module no longer stops PHP when it's enabled on Linux (#380).
  Dropbox has shut down the API it uses, so it still can't fetch posts.
- SQLite and PostgreSQL connections no longer raise deprecation notices on
  PHP 8.5 and later (#335).
- With the Categorize module enabled, pages load on MariaDB with
  `ONLY_FULL_GROUP_BY` in its SQL mode (#391).
- Liking a post you already like no longer shows a database error (#118).
- On MySQL and MariaDB, posts, pages and comments can contain emoji and
  other 4-byte characters (#381). Chyrp now connects and creates its tables
  as utf8mb4. Run `upgrade.php` to convert an existing site's tables. It
  converts the tables of Chyrp and its bundled modules only: convert the
  existing tables of other modules by hand
  (`ALTER TABLE … CONVERT TO CHARACTER SET utf8mb4`). Other software's tables
  in the same database aren't touched.

## 2.7.7 — 2026-12-13

### Fixes

- Pingbacks show the linking page's title as their author, linked to the
  page, instead of no name (#358).
- The Chyrp users import keeps each user's avatar, and accounts waiting for
  approval stay unapproved (from @babyakd's #312).
- Pingbacks from pages served over `https://` are accepted (#361). Before,
  they always failed because the source address was mangled.
- Saving a draft, private, scheduled or registered-only post no longer
  sends trackbacks and pingbacks (#362), which gave its title and an
  excerpt to the sites it linked to. They're sent when the post becomes
  public, including when a scheduled post goes live. The edit form's
  Trackbacks field shows the addresses a post is waiting to send.
- Scheduled posts go live on sites with the Categorize or Aggregator module
  too. They're now published on any page visit once their time has come.
- The posts table has an index on status and date, so looking for due
  scheduled posts on each page visit stays quick. Run `upgrade.php` to add
  it to an existing site.

### Contributors

Thanks to @babyakd for #312, whose avatar and approval handling for imported
users is part of this release.

## 2.7.6 — 2026-12-13

### Security

- On MySQL and MariaDB, a user's stored password hash no longer works as
  their password. Anyone who had the hashes, for example from a backup or
  an export, could log in as any user that way. Passwords stored in plain
  text, which only that check accepted, no longer work either; those users
  can set a new one with Lost Password.
- A user's website is kept only as an `http` or `https` address, and admin
  pages escape it. A registered user could save a website that ran a
  script for an administrator on Delete User or Manage Users. Run
  `upgrade.php` to clean websites that are already stored.
- Pingbacks are refused for posts whose comments are closed, private or
  for registered users only, and for posts that aren't public. Anyone who
  linked to a post could add a comment to it however its comments were
  set, and pingbacks to drafts and private posts were accepted.

### Fixes

- With nested comments on, a reply to a reply is listed under the comment
  it answers, not after later comments (#310), and exporting posts with
  comments no longer fails (#346).
- Importing a Chyrp export with comments no longer fails on PHP 8 (#306).
- Importing a Chyrp posts export no longer stops at the first post on
  PHP 8 (#344).
- With the Comments module on, Chyrp and WordPress imports save each
  comment on its post with its author, status and dates (#313). Before,
  the import stopped at the first comment on MySQL/MariaDB, WordPress
  comments were left out, and Chyrp comments lost their edit dates.
- Visitors whose IPv4 address is 128.0.0.0 or higher, such as 192.168.x.x,
  can comment on MySQL and MariaDB again instead of getting a Database
  Error (#300). Commenters' addresses are now stored as text, so IPv6
  addresses are kept too. Run `upgrade.php` to convert the addresses of
  existing comments.
- Users imported from a Chyrp `users.yaml` export or a MovableType
  database get their bio, website, group and join date in the right
  fields, and can log in with their old password (#272). MovableType users
  are no longer left unapproved. MovableType users without a password of
  their own, such as commenters who signed in through another service,
  need Lost Password to set one. MovableType authors who could create
  blogs join the importing administrator's group, so check their
  permissions in MovableType before importing.
- Comments imported from a Chyrp export keep their IP address and user
  agent (#347).
- Posts and pages imported from a Chyrp export keep the date they were
  last edited (#348).
- Trackbacks work again (#323). Every trackback got an error page ("Route
  was initiated without a Controller") and nothing was saved. A trackback
  is now saved as a comment credited to the sending blog's name and
  linked to its URL, and the sender gets the trackback response instead
  of a redirect. A repeated trackback from the same URL is refused, and
  so is one to a post that visitors can't see, such as a draft, or whose
  comments aren't open. Trackbacks are shown without moderation, whatever
  the Default Comment Status; to stop them, turn off Enable Trackbacking
  in Settings → Content.
- A page imported without edits no longer shows as edited at the time of the
  import (#356).

## 2.7.5 — 2026-12-13

### Security

- Uploaded files are served with `X-Content-Type-Options: nosniff` on
  Apache with mod_headers, so browsers don't treat them as a different type
  of file than the server says. On nginx, add the `uploads/` location block
  from the README, which also stops scripts there from running.
- Changing a password ends the account's other sessions, so anyone else
  logged in as that user is logged out. This covers User Controls, Edit
  User and Lost Password links; the session that made the change stays
  logged in. Run `upgrade.php` so this also covers sessions that were
  already logged in before the upgrade.

### Attachments

- The Attachments module has a Manage → Attachments page (#334). It lists
  attachments newest first with their size and what they're attached to,
  searches file names and types, and deletes through the usual
  confirmation page. A new Manage Attachments permission controls it;
  groups that can change settings get it when the module is installed, or
  when `upgrade.php` runs on a site that already has the module. Its
  holders can delete any attachment, including ones whose post or page is
  gone.
- A Clean Up setting under Settings → Attachments, off by default, deletes
  attachments and their files when the post, page or other item they're
  attached to is deleted.

### Gravatar

- Gravatar support is built in (#325). Settings → Users turns it on or off
  and picks the image Gravatar shows for addresses it doesn't know. It is on,
  with the mystery-person image, after installing or upgrading.
- Stardust shows a small avatar next to comments by registered users: their
  own avatar, or their Gravatar if they have none and Gravatar is on.
- Themes get `user.gravatar`, the user's Gravatar address
  (`https://www.gravatar.com/avatar/` and the hash of their e-mail; add
  `?s=24&d=identicon` or similar), as chyrp.net's Gravatar module gave it. It
  is empty with Gravatar off. `user.avatar` now follows the setting too: it
  gives the user's own avatar, else their Gravatar if Gravatar is on, else
  nothing, and uses https.
- The `gravatar` filter (`email | gravatar(size)`) uses https too, gives
  nothing with Gravatar turned off, and uses the default image from
  Settings → Users (#329).

### Attachments

- New bundled module, Attachments (#324): chyrp.net's model for attaching
  uploaded files to other content, which its forum and extension directory
  use. It has no pages of its own: other modules store files with
  `Attachment::upload()`, and themes show `attachment.thumbnail` and
  `attachment.delete_link`. `Attachment::add()` still attaches a file that
  is already in the uploads directory, as before, but now refuses one the
  settings don't allow and leaves that file in place, so callers that use
  `upload()` and then `add()` should switch to `Attachment::upload()`.
- Settings → Attachments sets the file types that can be attached (common
  images, PDF, text and zip by default) and the largest file size (10 MB by
  default). Types that web servers run as code are never allowed.
- Deleting an attachment goes through a confirmation page and needs the
  security key. The old module deleted on a plain link, which any other site
  could trigger. Stored paths, thumbnails and deletion stay inside the
  uploads directory.
- A site that used chyrp.net's copy can replace `modules/attachments` with
  this one. Its `attachments` table and files keep working, and the
  settings start at their defaults: add the other file types it accepted
  (such as `rar` or `patch`) under Settings → Attachments.

### Fixes

- `upgrade.php` no longer fills its output with deprecation notices from
  the database classes on PHP 8.2 and later ("Creation of dynamic property
  SQL::$host" and the like for every query, and "Returning a value from a
  constructor" on PHP 8.6) (#319).

### Upgrading

- `upgrade.php` adds every setting a fresh install has, with the install's
  defaults (#320). Sites upgraded from 2.5 or earlier lacked some, such as
  `cookies_notification`, and showed "Undefined property: Config::$…"
  warnings on every page. The Comments upgrader adds
  `allow_nested_comments` and the module's other settings, and a new
  reCAPTCHA upgrader adds its keys. Run `upgrade.php` again on a site that
  was already upgraded to add what's missing.
- A site old enough to lack the email activation and registration captcha
  settings gets both switched off, as on a fresh install, rather than on.
  Turn them on under Settings → Users.
- The Comments upgrader no longer erases a configured Akismet API key, and
  removes the obsolete `defensio_api_key` even when it's empty.

## 2.7.4 — 2026-12-13

### Security

- Text from the search box can no longer become part of a database query,
  which let anyone, without logging in, run SQL through the public search
  and read data from the database. A search term of the form `name:value`
  used `name` as a column name without checking it; now it only filters on
  a real column (on posts, other names search post attributes, as before).
  On MySQL and MariaDB, a value that contained the name of another query
  parameter could also end up outside its quotes; parameters are now
  filled in all at once, and a condition value is only left unquoted when
  it is a bare parameter name.
- `upgrade.php` refuses a security key that isn't a non-empty piece of
  text, in case the config's `secure_hashkey` was edited into something
  else.

## 2.7.3 — 2026-12-13

### Security

- Forms and AJAX actions no longer accept POSTs sent from other sites. A
  page that a logged-in user visited could change their password or email
  under User Controls (taking over the account), delete posts and comments,
  enable or disable modules, moderate comments, upload images, or log them
  into another account. Requests whose Origin or Referer names another site
  are now refused, and the session cookie defaults to `SameSite=Lax`. The
  admin links that enable or disable modules and feathers, switch themes,
  delete tags or categories, and delete all spam now carry the security key
  and don't work without it.
- The security key in forms and admin links is now different for each
  logged-in session. It used to be the same for everyone, and authors could
  see it, so they could send an administrator a link that acted for them.
- `upgrade.php` asks for the site's security key before it upgrades. Anyone
  could run it before.
- The Cacher module no longer caches pages for logged-in visitors, or serves
  them cached pages. A page cached while someone was logged in, showing
  their name, edit links and security key, could be served to anyone.
- The Extension Manager module is removed. When enabled, it let anyone,
  without logging in, make the server download and unpack code from any
  address into `modules/`. It relied on the chyrp.net extension API, which
  no longer exists.

### Upgrading

- Run `upgrade.php`, entering the `secure_hashkey` value from
  `includes/config.yaml.php` when it asks: it disables the Extension Manager
  and deletes `modules/extension_manager`. If you upgrade by copying files over the old
  ones and don't run it, delete that folder yourself.
- POSTs whose Origin or Referer doesn't match your site are refused. Make
  sure the Chyrp URL and website URL under Settings match the address
  visitors use, including `https://`. The `www.` and bare forms of a
  hostname count as the same site. Other hostnames of the site, and proxies
  that change the Host header, work as long as one of those settings names
  the address visitors use.

## 2.7.2 — 2026-12-13

### Security

- A commenter's website can no longer add markup or script to their name's
  link. Only http and https addresses are kept and linked, and the link is
  escaped, which also makes comments already stored safe. Before, any
  visitor who could comment was able to run script in the browser of
  everyone who viewed the post once the comment was shown. Websites with
  other schemes, such as `mailto:` or `ftp:`, are no longer stored or
  linked, and editing a comment clears one. The name in reply links is
  escaped too.
- Comments by visitors who can't use HTML can no longer run script through
  Markdown. Before, a comment such as `[click](javascript:…)` became a
  script link, and Markdown Extra's `{…}` attribute blocks could add event
  handlers such as `onerror`, which ran as soon as the comment was shown,
  including to an administrator moderating it. After Markdown or Textile,
  such comments keep only the attributes these need (links, images, titles,
  footnotes and table layout), and links and images only keep http,
  https, mailto and relative addresses; `tel:`, `ftp:` and similar links are
  removed. Textile's inline styles are removed from them too.
- The session cookie is always HttpOnly, so scripts can't read it, whatever
  the server's PHP configuration says. Its Secure and SameSite settings
  still come from PHP's configuration.

### Fixes

- Model relationships can use `(field)` placeholders for the related model
  and its query conditions again on PHP 7 and later (#275, fixed by
  @babyakd in #307).
- Stardust indents replies when nested comments are enabled (#268, fixed
  by @babyakd in #305).
- Importing from Textpattern or MovableType with the Comments or Tags module
  on no longer stops with a fatal error at the first post. The modules'
  import hooks used database functions that PHP 7 removed, and imported
  comments were saved with their fields in the wrong places (#284).
- Visitors who aren't logged in no longer get a session stored in the
  database. Every page view used to store one, so crawlers that keep no
  cookies could fill the sessions table with millions of rows (#236). The
  login form now returns you to the page whose "Log In" link you followed,
  and the cookie notice remembers that it was shown in its own cookie,
  `ChyrpCookiesNotified`.

### Contributors

Thanks to @babyakd for #305 and #307.

## 2.7.1 — 2026-12-13

### Security

- Email confirmation links use a random token that works once. The old link
  could be worked out from the login and email address, and following it
  again put the account back into the Member group, un-banning a banned user
  (#271).
- Accounts that aren't approved can no longer log in, on the site or over
  XML-RPC; they see "Your account isn't active yet." Unticking "Approved?"
  under Users → Edit User now suspends an account and ends its sessions,
  and registrations awaiting email confirmation can't log in until they
  confirm. You can't untick it on your own account, and New User ticks it by
  default (#294).
- Comment notification emails go to each subscriber separately, so
  subscribers no longer see each other's addresses. Comments need a valid
  email address, so one comment can no longer subscribe a list of addresses.
  Notifications are sent only for comments shown on the site: spam and held
  comments are no longer emailed straight away, but when an admin approves
  them.
- Lost Password emails a link instead of changing the password straight
  away; following the link sends the new password. The link works once and
  expires after a day. Anyone could reset any user's password, locking them
  out until they read the email. Generated passwords now come from a
  cryptographic random generator.
- Logging in gives the browser a new session ID, so a session ID planted in
  the browser beforehand (session fixation) is no longer logged in with it.
- Deleting a group changes the default or guest group only when the deleted
  group is one of them, which needs the "Change Settings" permission, and
  moving its members needs "Edit Users". Someone allowed only to delete
  groups could make guests, new registrations or themselves administrators.
  Users who may delete groups but not edit users can now only delete groups
  that have no members.

### Fixes

- Choosing a new attachment when editing a File post now replaces the old
  file. Previously only the text changes were saved (#281, fixed by
  @babyakd in #304).
- Users → Edit User saves the group and "Approved" setting again; it used to
  keep the old group and store the setting in the user's avatar.
- Deleting a group moves its users to the chosen group; it used to leave them
  where they were and copy their website into their bio.
- Resetting a lost password changes only the password; it used to copy the
  user's website into their bio and their group number into their website.
- Saving your profile without a new image keeps your avatar (#290), and no
  longer logs an "Undefined property" warning (#293).
- A new comment only sends a notification email when someone else asked to
  be notified about the post. It used to call `mail()` with no recipients,
  which logged "no To addresses specified" on some servers, and it emailed
  commenters about their own comments (#266).
- Comment notification emails now link to the right post with clean URLs
  turned off. The link used to contain `&amp;` instead of `&` (#302, fixed
  by @babyakd in #303).
- Requests with an empty session no longer log "Failed to write session
  data" warnings, and a session that has been emptied no longer keeps its old
  data in the database (#267).

### Upgrading

- Run `upgrade.php`: it adds a `token` column to the users table.
  Confirmation links mailed before the upgrade no longer work; approve those
  accounts under Users, or have them register again.
- Users who aren't approved can no longer log in. Earlier versions ignored
  the setting, and New User left it unticked, so check users you added
  yourself: tick "Approved?" under Users → Edit User for anyone who should
  keep logging in.

### Contributors

Thanks to @babyakd for #303 and #304, their first contributions to Chyrp.

## 2.7.0 — 2026-12-13

### Security

- Uploads can no longer be used to run code on the server. Files that web
  servers run as code, such as PHP, are refused everywhere; the File feather
  accepts common document, image, audio, video and archive types; and the
  XML-RPC media upload saves files in the uploads folder only, as images,
  audio, video or PDF. A user who could write posts was able to upload a
  script and run it.
- Thumbnails (`includes/thumb.php`) are only made from images in the uploads
  folder, and their cached copies are always saved as images. Anyone could
  ask for a thumbnail of any file on the server, and could make it save a
  `.php` file in `includes/caches/`.
- `uploads/` and `includes/caches/` come with an `.htaccess` that stops
  scripts from running there on Apache, including ones put there before
  this release.
- Audio, Photo and File posts only use files uploaded for them, and Photo
  posts made by the WordPress Post Type Import module get their own copy of
  the image. A user who could write posts was able to name someone else's
  upload and have it deleted.
- Hidden form fields can no longer give a post another author, turn it into
  another type of post or set other fields, including in XML-RPC requests.
- "From URL" uploads, trackbacks, pingbacks, the importers, the aggregator
  and the Flickr bookmarklet only fetch from or send to public web
  addresses, and only connect to the address they checked. They could be
  used to make the server fetch pages from its own network, such as a
  cloud provider's metadata service, and pingbacks could do this without
  logging in.
- Only administrators (users who can change settings) can import and export.
  Any user who could write posts was able to export every user's email
  address and password hash, and to import users, groups and posts under
  any author.
- Users who may only edit drafts can no longer publish them by editing,
  on the site or over XML-RPC.
- Files the importers and the aggregator copy from other sites are limited
  to images, audio, video and PDF.
- Crafted links can no longer add markup or scripts to public pages through
  the theme's script and feed links. Anyone who opened such a link, an
  administrator included, could have run an attacker's script on the site.
- The installer escapes quotes in the values it puts back into its form, and
  the script files write the page's action as a proper JavaScript string. A
  crafted request could otherwise end the string or the form field (#245,
  #246, #248).

### Fixes

- Editing an Audio, File or Photo post keeps its file when the new one can't
  be saved; it used to be deleted first.

### Upgrading

- Import and Export need the "Change Settings" permission.

- Importers and the aggregator no longer copy files from addresses on your
  own network, such as an intranet or staging server: those links are left
  as they are.

- When you put your `uploads/` folder back, keep the new `uploads/.htaccess`
  from this release. On nginx, add the equivalent rule to your site, and the
  same rule for `/includes/caches/`:
  `location ^~ /uploads/ { location ~* \.(php\d*|pht|phtm|phtml|phar|phps|pgif|shtml|shtm|stm|cgi|fcgi|pl|py|rb|sh|asp|aspx|jsp)(\.|$) { deny all; } }`.
- If uploaded images or thumbnails return a "500 Internal Server Error"
  after the upgrade, your server doesn't allow these settings in `.htaccess`
  files: delete `uploads/.htaccess` and `includes/caches/.htaccess` and add
  the rules to your server's configuration instead.
- The upgrader removes cached thumbnails in `includes/caches/` that aren't
  images.
- Check your site for files you didn't put there, and delete them: `.php` and
  other scripts in `uploads/` and `includes/caches/`, and new files anywhere
  Chyrp can write, including the main folder, `includes/` and `themes/`, and
  hidden files such as `.htaccess` or `.user.ini`.

## 2.6.4 — 2026-12-13

### Security

- Audio, Photo and File posts can no longer be used to delete files outside
  the uploads folder. A user who could write posts was able to make Chyrp
  delete other files on the server, such as its configuration.

### Fixes

- Stardust shows File posts: the title, a download link with the file's name
  and size, and the caption. Pages listing a File post used to show an error
  page instead.
- Chat posts show their dialogue as a conversation again, one line per speaker,
  instead of a single paragraph; pages that list posts no longer show PHP
  warnings because of them.
- Quote posts in Stardust show their source again.
- With the Read More module, a post with `<!--more-->` no longer stops the
  front page, archives and other post lists with an error; it's cut at the
  marker with a "Read More" link again.
- Pages with "Public" or "Show in pages list" unticked can be created again;
  on current MySQL and MariaDB they failed with a database error.
- Users added under Users → New User get the group and "Approved" setting
  chosen in the form; they used to be approved and put in the default group.
- With email confirmation on, new registrations start as unapproved guests
  until they follow the confirmation link; they used to be approved and given
  member rights straight away.

## 2.6.3 — 2026-12-13

### Audio posts

- Audio posts use the browser's own audio player instead of jPlayer, which
  hasn't been updated since 2014. It plays the same formats, works with the
  keyboard and screen readers, fits small screens and follows the system's
  light or dark mode. Starting one audio post still pauses the others.

### Fixes

- The New Group, New User and New Aggregate headings are translated; a typo
  in their templates kept them in English.
- Shortened text keeps its start when there's no space to break at: long
  words, and titles Chyrp makes from Chinese or Japanese posts, used to
  become just "...".
- Templates print a `$` that doesn't start a variable, such as "costs $ 5";
  it used to disappear. `$$` still prints one `$`.
- Template tags and expressions can span several lines.

### For developers

- Template syntax errors name the template and line, e.g. "unexpected token
  in pages/index.twig on line 3", instead of just "unexpected token".
- The template engine no longer triggers PHP 8 deprecation notices.
- Unit tests for the template engine, and a check that every template that
  comes with Chyrp compiles and uses only filters that exist.
- Themes: the audio player is an `<audio class="audio_player">` element.
  jPlayer's markup and skin are gone, and a theme's `stylesheets/jplayer.css`
  no longer has anything to style.
- `composer publish` also brings the release into `main`: it opens or reuses
  the pull request, waits for CI, merges it and fast-forwards `develop`.

## 2.6.2 — 2026-12-13

### Admin panel

- **Larger text:** 15 px instead of 12.5 px, in the intended Lucida Grande (a
  malformed font rule had made browsers fall back to Helvetica).
- **Better input fields:** one consistent height and font, rounded corners, a
  clear focus ring, softer disabled fields and placeholders, and checkboxes in
  Chyrp's green. Title fields on the write pages use the full width, and text
  fields on settings pages are wider.
- **Phones:** you can zoom again (the page no longer disables it), and the
  footer fits small screens.

### Fixes

- The Atom feed no longer shows PHP warnings on a site without posts yet.
- "Access Denied" pages now send a real 403 status on Apache (mod_php) and
  other setups that aren't FastCGI; they used to go out as 200.

### For developers

- Pull requests run GitHub Actions CI (PHP lint, no new whitespace problems,
  build output up to date, unit tests, and the HTTP tests against a fresh
  install with MariaDB), which must pass before merging into `main`.
- `tools/whitespace.php --diff=REF` checks only lines added since REF.

## 2.6.1 — 2026-12-13

### Stardust theme

- **Works on phones and tablets.** The layout adapts to the screen: up to
  940 px wide on large screens, and one column on narrow ones, with the
  sidebar below the posts. Images, video, code blocks and form fields stay
  within the column, and the audio player fits small screens (its volume
  slider is hidden there).
- **Larger text.** Body text goes from 11 px to 15 px, and post text from
  12 px to 16.5 px.

### Update notices

- The admin tells you when a new Chyrp release is out again: it checks
  GitHub's releases once a day (Settings → General → Check for Updates). The
  Update page shows the release notes, a download link and the upgrade steps.
  It used to ask chyrp.net, which no longer exists.

### Security

- Removed the automatic self-update from the upgrader and the admin's Update
  page. It downloaded code from chyrp.net over plain HTTP, without any
  verification, and unpacked it into the site; the upgrader's part also put
  two PHP warnings at the top of every upgrade. Upgrade by hand instead (see
  the README).

### Fixes

- Chyrp's message pages (such as "Access Denied") fit small screens, use
  larger text, and no longer load an outdated copy of jQuery over plain HTTP,
  which browsers blocked on HTTPS sites and which left the page without its
  Back button.
- The installer and upgrader fit small screens too, and show their text in
  the intended Verdana at 15 px (a malformed font rule had made browsers fall
  back to Helvetica at 12.5 px).

## 2.6.0 — 2026-12-12

Chyrp 2.6 brings the 2.x series to current PHP and MySQL/MariaDB, replaces the
bundled third-party libraries that had gone stale or been discontinued, and
collects the fixes made on the 2.x branch since 2.5.2.

### Requirements

- PHP 7.4 or newer. Tested on PHP 8.6 with MariaDB 11.8.
- Internet Explorer is no longer supported.

### Highlights

- **Runs on PHP 8.** Fixes for everything that broke or warned on PHP 8.x:
  constructors in the bundled libraries that PHP 8 no longer calls (Markdown,
  SmartyPants, Textile, gettext translations, XML-RPC), removed syntax and
  functions, error handling, and sessions.
- **New post editor.** The WYSIWYG editor is now built on [Tiptap](https://tiptap.dev),
  replacing the discontinued commercial Redactor 9. Image upload and the image
  picker still work. Posts containing HTML the visual editor can't keep
  unchanged (tables, custom classes, Markdown text) open in HTML mode instead of
  being rewritten.
- **reCAPTCHA v3.** The reCAPTCHA module now uses Google's current, invisible
  reCAPTCHA v3; v1 was shut down in 2018. Keys and the minimum score are set
  under Settings → reCAPTCHA, and registration forms get it automatically.
- **Updated libraries.** jQuery 3.8, jQuery UI 1.14, PHP Markdown 2.0,
  PHP SmartyPants 1.8, php-textile 4.1, php-gettext 1.0.12 and jPlayer 2.9.
- **Default post status.** Choose the status new posts start with (for
  example *Registered Only*, for a blog that only members can read) under
  Settings → Content.
- **Authors for themes.** An author route (`/author/username/`), user avatars
  and bios, and a Gravatar function that themes can use. (Stardust doesn't
  include an author page template yet.)

### Fixes

- Audio posts in MP4, Ogg and WebM formats now play (previously only MP3 did).
- XML-RPC calls without parameters (such as `system.listMethods`) work again.
- Translations no longer cause a fatal error on non-English sites.
- Textile footnotes and paragraphs render correctly again.
- The admin's JavaScript no longer breaks other scripts (it replaced the
  browser's built-in `Array.prototype.find`).
- Tags module: deleting a tag now checks the security key.
- Extension Manager: extensions whose details can't be loaded are skipped
  instead of causing warnings.
- Comments: nested replies keep their parent, the Reply link works with clean
  URLs, and authors can see their own pending comments.
- Pingback and trackback comments are recorded correctly.
- Photo feather: images include `srcset` for high-resolution screens.
- Many smaller fixes for warnings and edge cases.

### Upgrading from 2.5

- Back up your database and files, replace the Chyrp files with this release,
  keep your `includes/config.yaml.php` and `uploads/`, then run `upgrade.php`.
- **reCAPTCHA:** create new *score based (v3)* keys at
  google.com/recaptcha/admin and enter them under Settings → reCAPTCHA. Until
  then, registration isn't protected by reCAPTCHA.
- **Themes:** jQuery 3 is loaded, with jQuery Migrate for compatibility. Themes
  that use `$.browser` or `.live()` need updating. Stylesheets named for
  Internet Explorer (`ie.css`, `ie8.css`, …) are no longer loaded.
- Translation templates (`.pot` files) have been regenerated for the first time
  since 2014; existing translations may need updating.

### For developers

- Developer tools are now written in PHP and run through Composer:
  `composer test` (PHPUnit), `composer run gettext`, `composer run triggers`,
  `composer run whitespace`, `composer release` and `composer publish`. The old
  Ruby and Python scripts are gone.
- Third-party code is managed with npm and Composer and bundled at build time;
  installing Chyrp still needs only PHP.
- A [DDEV](https://ddev.com) configuration is included for local development.

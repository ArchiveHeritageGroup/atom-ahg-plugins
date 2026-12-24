# Static Page Manage

Static page management - list, edit, and delete AtoM static pages via Laravel Query Builder, with image uploads for page content

| | |
|---|---|
| Machine name | `ahgStaticPagePlugin` |
| Version | 1.0.0 |
| Category | admin |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group |

## Requirements

| Component | Version |
|---|---|
| atom framework | `>=1.0.0` |
| atom | `>=2.8` |
| php | `>=8.1` |

## Depends on

- `ahgCorePlugin`

## Installation

This plugin requires **atom-framework**. It is not optional: the framework
provides `AhgController`, `AtomFramework\*` and the routing and settings
services that this plugin builds on.

```bash
# 1. Fetch into the AtoM plugins directory as a REAL DIRECTORY.
#    A symlink fails the prefix test in pluginsAction.class.php and the
#    plugin is then invisible in the stock admin UI with no error shown.
cd <atom-root>/plugins
git clone --depth 1 --filter=blob:none --sparse \
    https://github.com/ArchiveHeritageGroup/atom-ahg-plugins.git tmp-fetch
cd tmp-fetch && git sparse-checkout set ahgStaticPagePlugin && cd ..
mv tmp-fetch/ahgStaticPagePlugin ./ahgStaticPagePlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgStaticPagePlugin

# 3. Enable it, then clear the cache and reload PHP-FPM.
cd <atom-root>
php symfony cc
sudo systemctl reload php8.3-fpm
```

**Enabling differs by instance shape.** Check which list governs:

```bash
grep -c 'loadPluginsFromDatabase' <atom-root>/config/ProjectConfiguration.class.php
```

- `0` (stock AtoM): plugins load from the serialised `plugins` row in
  `setting_i18n`. The `atom_plugin` table is inert and the admin screen can
  show a plugin as enabled that does not load.
- `1` or more (AHG): `atom_plugin` is the source of truth.

Verify against whichever list governs, not against the admin screen.

## Page images

Administrators can add images to a static page while editing it (catalog
#317, the AHG equivalent of artefactual/atom#2433).

On the edit screen, open **Page images** below the page form:

- **Upload an image** - choose a PNG, JPEG, GIF or WebP file (up to 5 MB and
  10000 pixels on either side) and press **Upload**.
- **Insert** - puts an `<img>` tag for that image at the cursor in the
  **Content** box. You are asked for a short description (alt text); leave
  it empty only for a purely decorative image. Save the page as usual.
- **Delete** - removes the image file. Any page that still shows it will show
  a broken image, so take it out of the page content as well.

The list shows every uploaded static page image, so an image can be reused on
more than one page. Without JavaScript the upload and delete still work: the
page reloads and you copy the image address from the list into the content.

### What is checked

- The type is read from the file's content, never from its name: only real
  PNG, JPEG, GIF and WebP images are accepted. SVG is refused, because an SVG
  file can carry script.
- Files over 5 MB, larger than 10000 pixels, empty, or containing PHP or
  script code are refused.
- Every image is stored under a new random name (`sp-` followed by 32
  hexadecimal characters and the extension for its real type). The uploaded
  name is never used, so a name cannot carry a path or a second extension.
- List and delete only ever act on names of that exact form, so the site
  logo and favicon in the same folder are never shown or deleted.
- Upload and delete accept POST only, need a valid form token, and are open to
  administrators and editors only.

### Where images are stored

As upstream, in the static folder set in `config/app.yml`:

```yaml
all:
  static:
    path: uploads/r/static/conf      # a value starting with "uploads" is under the web root
    alias: /uploads/r/static/conf    # the address the folder is served from
```

Both default to the values shown when not set. The web server must serve
image files from that folder directly. Stock AtoM nginx configuration
already does so for `/uploads/r/<name>/conf/`; adding
`add_header X-Content-Type-Options "nosniff" always;` to that location is
recommended. The folder is created on first upload and must be writable by
the PHP-FPM user.

### Content filtering

The plugin saves page content as entered; images survive both display paths:

- With `htmlpurifier_enabled: true` in `config/app.yml`, the purifier keeps
  `<img src="...">` and removes `<script>` and event attributes. It replaces
  the alt text with the file name, which is base AtoM behaviour.
- With the purifier off, a site with a Content Security Policy does not run
  scripts or inline styles in page content (see the note under the
  **Content** box).

### Offline check

```bash
php ahgStaticPagePlugin/testing/check-image-upload.php [/path/to/atom-root]
```

Runs the real validation against generated files in a temporary folder:
good images accepted, PHP disguised as `.jpg`, SVG with script, oversized
files and path traversal names refused, and the purifier keeps the inserted
image but not scripts. The AtoM root is read only, to load its bundled HTML
Purifier. Exit code 0 means every check passed.

## Licence

AGPL-3.0-or-later. Copyright The Archive and Heritage Digital Commons Group (Pty) Ltd.

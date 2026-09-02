---
description: Initialize a WordPress theme (classic or block) with templates, PHPCS, PHPStan, PHPUnit, i18n, GitHub Actions, and build scripts
required_skills:
  - wp-theme-dev-init
  - wp-frontend
---

# Init Theme Command

This command scaffolds a complete WordPress theme — **classic** (PHP template
hierarchy) or **block** (block templates + `theme.json`) — and its development
environment, following the official WordPress Theme Handbook.

> **Theme type**: WordPress officially recommends **block themes** as the modern
> method; classic themes remain fully supported for projects that need the PHP
> templating model. This command supports both — ask the user which one they
> want (Greenfield), or auto-detect it (Augment).

## What This Command Does

1. **Detect Mode** — Greenfield (new theme) vs Augment (existing theme), and the theme type (classic vs block)
2. **Collect Theme Information** — via AskUserQuestion (Greenfield only)
3. **Generate Files** — from templates in the skill's `templates/` folder
4. **Configure Tooling** — PHPCS, PHPStan, PHPUnit + coverage gate, i18n, GitHub Actions, build script
5. **Verify** — run `composer phpcs`, `composer phpstan`, `composer test`, `composer build`

## When to Use

- Starting a new classic or block WordPress theme
- Adding coding standards / CI / build tooling to an existing theme (either type)

## How It Works

### Step 0: Detect Mode — Greenfield vs Augment

**CRITICAL**: Before any file generation, determine which mode you are in.

#### Detection logic

```
1. Look for style.css in the project root.
2. If style.css exists AND contains a `Theme Name:` header → Augment mode.
   Otherwise → Greenfield mode candidate — verify the directory is safe first.
3. In Augment mode, detect the theme type:
   templates/index.html exists → block theme; otherwise → classic theme.
   (theme.json alone is NOT enough — classic themes may also ship one.)
```

You may use the helper script (does the same detection — including the `type`
field, `block` or `classic` — and outputs JSON):
```bash
php @everything-wp/skills/wp-theme-dev-init/scripts/detect-theme.php .
```

#### Greenfield safety check — do not scaffold in the wrong directory

Before proceeding with Greenfield mode, verify the current directory looks like a
fresh theme folder. Misfires (e.g. running in `wp-content/themes/` root) would
scatter files across the wrong place.

Refuse to proceed and ask the user to confirm if any of these are true:
- Directory contains **5 or more files/folders** that aren't `.git`, `.github`,
  `.claude`, `README.md`, or `LICENSE`
- Directory contains sibling theme folders (each with a `style.css` carrying a
  `Theme Name:` header) — a strong signal we're in `wp-content/themes/`
- Directory basename is `themes`, `wp-content`, or matches `wordpress*`

If any check fails, print:
```
⚠️  This directory does not look like a fresh theme folder.
    Greenfield mode would scaffold files here, possibly damaging existing content.
    Are you sure you want to continue? (y/N)
```
Default No.

#### Mode comparison

| Concern | Greenfield | Augment |
|---------|-----------|---------|
| `style.css` (theme header) | Generate from `style.css.template` (block: `block/style.css.template`) | **Do not touch.** Parse it to auto-fill name / slug / version / text domain / type. |
| Template files (classic: `index.php`, `header.php`, …; block: `templates/*.html`, `parts/*.html`, `theme.json`) | Generate all from templates | **Skip by default.** Only generate a specific template if it does not already exist AND the user opts in. |
| `functions.php`, `inc/` | Generate (block themes get a minimal `functions.php`, no `inc/`) | Skip if `functions.php` exists; never overwrite. Offer to add `inc/` files only if missing (classic only). |
| `composer.json` | Create via `setup-composer.php` | Merge new keys via `setup-composer.php` (deep-merge, backs up first). |
| `.phpcs.xml.dist` | Generate | Ask if exists; never overwrite a custom ruleset. |
| `.github/workflows/release.yml` | Generate | Ask if exists. |
| `scripts/build.php` | Generate | Ask if exists. |
| `readme.txt` | Generate | Ask if exists. |
| `languages/*.pot` | Generate via `wp i18n make-pot` | Ask if exists. |
| `.gitignore` | Append entries (idempotent) | Same — append only missing lines. |
| Dev tool install (`composer require --dev`) | Run | Run — additive, safe. |

#### Augment mode interaction rules

- **Announce the mode and type**: `Detected existing <classic|block> theme: <name> v<version>. Running in AUGMENT mode — will not touch style.css or existing template files.`
- **Auto-fill what you can** from `style.css` (name, slug, version, text domain).
- **For every potentially destructive write**, ask: `<file> already exists. (o)verwrite / (s)kip / (b)ack up and replace?`
- **Default to skip.**

In Augment mode you can simply run the orchestrator script, which enforces all of
the above:
```bash
bash @everything-wp/skills/wp-theme-dev-init/scripts/init.sh
```

### Step 1: Collect Theme Information (Greenfield)

Use the AskUserQuestion tool. Ask multiple questions per call for efficiency.

**First Question Set (Theme Type + Identity):**

```json
{
  "questions": [
    {
      "question": "Which theme type do you want to build?",
      "header": "Theme Type",
      "multiSelect": false,
      "options": [
        { "label": "Block theme (Recommended)", "description": "Modern approach: HTML block templates + theme.json, fully editable in the Site Editor" },
        { "label": "Classic theme", "description": "Traditional PHP template hierarchy (header.php, single.php, …)" }
      ]
    },
    {
      "question": "What is the theme name? (e.g., 'My Cool Theme')",
      "header": "Theme Name",
      "multiSelect": false,
      "options": [
        { "label": "Use current directory name (Recommended)", "description": "Derive the theme name from the current folder name" },
        { "label": "Enter custom name", "description": "Specify a custom theme name" }
      ]
    },
    {
      "question": "What is the initial version number?",
      "header": "Version",
      "multiSelect": false,
      "options": [
        { "label": "1.0.0 (Recommended)", "description": "Standard initial version" },
        { "label": "0.1.0", "description": "Pre-release version for early development" },
        { "label": "Enter custom version", "description": "Specify a custom version" }
      ]
    }
  ]
}
```

**Second Question Set (Header Fields):**

```json
{
  "questions": [
    {
      "question": "What is the theme description?",
      "header": "Description",
      "multiSelect": false,
      "options": [ { "label": "Enter description", "description": "A brief description of the theme" } ]
    },
    {
      "question": "Who is the theme author?",
      "header": "Author",
      "multiSelect": false,
      "options": [
        { "label": "Use default (Your Name)", "description": "Placeholder author name" },
        { "label": "Enter custom author", "description": "Author name and website URL" }
      ]
    },
    {
      "question": "What license should be used?",
      "header": "License",
      "multiSelect": false,
      "options": [
        { "label": "GPL v2 or later (Recommended)", "description": "Standard WordPress-compatible license" },
        { "label": "GPL v3 or later", "description": "Newer GPL version" },
        { "label": "Enter custom license", "description": "Specify a different license" }
      ]
    }
  ]
}
```

Also collect (with sensible defaults, ask only if the user wants to change them):
- **Requires at least** (default `6.4`)
- **Tested up to** (default the current stable WordPress version)
- **Requires PHP** (default `8.0`)
- **Tags** (default empty; e.g. `blog, custom-menu, translation-ready`)

### Step 2: Derive Values

| Value | How to derive |
|-------|---------------|
| `{{THEME_SLUG}}` | kebab-case of the theme name (e.g. "My Cool Theme" → "my-cool-theme") |
| `{{TEXT_DOMAIN}}` | same as `{{THEME_SLUG}}` |
| `{{FUNCTION_PREFIX}}` | `{{THEME_SLUG}}` with `-` → `_` (e.g. "my_cool_theme") |
| `{{CONST_PREFIX}}` | UPPER_SNAKE of `{{FUNCTION_PREFIX}}` (e.g. "MY_COOL_THEME") |
| `{{LICENSE_URI}}` | GPL v2 → `https://www.gnu.org/licenses/gpl-2.0.html` |

### Step 3: Files to Generate

Templates live in `@everything-wp/skills/wp-theme-dev-init/templates/`. Block
theme templates live in the `block/` subfolder. Apply the mode rules from
Step 0. Replace all `{{PLACEHOLDER}}` tokens.

#### 3a. Theme files — Classic theme

| # | File | Template | Greenfield | Augment |
|---|------|----------|-----------|---------|
| 1 | `style.css` | `style.css.template` | ✅ Generate | 🔴 Skip — never touch |
| 2 | `index.php` | `index.php.template` | ✅ Generate | 🟡 Skip if exists |
| 3 | `functions.php` | `functions.php.template` | ✅ Generate | 🔴 Skip if exists |
| 4 | `inc/setup.php` | `inc/setup.php.template` | ✅ Generate | 🟡 Add only if missing |
| 5 | `inc/enqueue.php` | `inc/enqueue.php.template` | ✅ Generate | 🟡 Add only if missing |
| 6 | `header.php` / `footer.php` / `sidebar.php` | respective templates | ✅ Generate | 🟡 Skip if exists |
| 7 | `single.php` / `page.php` / `archive.php` / `search.php` / `404.php` / `comments.php` | respective templates | ✅ Generate | 🟡 Skip if exists |
| 8 | `template-parts/content.php` / `content-none.php` | respective templates | ✅ Generate | 🟡 Skip if exists |

#### 3b. Theme files — Block theme

| # | File | Template | Greenfield | Augment |
|---|------|----------|-----------|---------|
| 1 | `style.css` | `block/style.css.template` | ✅ Generate | 🔴 Skip — never touch |
| 2 | `theme.json` | `block/theme.json.template` | ✅ Generate | 🔴 Skip if exists |
| 3 | `functions.php` | `block/functions.php.template` (minimal) | ✅ Generate | 🔴 Skip if exists |
| 4 | `templates/index.html` | `block/templates/index.html.template` (required) | ✅ Generate | 🟡 Skip if exists |
| 5 | `templates/single.html` / `page.html` / `archive.html` / `search.html` / `404.html` | respective `block/templates/*.template` | ✅ Generate | 🟡 Skip if exists |
| 6 | `parts/header.html` / `parts/footer.html` | respective `block/parts/*.template` | ✅ Generate | 🟡 Skip if exists |

> Block templates and parts are plain block-markup HTML — they carry no
> `{{PLACEHOLDER}}` tokens except in `functions.php` and `style.css`.

#### 3c. Shared tooling files (both types)

| # | File | Template | Greenfield | Augment |
|---|------|----------|-----------|---------|
| 9 | `readme.txt` | `readme.txt.template` | ✅ Generate | 🟡 Ask if exists |
| 10 | `.phpcs.xml.dist` | `phpcs.xml.dist.template` | ✅ Generate | 🟡 Ask if exists |
| 11 | `phpstan.neon` | `phpstan.neon.template` (classic) / `block/phpstan.neon.template` (block) — both scan the theme root (`paths: .`) minus `vendor`, `node_modules`, `build`, `tests` | ✅ Generate | 🟡 Ask if exists |
| 12 | `phpunit.xml.dist` | `phpunit.xml.dist.template` | ✅ Generate | 🟡 Ask if exists |
| 13 | `tests/bootstrap.php` | `tests/bootstrap.php.template` (theme-aware) | ✅ Generate | 🟡 Ask if exists |
| 14 | `tests/test-sample.php` | `tests/test-sample.php.template` | ✅ Generate | 🟡 Ask if exists |
| 15 | `bin/install-wp-tests.sh` | `bin/install-wp-tests.sh` (copy, no placeholders) | ✅ Copy | 🟡 Ask if exists |
| 16 | `.github/workflows/release.yml` | `release-workflow.yml.template` | ✅ Generate | 🟡 Ask if exists |
| 17 | `scripts/build.php` | `build.php.template` | ✅ Generate | 🟡 Ask if exists |
| 18 | `scripts/coverage-gate.php` | `coverage-gate.php.template` (copy, no placeholders) | ✅ Copy | 🟡 Ask if exists |

> **`screenshot.png`**: this is a binary image the skill cannot generate. Remind
> the user to add one (recommended 1200×900) at the theme root.

### Step 4: Composer + Tooling Setup

Before this step, ask for the **test database** used by PHPUnit (default
`wordpress_test` / `root` / empty password / `localhost`). Only ask for custom
values if the user wants them.

1. **Configure `composer.json`** (backs up any existing file first):
   ```bash
   php @everything-wp/skills/wp-theme-dev-init/scripts/setup-composer.php . {{THEME_SLUG}} <db-name> <db-user> <db-pass> <db-host>
   ```
   This adds require-dev (PHPCS/WPCS/PHPCompatibilityWP + the phpcs installer,
   PHPStan + `szepeviktor/phpstan-wordpress`, PHPUnit 9.6 + `wp-phpunit` +
   `yoast/phpunit-polyfills`), scripts (`phpcs`, `phpcbf`, `phpstan`, `test`,
   `test:install`, `test:coverage`, `test:coverage-gate`, `build`, `make-pot`), and
   allow-plugins config.

   **Coverage driver** — `test:coverage` produces nothing without one. Check with
   `php -m | grep -iE 'pcov|xdebug'`. The options are:
   - `pecl install pcov` — recommended: 2–5× faster than Xdebug, line coverage only
   - `pecl install xdebug` — slower, but adds branch coverage for 🔴-tier logic
   - Containers: `wp-env start --xdebug` / `ddev xdebug on`

   **If no driver is found, ask before installing anything.** PCOV is a PHP extension, not a
   Composer package: installing it compiles an extension and may write to `php.ini`, affecting
   every project on that machine. Use AskUserQuestion:

   > "No coverage driver (PCOV/Xdebug) found. `composer test:coverage` will produce no report
   > and the coverage gate will report N/A. Install PCOV now?"
   > - **Yes, install PCOV (recommended)** — runs `pecl install pcov`; affects this machine's PHP, not just this project
   > - **No, I'll install it later** — init continues; coverage stays unmeasured until you do

   On **Yes**:
   1. Run `pecl install pcov`. If `pecl` is unavailable, stop and offer
      `brew install shivammathur/extensions/pcov@<php-version>` instead.
      On a build failure, name the usual cause (missing `autoconf` / php dev headers).
   2. **Verify with `php -m | grep -ix pcov`** — `pecl` does not always add the `extension=`
      line, so a successful install is not proof the driver is active.
   3. If it is still missing, locate the ini with
      `php -r '$f = php_ini_loaded_file(); echo ( false === $f ) ? "" : $f;'` and ask a second
      time before appending `extension=pcov.so` to it — back the file up first.

   Either answer lets init finish. A missing driver is never a blocker; it only means `/verify`
   and `/review` report coverage as `N/A` until one exists.

   `init.sh` performs this same flow interactively (`check_coverage_driver` +
   `offer_install_coverage_driver`), so the Augment path asks the same questions.

2. **Install dependencies:**
   ```bash
   composer install
   ```

   > **PHPUnit is pinned to `^9.6`** — the WordPress test suite is not compatible
   > with PHPUnit 10/11. If an existing `composer.json` pins a different PHPUnit
   > version, stop and confirm with the user before continuing.

3. **Internationalization:**
   ```bash
   mkdir -p languages
   wp i18n make-pot . languages/{{TEXT_DOMAIN}}.pot --domain={{TEXT_DOMAIN}}
   ```
   (In Augment mode, ask before regenerating an existing `.pot`. For block
   themes, `make-pot` also extracts translatable strings from `theme.json` and
   the `templates/` / `parts/` HTML files.)

4. **Update `.gitignore`** (append only missing lines): `/vendor/`, `/build/`,
   `.phpcs.cache`, `phpunit.xml`, `.phpunit.result.cache`, `/node_modules/`,
   `*.bak.*`.

   > Coverage reports land in `build/coverage/`, already covered by `/build/`.
   > **`.coverage-baseline` must stay in version control** — it is the shared floor
   > the ratchet compares against, so never add it to `.gitignore`.

### Adding the coverage gate to an already-initialized theme

A theme that was set up before the coverage gate existed does not need a full re-init.
Re-running `/init-theme` in Augment mode works and is safe — every existing file is
skipped unless you say otherwise, and `setup-composer.php` only *adds* the two missing
scripts (an existing `test` you customized is preserved with a warning) — but it also
re-runs `composer install`, which may touch `composer.lock`.

The narrower path is these three steps:

```bash
# 1. The gate script.
mkdir -p scripts
cp @everything-wp/skills/wp-theme-dev-init/templates/coverage-gate.php.template scripts/coverage-gate.php

# 2. The <coverage> section. Idempotent, backs up first, and inserts as plain text so
#    the file keeps its own indentation — the diff is the added lines only.
php @everything-wp/skills/wp-theme-dev-init/scripts/patch-phpunit-coverage.php phpunit.xml.dist "inc"

# 3. Two composer scripts (add by hand, or re-run setup-composer.php):
#    "test:coverage":      "XDEBUG_MODE=coverage phpunit --coverage-clover=build/coverage/clover.xml"
#    "test:coverage-gate": ["@test:coverage", "php scripts/coverage-gate.php"]
```

Then `composer test:coverage-gate` once to record `.coverage-baseline`, and commit it.
On a legacy theme that first run may report a low overall percentage — that is the point
of the ratchet: the floor is wherever you are today, and only the *new* lines must hit 80%.

### Step 5: Verify

```bash
composer phpcs        # coding standards (run phpcbf to auto-fix)
composer phpstan      # static analysis
composer test:install # ⚠️ drops & recreates the test DB — confirm first
composer test         # PHPUnit
composer test:coverage-gate # coverage + diff-coverage threshold (needs PCOV/Xdebug)
composer build        # produces build/{{THEME_SLUG}}-v<version>.zip
```

> The first `test:coverage-gate` run creates `.coverage-baseline` from the current
> overall coverage and passes. Commit that file — from then on it is the floor that
> coverage may not fall more than 0.5 points below.

> **Augment mode + PHPStan**: `phpstan.neon` scans the whole theme root, so an
> existing theme with legacy PHP may report a large error backlog on the first
> run. Do not narrow `paths` to silence it (a path that later disappears aborts
> PHPStan entirely) — run `vendor/bin/phpstan analyse --generate-baseline`
> instead, commit `phpstan-baseline.neon`, and fix the backlog over time.

> **⚠️ Data-loss warning**: `bin/install-wp-tests.sh` drops and recreates the
> configured test database (`wordpress_test` by default). Confirm the name does
> not collide with real data. In **wp-env / DDEV** environments, run
> `test:install` / `test` inside the container (e.g. `wp-env run cli composer test`),
> not on the host.

Then remind the user of the Theme Check plugin for WordPress.org submission and
to add `screenshot.png`.

## Example Interaction

```
User: /init-theme

Claude: I'll set up a WordPress theme. First, let me detect the mode…
        No style.css found → Greenfield mode. This looks like a fresh folder.

[Uses AskUserQuestion for theme type, identity, header fields]

Claude: (Block theme selected) Generating theme files (style.css, theme.json,
        functions.php, templates/*.html, parts/*.html), configuring PHPCS,
        PHPStan, PHPUnit, i18n, GitHub Actions, and the build script…
        Running composer phpcs / phpstan / test / build to verify.

        ✅ Done. Add a screenshot.png (1200×900) and you're ready to develop —
        open the Site Editor to customize templates visually.
```

## Requirements

- Composer
- WP-CLI (for i18n; optional but recommended)
- MySQL/MariaDB + Subversion (svn) — for the PHPUnit `test:install` step
- Git

## Related

- `/init-plugin` — the plugin counterpart.
- `wp-theme-dev-init` — the underlying skill with full documentation (classic + block).
- `wp-frontend` — WordPress frontend development patterns.

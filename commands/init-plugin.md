---
description: Initialize WordPress plugin development environment with testing suite, GitHub Actions, and build scripts
required_skills:
  - wp-plugin-dev-init
  - wp-backend
---

# Init Plugin Command

This command initializes a complete WordPress plugin development environment by collecting plugin information through interactive questions.

## What This Command Does

1. **Collect Plugin Information** - Ask user for plugin details
2. **Configure Development Environment** - Set up testing, CI/CD, and build tools
3. **Generate Files** - Create all necessary configuration files from templates
4. **Verify Setup** - Run tests and build to ensure everything works

## When to Use

Use `/init-plugin` when:
- Starting a new WordPress plugin project
- Adding testing infrastructure to an existing plugin
- Setting up CI/CD for a plugin

## How It Works

### Step 0: Detect Mode — Greenfield vs Augment

**CRITICAL**: Before any file generation, determine which mode you are in. The two modes have very different safety profiles.

#### Detection logic

```
1. Glob `*.php` in the project root.
2. For each file, check if it contains `Plugin Name:` header.
3. If found → Augment mode (existing plugin).
   If not    → Greenfield mode candidate — but verify directory is safe first (see below).
```

You may also use the helper script (does the same detection and outputs JSON):
```bash
php @everything-wp/skills/wp-plugin-dev-init/scripts/detect-plugin.php .
```

If `detect-plugin.php` finds **multiple** PHP files with `Plugin Name:` header, **stop and ask the user** which one is the main file. Do not auto-pick — picking the wrong one would auto-fill the wrong name/version/slug into the scaffold.

#### Greenfield safety check — do not scaffold in the wrong directory

Before proceeding with Greenfield mode, verify the current directory looks like a fresh plugin folder. Misfires (e.g. running in `wp-content/plugins/` root) would scatter scaffold files across the wrong place.

Refuse to proceed and ask the user to confirm if any of these are true:
- Directory contains **5 or more files/folders** that aren't `.git`, `.github`, `.claude`, `README.md`, or `LICENSE`
- Directory contains other plugin folders (sibling dirs each containing a `*.php` with `Plugin Name:`) — strong signal we're in `wp-content/plugins/`
- Directory basename is `plugins`, `wp-content`, or matches `wordpress*`

If any check fails, print:
```
⚠️  This directory does not look like a fresh plugin folder.
    Greenfield mode would scaffold files here, possibly damaging existing content.
    Are you sure you want to continue? (y/N)
```
Default No.

#### Mode comparison

| Concern                       | Greenfield                              | Augment                                                          |
|-------------------------------|-----------------------------------------|------------------------------------------------------------------|
| Main plugin file              | Generate from `plugin-main.php.template` | **Do not touch.** Parse it to auto-fill name / slug / version / text domain. |
| OOP structure (`src/Bootstrap.php` etc.) | Ask user; generate if selected   | **Skip by default.** Only generate if user explicitly opts in AND `src/Bootstrap.php` doesn't exist. |
| `composer.json`               | `composer init`                         | Read existing → merge new keys via `setup-composer.php` (already does this). |
| `composer.json` `scripts`     | Set fresh                               | Merge — never overwrite existing `test`, `build`, etc. without asking. |
| `tests/`                      | `wp scaffold plugin-tests`              | If `tests/` exists, **ask first**: overwrite / skip / back up. If skipping, still ensure `bootstrap.php` has the polyfills loader (append `bootstrap-addon.php` if missing). |
| `.github/workflows/release.yml` | Generate from template                | If exists, **ask first**: overwrite / skip / merge by hand.      |
| `scripts/build.php`           | Generate from template                  | If exists, **ask first**: overwrite / skip.                      |
| `phpstan.neon`                | Generate                                | Skip if exists; never overwrite.                                 |
| `.phpcs.xml.dist`             | Generate                                | Skip if exists; never overwrite.                                 |
| `.gitignore`                  | Append entries (idempotent)             | Same — append only missing lines.                                |
| Dev tool install (`composer require --dev`) | Run                       | Run — additive, safe.                                            |

#### Augment mode interaction rules

- **Announce the mode** to the user at the start: `Detected existing plugin: <name> v<version>. Running in AUGMENT mode — will not touch your main plugin file or existing src/.`
- **Auto-fill what you can** from the existing main file (name, slug, version, text domain) — do not re-ask questions you already know the answer to.
- **For every potentially destructive write**, ask: `<file> already exists. (o)verwrite / (s)kip / (b)ack up and replace?`
- **Default to skip** for overwrites; the user can always re-run with explicit intent.

### Step 1: Collect Plugin Information

Use the AskUserQuestion tool to gather the following information:

**Required Information:**
1. **Plugin Name** (e.g., "My Awesome Plugin")
2. **Plugin Slug** (e.g., "my-awesome-plugin")
3. **Plugin Version** (e.g., "1.0.0")
4. **Plugin Description** (brief description of what the plugin does)
5. **Author Name** (e.g., "Your Name")
6. **Author URI** (e.g., "https://example.com")

**Plugin Header Configuration:**
7. **Plugin URI** (default: empty)
8. **Requires WordPress** (default: "6.4")
9. **Requires PHP** (default: "8.0")
10. **Requires Plugins** (default: empty, comma-separated plugin slugs)
11. **License** (default: "GPL v2 or later")
12. **Update URI** (default: false - set to plugin URL for update checking)
13. **Network** (default: false - set to true for multisite-only plugins)

**Development Configuration:**
14. **PHP Namespace** (default: derived from plugin name)
15. **Autoload Directory** (default: "src")
16. **Database User** (default: "root")
17. **Database Password** (default: empty)
18. **Database Host** (default: "localhost")

**Development Tools (multi-select):**
9. **PHPUnit** - Unit testing framework
10. **PHPStan** - Static analysis tool
11. **PHP_CodeSniffer + WPCS** - Code style checker

**Build Options:**
12. **Local Build Script** - Create release ZIP with `composer build`

**OOP Structure:**
13. **Bootstrap Structure** - Create src/Bootstrap.php, src/Activator.php, src/Deactivator.php

### Step 2: Questions to Ask

Use the AskUserQuestion tool with the following structure. Ask multiple questions in a single call for efficiency:

**First Question Set (Plugin Identity):**

```json
{
  "questions": [
    {
      "question": "What is the plugin name? (e.g., 'My Awesome Plugin')",
      "header": "Plugin Name",
      "multiSelect": false,
      "options": [
        {
          "label": "Use current directory name (Recommended)",
          "description": "Automatically derive plugin name from the current folder name"
        },
        {
          "label": "Enter custom name",
          "description": "Specify a custom plugin name manually"
        }
      ]
    },
    {
      "question": "What PHP namespace should be used for autoloading?",
      "header": "Namespace",
      "multiSelect": false,
      "options": [
        {
          "label": "Auto-generate from plugin name (Recommended)",
          "description": "Convert plugin name to PascalCase (e.g., MyAwesomePlugin)"
        },
        {
          "label": "Enter custom namespace",
          "description": "Specify a custom PHP namespace manually"
        }
      ]
    }
  ]
}
```

**Second Question Set (Configuration):**

```json
{
  "questions": [
    {
      "question": "What is the initial version number for this plugin?",
      "header": "Version",
      "multiSelect": false,
      "options": [
        {
          "label": "1.0.0 (Recommended)",
          "description": "Start with standard initial version"
        },
        {
          "label": "0.1.0",
          "description": "Start with pre-release version for early development"
        },
        {
          "label": "Enter custom version",
          "description": "Specify a custom version number"
        }
      ]
    },
    {
      "question": "Which database configuration should be used for testing?",
      "header": "Database",
      "multiSelect": false,
      "options": [
        {
          "label": "Default: root@localhost (Recommended)",
          "description": "Use root user with no password on localhost"
        },
        {
          "label": "Enter custom credentials",
          "description": "Specify custom database user, password, and host"
        }
      ]
    }
  ]
}
```

**Third Question Set (Development Tools):**

```json
{
  "questions": [
    {
      "question": "Which development tools do you want to install?",
      "header": "Dev Tools",
      "multiSelect": true,
      "options": [
        {
          "label": "PHPUnit (Recommended)",
          "description": "Unit testing framework for PHP with WordPress integration"
        },
        {
          "label": "PHPStan",
          "description": "Static analysis tool to find bugs without running the code"
        },
        {
          "label": "PHP_CodeSniffer + WPCS",
          "description": "Code style checker with WordPress Coding Standards"
        },
        {
          "label": "None",
          "description": "Skip installing development tools"
        }
      ]
    },
    {
      "question": "Do you want to add local build script for packaging?",
      "header": "Build Script",
      "multiSelect": false,
      "options": [
        {
          "label": "Yes (Recommended)",
          "description": "Add scripts/build.php and composer build command for creating release ZIP"
        },
        {
          "label": "No",
          "description": "Skip local build script setup"
        }
      ]
    },
    {
      "question": "Do you want to add OOP bootstrap structure with Activator/Deactivator classes?",
      "header": "OOP Structure",
      "multiSelect": false,
      "options": [
        {
          "label": "Yes (Recommended)",
          "description": "Create src/Bootstrap.php, src/Activator.php, src/Deactivator.php with PSR-4 autoloading"
        },
        {
          "label": "No",
          "description": "Keep simple procedural structure in main plugin file"
        }
      ]
    }
  ]
}
```

**Fourth Question Set (Plugin Header):**

```json
{
  "questions": [
    {
      "question": "What is the plugin description?",
      "header": "Description",
      "multiSelect": false,
      "options": [
        {
          "label": "Enter description",
          "description": "Provide a brief description of what your plugin does"
        }
      ]
    },
    {
      "question": "Who is the plugin author?",
      "header": "Author",
      "multiSelect": false,
      "options": [
        {
          "label": "Use default (Your Name)",
          "description": "Use placeholder author name"
        },
        {
          "label": "Enter custom author",
          "description": "Specify author name and website URL"
        }
      ]
    },
    {
      "question": "Does this plugin require other plugins to be installed?",
      "header": "Requires Plugins",
      "multiSelect": false,
      "options": [
        {
          "label": "No (Recommended)",
          "description": "This plugin works standalone without dependencies"
        },
        {
          "label": "Yes",
          "description": "Specify comma-separated plugin slugs (e.g., woocommerce,advanced-custom-fields)"
        }
      ]
    },
    {
      "question": "What license should be used?",
      "header": "License",
      "multiSelect": false,
      "options": [
        {
          "label": "GPL v2 or later (Recommended)",
          "description": "Standard WordPress-compatible license"
        },
        {
          "label": "GPL v3 or later",
          "description": "Newer GPL version"
        },
        {
          "label": "Enter custom license",
          "description": "Specify a different license"
        }
      ]
    },
    {
      "question": "Is this a multisite-only plugin?",
      "header": "Network",
      "multiSelect": false,
      "options": [
        {
          "label": "No (Recommended)",
          "description": "Plugin works on single site and multisite installations"
        },
        {
          "label": "Yes",
          "description": "Plugin only works when network activated on multisite"
        }
      ]
    },
    {
      "question": "Do you want to configure custom Update URI for self-hosted updates?",
      "header": "Update URI",
      "multiSelect": false,
      "options": [
        {
          "label": "No (Recommended)",
          "description": "Use WordPress.org for updates or no automatic updates"
        },
        {
          "label": "Yes",
          "description": "Specify a custom Update URI for self-hosted plugin updates"
        }
      ]
    }
  ]
}
```

**Tool Installation Commands:**

Based on user selection, install the corresponding packages:

| Tool | Composer Command |
|------|------------------|
| PHPUnit | `composer require --dev phpunit/phpunit:^9.6 wp-phpunit/wp-phpunit:^6.9 yoast/phpunit-polyfills:^2.0` |
| Coverage driver (PHP extension, not Composer) | `pecl install pcov` (recommended) or `pecl install xdebug` |
| PHPStan | `composer require --dev "phpstan/phpstan:^2.0" "szepeviktor/phpstan-wordpress:^2.0"` |
| PHP_CodeSniffer + WPCS | `composer require --dev squizlabs/php_codesniffer wp-coding-standards/wpcs phpcompatibility/phpcompatibility-wp dealerdirect/phpcodesniffer-composer-installer` |

**Note**: PHPUnit 9.6 is recommended for WordPress compatibility. PHPUnit 10/11 have compatibility issues with the WordPress test suite.

**Coverage driver**: PHPUnit cannot measure coverage without PCOV or Xdebug — `composer test:coverage` silently produces no report, and the coverage gate then exits `2` (cannot measure). Detect it with `php -m | grep -iE 'pcov|xdebug'`. The options are:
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


**Build Script Setup:**

If "Yes" selected for build script:
1. Create `scripts/build.php` from template
2. Add `"build": "php scripts/build.php"` to composer.json scripts
3. The build script will create a release ZIP file excluding dev files

**OOP Structure Setup:**

> **Mode gating** (overrides anything below):
> - **Greenfield mode**: do all steps below as written.
> - **Augment mode**: only do steps 1–4 (create `src/` and the three classes) IF `src/Bootstrap.php` does not already exist. **Skip step 5 entirely — never modify an existing main plugin file.** Step 6 (PSR-4 in composer.json) is handled safely by `setup-composer.php`, which deep-merges and preserves existing namespaces. After classes are created, print instructions for the user to wire them into their main file manually.

If "Yes" selected for OOP structure (Greenfield, or Augment with empty `src/`):
1. Create `src/` directory
2. Create `src/Bootstrap.php` from `Bootstrap.php.template`
3. Create `src/Activator.php` from `Activator.php.template`
4. Create `src/Deactivator.php` from `Deactivator.php.template`
5. **Greenfield only** — Update main plugin file to use OOP structure:
   - Add autoloader require
   - Replace procedural hooks with class calls
   - Use anonymous function wrapper for `plugins_loaded` hook (PHPStan compatibility):
     ```php
     add_action(
         'plugins_loaded',
         function (): void {
             Bootstrap::get_instance();
         }
     );
     ```
   - Use `Activator::activate()` for activation hook
   - Use `Deactivator::deactivate()` for deactivation hook

   **Augment mode**: do NOT modify the main file. Instead, print a snippet for the user to paste in manually, e.g.:
   ```
   The following classes are now available in src/.
   Paste this into your main plugin file when you're ready:

       require_once __DIR__ . '/vendor/autoload.php';
       register_activation_hook( __FILE__, [ \<NS>\Activator::class, 'activate' ] );
       register_deactivation_hook( __FILE__, [ \<NS>\Deactivator::class, 'deactivate' ] );
       add_action( 'plugins_loaded', fn() => \<NS>\Bootstrap::get_instance() );
   ```

6. Configure PSR-4 autoload in composer.json:
   ```json
   {
     "autoload": {
       "psr-4": {
         "{{NAMESPACE}}\\": "src/"
       }
     }
   }
   ```

**If custom database selected, follow up with:**

```json
{
  "questions": [
    {
      "question": "What is your database username?",
      "header": "DB User",
      "multiSelect": false,
      "options": [
        {
          "label": "root (Recommended)",
          "description": "Standard root user for local development"
        },
        {
          "label": "Enter custom username",
          "description": "Specify a different database user"
        }
      ]
    },
    {
      "question": "What is your database host?",
      "header": "DB Host",
      "multiSelect": false,
      "options": [
        {
          "label": "localhost (Recommended)",
          "description": "Standard localhost connection"
        },
        {
          "label": "127.0.0.1",
          "description": "Use IP address instead of hostname"
        },
        {
          "label": "Enter custom host",
          "description": "Specify a different database host"
        }
      ]
    }
  ]
}
```

**Execution Flow:**

1. **Run Step 0 mode detection first.** Announce the mode to the user.
2. **Auto-fill from existing main file (Augment mode only)**: parse `Plugin Name:`, `Version:`, `Text Domain:` from the existing main file via `detect-plugin.php` — do not ask questions you already know the answer to.
3. Call AskUserQuestion with first question set (Plugin Identity) — **skip in Augment mode** (already auto-filled).
4. Call AskUserQuestion with second question set (Configuration).
5. If "Enter custom credentials" selected, ask follow-up database questions.
6. Call AskUserQuestion with third question set (Development Tools).
7. **In Augment mode, additionally ask**: "OOP structure already not present — generate `src/Bootstrap.php` + `Activator/Deactivator`?" (default No, only offered if `src/Bootstrap.php` does not exist).
8. Collect all information and proceed with template processing, **applying the per-file mode rules from Step 4's matrix** (skip / ask / generate).
9. Install selected development tools and create corresponding configuration files.

### Step 3: Process Templates

After collecting information, replace placeholders in templates:

| Placeholder | Description |
|-------------|-------------|
| `{{PLUGIN_NAME}}` | The plugin name (e.g., "My Awesome Plugin") |
| `{{PLUGIN_SLUG}}` | The plugin slug (e.g., "my-awesome-plugin") |
| `{{PLUGIN_VERSION}}` | Version number (e.g., "1.0.0") |
| `{{PLUGIN_DESCRIPTION}}` | Brief description of the plugin |
| `{{PLUGIN_URI}}` | Plugin homepage URL (default: empty) |
| `{{AUTHOR_NAME}}` | Author name (e.g., "Your Name") |
| `{{AUTHOR_URI}}` | Author website URL |
| `{{REQUIRES_WP}}` | Minimum WordPress version (default: "6.4") |
| `{{REQUIRES_PHP}}` | Minimum PHP version (default: "8.0") |
| `{{REQUIRES_PLUGINS}}` | Required plugin slugs, comma-separated (default: empty) |
| `{{LICENSE}}` | License name (default: "GPL v2 or later") |
| `{{LICENSE_URI}}` | License URL (default: "https://www.gnu.org/licenses/gpl-2.0.html") |
| `{{TEXT_DOMAIN}}` | Text domain for i18n (same as PLUGIN_SLUG) |
| `{{UPDATE_URI}}` | Update URI for custom update checking (default: false) |
| `{{NETWORK}}` | Multisite-only plugin flag (default: false) |
| `{{DB_NAME}}` | Test database name (default: "wordpress_test") |
| `{{NAMESPACE}}` | PHP namespace (e.g., "MyAwesomePlugin") |
| `{{PLUGIN_PREFIX}}` | Plugin prefix for constants (e.g., "MY_AWESOME_PLUGIN") |
| `{{PLUGIN_CONST_PREFIX}}` | Plugin constant prefix in UPPER_CASE |
| `{{PLUGIN_FUNCTION_PREFIX}}` | Plugin function prefix in snake_case |
| `{{AUTOLOAD_DIR}}` | PSR-4 autoload directory (default: "src") |
| `{{REQUIRES_PHP}}` | Minimum PHP version from the plugin header (default: "8.0") |
| `{{REQUIRES_WP}}` | Minimum WordPress version from the plugin header (default: "6.4") |

### Adding the coverage gate to an already-initialized plugin

A plugin that was set up before the coverage gate existed does not need a full re-init.
Re-running `/init-plugin` in Augment mode works and is safe — every existing file is
skipped unless you say otherwise, and `setup-composer.php` only *adds* the two missing
scripts (an existing `test` you customized is preserved with a warning) — but it also
re-runs `composer install`, which may touch `composer.lock`.

The narrower path is these three steps:

```bash
# 1. The gate script.
mkdir -p scripts
cp @everything-wp/skills/wp-plugin-dev-init/templates/coverage-gate.php.template scripts/coverage-gate.php

# 2. The <coverage> section. Idempotent, backs up first, and inserts as plain text so
#    the file keeps its own indentation — the diff is the added lines only.
php @everything-wp/skills/wp-plugin-dev-init/scripts/patch-phpunit-coverage.php phpunit.xml.dist "src"

# 3. Two composer scripts (add by hand, or re-run setup-composer.php):
#    "test:coverage":      "XDEBUG_MODE=coverage phpunit --coverage-clover=build/coverage/clover.xml"
#    "test:coverage-gate": ["@test:coverage", "php scripts/coverage-gate.php"]
```

Then `composer test:coverage-gate` once to record `.coverage-baseline`, and commit it.
On a legacy plugin that first run may report a low overall percentage — that is the point
of the ratchet: the floor is wherever you are today, and only the *new* lines must hit 80%.

### Step 4: Files to Generate

Using templates from `@everything-wp/skills/wp-plugin-dev-init/templates/`. **Apply the mode rules from Step 0** — items marked 🔴 skip entirely in Augment mode; items marked 🟡 ask before overwriting; items marked 🟢 are safe in both modes.

| # | File | Template | Greenfield | Augment |
|---|------|----------|-----------|---------|
| 1 | `{{PLUGIN_SLUG}}.php` | `plugin-main.php.template` | ✅ Generate | 🔴 **Skip — never touch existing main file** |
| 2 | `scripts/build.php` | `build.php.template` (if build script selected) | ✅ Generate | 🟡 Ask if exists |
| 3 | `.github/workflows/release.yml` | `release-workflow.yml.template` | ✅ Generate | 🟡 Ask if exists |
| 4 | `tests/bootstrap.php` | append `bootstrap-addon.php` (if PHPUnit selected) | ✅ Append | 🟢 Append only if polyfills loader missing (idempotent) |
| 5 | `src/Bootstrap.php` | `Bootstrap.php.template` (if OOP selected) | ✅ Generate | 🔴 Skip if `src/` exists; only generate when user explicitly opts in for empty `src/` |
| 6 | `src/Activator.php` | `Activator.php.template` (if OOP selected) | ✅ Generate | 🔴 Same as above |
| 7 | `src/Deactivator.php` | `Deactivator.php.template` (if OOP selected) | ✅ Generate | 🔴 Same as above |
| 8 | `phpstan.neon` | inline (if PHPStan selected) | ✅ Generate | 🟡 Ask if exists — never overwrite user's custom level / baseline / ignore patterns |
| 9 | `.phpcs.xml.dist` | inline (if PHPCS selected) | ✅ Generate | 🟡 Ask if exists — never overwrite user's custom ruleset |
| 10 | `languages/{{TEXT_DOMAIN}}.pot` | `wp i18n make-pot` | ✅ Generate | 🟡 Ask if exists — `.pot` is regenerable but may contain hand-edited headers |
| 11 | `scripts/coverage-gate.php` | `coverage-gate.php.template` (copy, no placeholders; if PHPUnit selected) | ✅ Copy | 🟡 Ask if exists |
| 12 | `phpunit.xml.dist` `<coverage>` section | `scripts/patch-phpunit-coverage.php` (idempotent injection) | ✅ Patch | 🟢 Patch — no-op when a `<coverage>` section already exists |

### Step 5: Additional Setup

After generating files:

1. **Initialize Composer** (if not exists):
   ```bash
   composer init --no-interaction
   ```

2. **Install selected development tools** (based on user selection):

   If PHPUnit selected:
   ```bash
   composer require --dev phpunit/phpunit:^9.6 wp-phpunit/wp-phpunit:^6.9 yoast/phpunit-polyfills:^2.0
   ```

   > **Version note**: PHPUnit 9.6 is required because the WordPress test suite is not compatible with PHPUnit 10/11. If the user's existing `composer.json` already pins a different PHPUnit version (e.g. ^11), this command will either fail or downgrade — **stop and confirm with the user before continuing**. The version constraints here must stay in sync with `setup-composer.php`'s `$desiredRequireDev`.

   > **Augment mode**: `composer install` (run after dependency changes) will regenerate `composer.lock` if it exists. Warn the user that they may see a lockfile diff after the run.

   If PHPStan selected:
   ```bash
   composer require --dev "phpstan/phpstan:^2.0" "szepeviktor/phpstan-wordpress:^2.0"
   ```

   > PHPStan must be `^2.0`: the `phpstan.neon` below uses the `(?)` optional-path
   > syntax in `excludePaths`, which PHPStan 1.x rejects with a config error.

   If PHP_CodeSniffer + WPCS selected:
   ```bash
   composer require --dev squizlabs/php_codesniffer wp-coding-standards/wpcs phpcompatibility/phpcompatibility-wp dealerdirect/phpcodesniffer-composer-installer
   ```

3. **Setup scripts in composer.json** (based on installed tools):
   ```json
   {
     "scripts": {
       "test": "phpunit",                    // if PHPUnit selected
       "test:install": "bash bin/install-wp-tests.sh wordpress_test root '' localhost latest",  // if PHPUnit selected
       "test:coverage": "XDEBUG_MODE=coverage phpunit --coverage-clover=build/coverage/clover.xml",  // if PHPUnit selected
       "test:coverage-gate": ["@test:coverage", "php scripts/coverage-gate.php"],  // if PHPUnit selected
       "phpstan": "phpstan analyse",         // if PHPStan selected
       "phpcs": "phpcs",                     // if PHPCS selected
       "phpcbf": "phpcbf",                   // if PHPCS selected
       "build": "php scripts/build.php"     // if local build script selected
     }
   }
   ```

   **Note on local environment compatibility (wp-env / DDEV):**

   The default `test:install` connects to `root@localhost` (native MySQL). If the user runs tests against a containerized environment, they must execute the install / test commands inside the container so the MySQL credentials resolve correctly:

   ```bash
   # wp-env
   wp-env run cli composer test:install
   wp-env run cli composer test

   # DDEV
   ddev exec composer test:install
   ddev exec composer test
   ```

   Alternatively, override the credentials inline:
   ```bash
   # wp-env (uses 'root'/'password' on the host-mapped port)
   bash bin/install-wp-tests.sh wordpress_test root password 127.0.0.1:<port> latest

   # DDEV (from host; check `ddev describe` for the port)
   bash bin/install-wp-tests.sh wordpress_test db db 127.0.0.1:<port> latest
   ```

   The scaffold itself does not generate `.wp-env.json` or `.ddev/` configs — those are the user's choice. Build script and PHPCS configs already exclude these folders so they won't leak into release zips or trigger style violations.

4. **Run WP-CLI scaffold** (if PHPUnit selected and WP-CLI available):
   ```bash
   wp scaffold plugin-tests {{PLUGIN_SLUG}}
   ```

   In Augment mode, follow Step 4's matrix — if `tests/` exists, ask before scaffolding.

5. **Clean up redundant CI configs**:

   WP-CLI scaffold creates `.circleci/` and `.travis.yml` because it assumes those CI providers. We use GitHub Actions instead, so these can usually be removed — **but only if they were just produced by scaffold, not pre-existing user content**.

   **Greenfield mode** (safe to remove unconditionally):
   ```bash
   rm -rf .circleci
   rm -f .travis.yml
   ```

   **Augment mode** (gate on whether scaffold actually ran AND user didn't have them before):
   - If you skipped `wp scaffold plugin-tests` in step 4, do **nothing** — these files are not yours to touch.
   - If you ran scaffold and `.circleci/` / `.travis.yml` are newly created by it, you may remove them. But if either existed BEFORE scaffold (rare with `--force`, but possible), do not delete — back up or leave as-is.
   - Safe default in Augment mode: **leave both files alone** and tell the user to delete manually if they wish.

6. **Create configuration files** (based on installed tools):

   **Augment mode**: for `phpstan.neon` and `.phpcs.xml.dist`, follow Step 4's matrix — ask before overwriting any existing file.

   Both files ship as templates in
   `@everything-wp/skills/wp-plugin-dev-init/templates/` (`phpstan.neon.template`,
   `phpcs.xml.dist.template`) and are what `scripts/init.sh` writes — copy from
   there rather than retyping, so the two paths cannot drift.

   If PHPStan selected and `phpstan.neon` does not exist, create:
   ```neon
   includes:
       - vendor/szepeviktor/phpstan-wordpress/extension.neon
   parameters:
       level: 5
       # Scan the whole plugin root instead of a hard-coded directory list —
       # PHPStan aborts with "Path ... does not exist" when a listed path is
       # missing, and a plugin's layout (includes/, src/, admin/, ...) varies.
       paths:
           - .
       excludePaths:
           # "(?)" marks the path as optional (PHPStan >= 2.0). Without it PHPStan
           # aborts when an excluded directory does not exist yet — build/ only
           # appears after `composer build`, node_modules/ only with an npm setup.
           - vendor
           - node_modules (?)
           - build (?)
           # tests/ depends on the WP test framework (WP_UnitTestCase), which only
           # exists after `composer test:install` puts it in /tmp/wordpress-tests-lib.
           # That path differs between CI and local machines — same reasoning as the
           # /tests/* exclude in .phpcs.xml.dist.
           - tests (?)
   ```

   If PHPCS selected and `.phpcs.xml.dist` does not exist, create:
   ```xml
   <?xml version="1.0"?>
   <ruleset name="WordPress Plugin Coding Standards">
       <description>Coding standards for the {{PLUGIN_NAME}} plugin.</description>

       <file>.</file>

       <!-- Directories that are not plugin source or are compiled/vendored output. -->
       <exclude-pattern>/vendor/*</exclude-pattern>
       <exclude-pattern>/node_modules/*</exclude-pattern>
       <exclude-pattern>/build/*</exclude-pattern>
       <exclude-pattern>/scripts/*</exclude-pattern>
       <exclude-pattern>/tests/*</exclude-pattern>
       <exclude-pattern>/bin/*</exclude-pattern>
       <exclude-pattern>/.claude/*</exclude-pattern>
       <!-- Local env configs (wp-env / DDEV) — not part of plugin source. -->
       <exclude-pattern>/.wp-env/*</exclude-pattern>
       <exclude-pattern>/.ddev/*</exclude-pattern>

       <arg value="sp"/>
       <arg name="basepath" value="."/>
       <arg name="colors"/>
       <arg name="extensions" value="php"/>
       <arg name="parallel" value="8"/>

       <!-- Check PHP cross-version compatibility down to the plugin's minimum. -->
       <config name="testVersion" value="{{REQUIRES_PHP}}-"/>
       <rule ref="PHPCompatibilityWP"/>

       <!-- WordPress Coding Standards (Core, Docs, Extra). -->
       <config name="minimum_wp_version" value="{{REQUIRES_WP}}"/>
       <rule ref="WordPress"/>

       <!-- PSR-4 autoloaded classes use their own file naming, not WP's. -->
       <rule ref="WordPress.Files.FileName">
           <exclude-pattern>/{{AUTOLOAD_DIR}}/*</exclude-pattern>
       </rule>

       <!-- Enforce the plugin text domain for all translation functions. -->
       <rule ref="WordPress.WP.I18n">
           <properties>
               <property name="text_domain" type="array">
                   <element value="{{TEXT_DOMAIN}}"/>
               </property>
           </properties>
       </rule>

       <!-- Require the plugin prefix on all global functions, classes and constants. -->
       <rule ref="WordPress.NamingConventions.PrefixAllGlobals">
           <properties>
               <property name="prefixes" type="array">
                   <element value="{{PLUGIN_FUNCTION_PREFIX}}"/>
                   <element value="{{NAMESPACE}}"/>
                   <element value="{{PLUGIN_PREFIX}}"/>
               </property>
           </properties>
       </rule>
   </ruleset>
   ```

6.5 **Set up the coverage gate** (if PHPUnit selected):
   ```bash
   # Copy the gate script (no placeholders to substitute).
   mkdir -p scripts
   cp @everything-wp/skills/wp-plugin-dev-init/templates/coverage-gate.php.template scripts/coverage-gate.php

   # Inject a <coverage> section into the scaffolded phpunit.xml.dist. Idempotent:
   # it exits without changes when the config already has one.
   php @everything-wp/skills/wp-plugin-dev-init/scripts/patch-phpunit-coverage.php phpunit.xml.dist "{{AUTOLOAD_DIR}}"
   ```

   `wp scaffold plugin-tests` produces no coverage configuration at all, so without this
   step PHPUnit has no source set and refuses to build a report. The injected section sets
   `processUncoveredFiles="true"` — without it, a class no test ever touches drops out of
   the denominator and inflates the percentage.

   ⚠️ That flag makes php-code-coverage `include_once` every uncovered file in the source
   set, so only point it at the PSR-4 autoload directory (`src/`), where files just declare
   classes. A procedural directory such as `includes/` can fatal at report time on a
   top-level side effect or a redeclared function. To widen the scope later, add the
   directory to `<include>` and put anything unsafe in an `<exclude>` — do not turn
   `processUncoveredFiles` off, or untested files silently stop counting.

   In Augment mode, ask before overwriting an existing `scripts/coverage-gate.php`; the
   `<coverage>` patch is always safe to run (it backs the file up and no-ops when present).

7. **Verify installation** (if PHPUnit selected):
   ```bash
   composer test:install
   composer test
   composer test:coverage-gate   # needs PCOV or Xdebug; exits 2 when neither is present
   ```

   > The first `test:coverage-gate` run records the current overall coverage in
   > `.coverage-baseline` and passes. **Commit that file** — it is the shared floor that
   > coverage may not fall more than 0.5 points below, for both CI and teammates. Never add
   > it to `.gitignore`. Coverage reports themselves land in `build/coverage/`, which is
   > already ignored via `/build/`.

   > **⚠️  Data loss warning**: `bin/install-wp-tests.sh` **drops and recreates the configured test database** (`wordpress_test` by default). If the user has real data in a database with that name, it will be lost. Before running `composer test:install`:
   > - Confirm the test DB name does not collide with any real DB (use a different name like `wordpress_test_<plugin-slug>` if in doubt)
   > - In Augment mode, **ask the user explicitly** before running this command for the first time
   > - In wp-env / DDEV environments, this command is gated by `init.sh` (auto-skipped) — only host-mode native MySQL is at risk

8. **Build to verify** (if local build script selected):
   ```bash
   composer build
   ```

9. **Setup Internationalization (i18n)**:
   ```bash
   # Create languages directory
   mkdir -p languages

   # Generate .pot file using WP-CLI
   wp i18n make-pot . languages/{{TEXT_DOMAIN}}.pot --domain={{TEXT_DOMAIN}}
   ```

   This creates:
   - `languages/` directory for translation files
   - `languages/{{TEXT_DOMAIN}}.pot` — Template file for translations

   **Augment mode**: if `languages/{{TEXT_DOMAIN}}.pot` already exists, ask before regenerating. `.pot` is technically regenerable from source, but the user may have:
   - Hand-edited header comments / translator notes
   - A different text domain than the one auto-detected (running with the new one would leave both files in `languages/`)

   Default to skip in Augment mode; let the user run `wp i18n make-pot` manually when they're ready.

## Example Interaction

```
User: /init-plugin

Claude: I'll help you initialize a WordPress plugin development environment.

[Uses AskUserQuestion to ask about plugin details]

User: [Answers questions - selects PHPUnit, PHPStan, and local build script]

Claude: Great! I have all the information needed:
- Plugin Name: my-awesome-plugin
- Plugin Slug: my-awesome-plugin
- Namespace: MyAwesomePlugin
- Database: root@localhost (no password)
- Development Tools: PHPUnit, PHPStan
- Local Build Script: Yes

Let me set up your development environment...

[Installs PHPUnit and PHPStan packages]
[Creates phpstan.neon configuration]
[Creates scripts/build.php]
[Runs WP-CLI scaffold for tests]
[Verifies test environment]
[Runs composer build to verify]
```

## Requirements

- WP-CLI (recommended)
- Composer
- MySQL/MariaDB
- Git
- Subversion (svn) - For WordPress test suite

## Templates Location

All templates are located at:
```
@everything-wp/skills/wp-plugin-dev-init/templates/
```

## Related Commands

- `/plan` - Create implementation plan before coding
- Use `do-skill` skill for executing based on skill knowledge

## Related Skills

- `wp-plugin-dev-init` - The underlying skill with full documentation
- `wp-backend` - WordPress backend development patterns

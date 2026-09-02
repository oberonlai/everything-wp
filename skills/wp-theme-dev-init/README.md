# WordPress Theme Development Initialization Skill

A complete automation skill for scaffolding a WordPress theme — **classic**
(PHP template hierarchy) or **block** (block templates + `theme.json`) — and
its development environment, following the official Theme Handbook.

> WordPress officially recommends **block themes** as the modern method;
> classic themes remain fully supported. This skill scaffolds either type.

## Features

- ✅ Classic theme template hierarchy scaffold (`index.php`, `header.php`, …)
- ✅ Block theme scaffold (`theme.json`, `templates/*.html`, `parts/*.html`)
- ✅ `functions.php` with official `add_theme_support` setup (minimal for block)
- ✅ Existing-theme detection (Augment mode) incl. classic/block type
- ✅ PHP_CodeSniffer + WPCS coding standards
- ✅ PHPStan static analysis (`szepeviktor/phpstan-wordpress`)
- ✅ PHPUnit with a theme-aware test bootstrap
- ✅ Internationalization (i18n) with `.pot` generation
- ✅ GitHub Actions workflow (qa + test + release)
- ✅ Build script for release packaging
- ✅ Greenfield / Augment dual-mode safety

## Installation

This skill is located at:
```
skills/wp-theme-dev-init/
```

## Usage

### Automatic Trigger

Say to the AI assistant:
```
Initialize WordPress theme development
```

Or in Chinese:
```
請幫我初始化 WordPress 佈景主題開發
```

Or run the command:
```
/init-theme
```

### Manual Execution (Augment mode only)

```bash
bash skills/wp-theme-dev-init/scripts/init.sh
```

`init.sh` handles the Augment path (existing theme). The Greenfield path (new
theme) is executed by the agent following `commands/init-theme.md`.

## Directory Layout of a Generated Classic Theme

```
my-cool-theme/
├── style.css              # Required — theme header + starter CSS.
├── index.php              # Required — fallback template.
├── functions.php          # Loads inc/setup.php and inc/enqueue.php.
├── header.php
├── footer.php
├── sidebar.php
├── single.php
├── page.php
├── archive.php
├── search.php
├── 404.php
├── comments.php
├── template-parts/
│   ├── content.php
│   └── content-none.php
├── inc/
│   ├── setup.php          # after_setup_theme: supports, menus, widgets, i18n.
│   └── enqueue.php        # wp_enqueue_scripts: styles and scripts.
├── tests/
│   ├── bootstrap.php      # Theme-aware PHPUnit bootstrap.
│   └── test-sample.php
├── bin/
│   └── install-wp-tests.sh
├── assets/                # css / js / images (your own).
├── languages/
│   └── my-cool-theme.pot
├── screenshot.png         # Add manually — recommended 1200×900.
├── readme.txt
├── composer.json          # Dev tools + scripts.
├── .phpcs.xml.dist
├── phpstan.neon
├── phpunit.xml.dist
├── scripts/build.php
├── scripts/coverage-gate.php
└── .github/workflows/release.yml
```

## Directory Layout of a Generated Block Theme

```
my-cool-theme/
├── style.css              # Required — theme header only; styles live in theme.json.
├── theme.json             # Settings, styles, and template-part registration (v3).
├── functions.php          # Minimal: text domain, editor style, stylesheet enqueue.
├── templates/
│   ├── index.html         # Required — its presence marks this as a block theme.
│   ├── single.html
│   ├── page.html
│   ├── archive.html
│   ├── search.html
│   └── 404.html
├── parts/
│   ├── header.html
│   └── footer.html
├── tests/ · bin/ · languages/ · scripts/ · .github/   # Same tooling as classic.
├── composer.json · .phpcs.xml.dist · phpstan.neon · phpunit.xml.dist
└── screenshot.png         # Add manually — recommended 1200×900.
```

## Composer Scripts

| Script | Purpose |
|--------|---------|
| `composer phpcs` | Check coding standards |
| `composer phpcbf` | Auto-fix coding standard violations |
| `composer phpstan` | Run static analysis |
| `composer test:install` | Install the WordPress test suite (drops & recreates the test DB) |
| `composer test` | Run PHPUnit tests |
| `composer test:coverage` | Run tests with coverage → `build/coverage/clover.xml` (needs PCOV or Xdebug) |
| `composer test:coverage-gate` | Run coverage, then enforce diff coverage ≥80% and the overall ratchet |
| `composer build` | Build a distributable theme ZIP |
| `composer make-pot` | Regenerate the translation template |

## Requirements

- Composer
- WP-CLI (for i18n; optional)
- MySQL/MariaDB + Subversion (svn) — for `composer test:install`
- PCOV (`pecl install pcov`, recommended) or Xdebug — required by `composer test:coverage`.
  `init.sh` detects it and offers to run `pecl install pcov` for you; declining is fine, it
  only means coverage reports as `N/A` until you install one.
- Git

## Release Flow

1. Update the `Version` field in `style.css`.
2. `git tag v1.0.1`
3. `git push origin v1.0.1`
4. GitHub Actions runs PHPCS, builds the ZIP, and creates the Release.

## Related

- `/init-plugin` — the plugin counterpart of this command.
- `wp-frontend` — WordPress frontend development patterns.
- `wp-backend` — WordPress backend development patterns.

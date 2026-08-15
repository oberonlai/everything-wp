---
name: wp-block-themes
description: "Use when developing WordPress block themes: theme.json (global settings/styles), templates and template parts, patterns, style variations, and Site Editor troubleshooting (style hierarchy, overrides, caching)."
compatibility: "Targets WordPress 6.9+ (PHP 7.2.24+). Filesystem-based agent with bash + node. Some workflows require WP-CLI."
---

# WP Block Themes

## When to use

Use this skill for block theme work such as:

- editing `theme.json` (presets, settings, styles, per-block styles)
- adding or changing templates (`templates/*.html`) and template parts (`parts/*.html`)
- adding patterns (`patterns/*.php`) and controlling what appears in the inserter
- adding style variations (`styles/*.json`)
- debugging “styles not applying” / “editor doesn’t reflect theme.json”

## Anti-patterns — do NOT write classic-theme code in a block theme

The most common failure mode is falling back to classic PHP-templating habits. In a block
theme, these are **wrong** — reach for the block-native equivalent instead:

| ❌ Classic-theme habit (do not do)                                   | ✅ Block-theme equivalent (do this)                                        |
|----------------------------------------------------------------------|---------------------------------------------------------------------------|
| Create `page.php` / `single.php` / `archive.php` / `index.php` for layout | Add `templates/page.html` / `single.html` / `archive.html` / `index.html` (block markup) |
| `get_header()` / `get_footer()` / `get_sidebar()`                    | `parts/header.html` / `parts/footer.html` referenced via `<!-- wp:template-part -->` |
| `get_template_part( 'template-parts/…' )`                            | `parts/*.html` + `wp:template-part` block                                 |
| Hardcode colors / fonts / spacing in CSS or inline styles            | Define presets in `theme.json` (`settings.color`, `typography`, `spacing`); reference as tokens |
| Push page layout / structure through `functions.php` enqueues        | `functions.php` is for registration/hooks only; layout lives in templates + patterns |
| `wp_head()` / `wp_footer()` boilerplate in a PHP template            | Handled automatically by the block template renderer — do not add         |
| The Loop (`while ( have_posts() )`) in a PHP file                     | `wp:query` / `wp:post-template` blocks in the template                    |
| A `template-parts/` folder                                           | A `parts/` folder (block theme convention)                                |

Reusable, multi-block layout chunks go in `patterns/*.php` (PHP file, but the body is
block markup registered via the pattern header), **not** PHP partials. If a task seems to
require a classic PHP template, stop and confirm the project is genuinely a block theme
before proceeding.

## Inputs required

- Repo root and which theme is targeted (theme directory if multiple exist).
- Target WordPress version range (theme.json version and features vary by core version).
- Where the issue manifests: Site Editor, post editor, frontend, or all.

## Procedure

### 0) Locate block theme roots

Detect theme roots + key folders (run from the project root):
- `node @everything-wp/skills/wp-block-themes/scripts/detect_block_themes.mjs`

If multiple themes exist, pick one and scope all changes to that theme root.

### 1) Create a new block theme (if needed)

If you are creating a new block theme from scratch (or converting a classic theme):

- **Prefer `/init-theme` (block mode)** — it scaffolds the full structure
  (style.css, theme.json, templates/, parts/) plus PHPCS/PHPStan/PHPUnit/CI
  tooling. To clone a design from a reference URL or mockups, use
  `/make-block` instead.
- Be explicit about the minimum supported WordPress version because `theme.json` schema versions differ.

Read:
- `references/creating-new-block-theme.md`

After creating the theme root, re-run `detect_block_themes` and continue below.

### 2) Confirm theme type and override expectations

- Block theme indicators:
  - `theme.json` present
  - `templates/` and/or `parts/` present
- Remember the style hierarchy:
  - core defaults → theme.json → child theme → user customizations
  - user customizations can make theme.json edits appear “ignored”

Read:
- `references/debugging.md` (style hierarchy + fastest checks)

### 3) Make `theme.json` changes safely

Decide whether you are changing:

- **settings** (what the UI allows): presets, typography scale, colors, layout, spacing
- **styles** (how it looks by default): CSS-like rules for elements/blocks

Read:
- `references/theme-json.md`

### 4) Templates and template parts

- Templates live under `templates/` and are HTML.
- Template parts live under `parts/` and must not be nested in subdirectories.

Read:
- `references/templates-and-parts.md`

### 5) Patterns

Prefer filesystem patterns under `patterns/` when you want theme-owned patterns.

Read:
- `references/patterns.md`

### 6) Style variations

Style variations are JSON files under `styles/`. Note: once a user picks a style variation, that selection is stored in the DB, so changing the file may not “update what the user sees” automatically.

Read:
- `references/style-variations.md`

## Verification

- Site Editor reflects changes where expected (Styles UI, templates, patterns).
- Frontend renders with expected styles.
- If styles aren’t changing, confirm whether user customizations override theme defaults.
- Run the repo’s build/lint scripts if assets are involved (fonts, custom JS/CSS build).

## Failure modes / debugging

Start with:

- `references/debugging.md`

Common issues:

- wrong theme root (editing an inactive theme)
- user customizations override your defaults
- invalid `theme.json` shape/typos prevent application
- templates/parts in wrong folders (or nested parts)

## Escalation

If upstream behavior is unclear, consult canonical docs:

- Theme Handbook and Block Editor Handbook for `theme.json`, templates, patterns, and style variations.

## Related

- `wp-theme-dev-init` / `/init-theme` — scaffold a new block (or classic) theme with full tooling.
- `wp-block-theme-pipeline` / `/make-block` — clone a reference site/mockups into a block theme design system.
- `wp-frontend` — CSS/JS/Gutenberg frontend conventions.

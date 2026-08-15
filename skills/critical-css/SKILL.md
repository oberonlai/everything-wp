---
name: critical-css
description: "Use when improving a WordPress theme's Lighthouse/PageSpeed FCP & LCP by generating and inlining above-the-fold (critical) CSS. Extracts critical CSS from a live/staging URL with penthouse, inlines it in <head>, makes the rest of the CSS non-blocking, and removes the emoji script from the critical path. Works for classic and block themes."
compatibility: "Node 18+ (built-in fetch). penthouse (bundles puppeteer/chromium) installed on demand. Needs a rendered staging/prod URL — cannot run against an empty new theme."
---

# Critical CSS

Turn "render-blocking CSS is killing FCP/LCP" into a repeatable fix: extract the CSS the
first screen actually uses, inline it, and defer everything else. In the reference case
this moved a WordPress homepage from a render-blocking-bound score into the 95–100 range.

## When to use

- Lighthouse / PageSpeed flags **render-blocking CSS**, or FCP/LCP is high while TBT/CLS
  are fine (the classic "everything waits on the stylesheet" profile).
- You want to standardize the inline-critical-CSS technique across themes.

Do **not** reach for this before there is a rendered page to analyze — critical CSS is
extracted from a real above-the-fold render, so a brand-new empty theme has nothing to
extract. Build the theme first, deploy to staging, then run this.

See also `@everything-wp/rules/performance-lighthouse.md` — this skill is the stronger
"§1 kill render-blocking resources" technique.

## What this delivers

1. `assets/css/critical.min.css` — the extracted above-the-fold CSS (a build artifact).
2. An enqueue wiring that **inlines** it in `<head>`, loads the rest **non-blocking**,
   and **dequeues** the emoji script. The wiring is graceful: if the file is absent, the
   theme loads styles normally.

## Prerequisite

penthouse (API-only; it bundles puppeteer/chromium). Either add it to the theme:

```bash
npm i -D penthouse
```

or run the generator ad-hoc without installing into the project:

```bash
npx -y -p penthouse node @everything-wp/skills/critical-css/scripts/generate-critical-css.mjs --url=...
```

## Procedure

### 1) Generate the critical CSS from a real URL

Run against the **rendered staging/prod homepage** (or whichever template you're tuning).
Mobile viewport is the default because Lighthouse scores mobile:

```bash
node @everything-wp/skills/critical-css/scripts/generate-critical-css.mjs \
  --url=https://staging.example.com \
  --out=assets/css/critical.min.css
```

- Omit `--css` to auto-collect every `<link rel="stylesheet">` the page loads.
- Or pass explicit sources: `--css=assets/css/main.css --css=style.css` (repeatable).
- Override the viewport with `--width` / `--height` if needed.

The script prints a **coverage sanity check**: above-the-fold selectors (`header`, `hero`,
`container`, `body`, `:root`) should be present; below-the-fold ones (`footer`, `comment`,
`single-post`, `woocommerce`) should be absent. A missing `nav` is acceptable when the
mobile menu is collapsed off-screen — it comes back when the full CSS loads.

### 2) Wire up the enqueue

Copy `@everything-wp/skills/critical-css/templates/critical-css-enqueue.php` into the
theme's enqueue file (classic: `inc/enqueue.php`; block theme: `functions.php`). Replace
`{{PREFIX}}` / `{{SLUG}}` / `{{CONST}}` and list the style handles to defer in
`{{PREFIX}}_non_blocking_handles()`. It:

- inlines `critical.min.css` at `wp_head` priority 1,
- rewrites the listed stylesheets to the `media="print"` → `onload` swap (with a
  `<noscript>` fallback), **only when** critical CSS is present,
- removes the emoji detection script from the critical path.

Do not chain a stylesheet's dependency on the font stylesheet — that reintroduces a
blocking waterfall. Keep font CSS independent and non-blocking.

### 3) Verify no broken above-the-fold

This is the one manual gate that matters. Inlining a too-small critical set breaks the
first screen. Re-run Lighthouse and inspect the **rendered screenshot** (or the
`final-screenshot` / `full-page-screenshot` audit in the JSON report). Confirm header,
hero title, buttons, and fonts render correctly. If something is unstyled above the fold,
its selectors were missed — widen the viewport or add the source CSS and regenerate.

### 4) Regenerate when the first screen changes

Critical CSS is a snapshot. **Any change to above-the-fold markup or styles** (hero copy,
header, a color token used in the first screen, a new above-the-fold block) means the
inlined CSS is stale — regenerate with step 1 and re-verify.

## Block theme note

Block themes deliver styles via `theme.json` + per-block styles, and core already inlines
some block CSS. penthouse still extracts correctly from the rendered page, and the inline
+ non-blocking wiring still applies to any `wp_enqueue_style` the theme registers. But
audit first: if the theme has almost no enqueued stylesheets (all styles come from
`theme.json`), there may be little render-blocking CSS to fix — confirm the Lighthouse
report actually flags render-blocking before doing this.

## Troubleshooting

- **Changes don't show on the live site**: it's almost always caching, not your code.
  Page cache / CDN keep serving old HTML, and some hosts (e.g. Kinsta) don't recompile
  PHP OPcache immediately. Confirm the file itself is new with a cache-buster query param,
  then purge page cache + CDN (and reset OPcache if needed).
- **`penthouse is not installed`**: see Prerequisite above.

#!/usr/bin/env node
// Generate above-the-fold ("critical") CSS for a rendered WordPress page using penthouse.
//
// Usage:
//   node generate-critical-css.mjs --url=https://staging.example.com [options]
//
// Options:
//   --url=<url>        (required) The rendered page to analyze — use the real staging/prod URL.
//   --css=<path>       Full CSS source to filter from. Repeatable. If omitted, the script
//                      auto-collects every <link rel="stylesheet"> the page loads.
//   --out=<path>       Output file. Default: assets/css/critical.min.css
//   --width=<px>       Viewport width. Default: 393  (mobile — matches Lighthouse mobile).
//   --height=<px>      Viewport height. Default: 852
//
// Prerequisite: penthouse (bundles puppeteer/chromium). Run one of:
//   npm i -D penthouse          # then: node scripts/generate-critical-css.mjs ...
//   npx -y -p penthouse node scripts/generate-critical-css.mjs ...

import fs from "node:fs";
import path from "node:path";

function parseArgs(argv) {
  const args = { css: [] };
  for (const raw of argv.slice(2)) {
    const m = raw.match(/^--([^=]+)=(.*)$/);
    if (!m) {
      continue;
    }
    const [, key, val] = m;
    if ("css" === key) {
      args.css.push(val);
    } else {
      args[key] = val;
    }
  }
  return args;
}

// Conservative minify: strip comments and collapse whitespace without touching values.
function minifyCss(css) {
  return css
    .replace(/\/\*[\s\S]*?\*\//g, "") // Remove comments.
    .replace(/\s*([{}:;,])\s*/g, "$1") // Trim around delimiters.
    .replace(/;}/g, "}") // Drop trailing semicolons.
    .replace(/\n+/g, "\n")
    .trim();
}

async function fetchText(url) {
  const res = await fetch(url);
  if (!res.ok) {
    throw new Error(`Fetch failed ${res.status} for ${url}`);
  }
  return res.text();
}

// Auto-collect all stylesheet hrefs the page links, then fetch + concat them.
async function collectCssFromPage(pageUrl) {
  const html = await fetchText(pageUrl);
  const base = new URL(pageUrl);
  const hrefs = [];
  const linkRe = /<link\b[^>]*rel=["']?stylesheet["']?[^>]*>/gi;
  let match;
  while ((match = linkRe.exec(html)) !== null) {
    const hrefMatch = match[0].match(/href=["']([^"']+)["']/i);
    if (hrefMatch) {
      hrefs.push(new URL(hrefMatch[1], base).href);
    }
  }
  const unique = [...new Set(hrefs)];
  console.log(`  Found ${unique.length} stylesheet(s) on the page.`);
  const parts = [];
  for (const href of unique) {
    try {
      parts.push(await fetchText(href));
    } catch (err) {
      console.warn(`  ⚠️  Skipped ${href}: ${err.message}`);
    }
  }
  return parts.join("\n");
}

// Sanity-check coverage: above-the-fold selectors should be present; below-the-fold absent.
function reportCoverage(critical) {
  const present = ["header", "hero", "container", "body", ":root", "nav"];
  const leaked = ["footer", "comment", "single-post", "woocommerce", "wp-block-post-comments"];
  const has = (needle) => critical.toLowerCase().includes(needle);
  console.log("\n  Coverage sanity check:");
  console.log(
    "  Above-the-fold present : " +
      present.map((s) => `${has(s) ? "✓" : "✗"} ${s}`).join("  ")
  );
  const leaks = leaked.filter((s) => has(s));
  if (leaks.length) {
    console.log(`  ⚠️  Below-the-fold leaked (consider trimming): ${leaks.join(", ")}`);
  } else {
    console.log("  Below-the-fold leaked  : none ✓");
  }
  console.log(
    "  Re-check any ✗ above — a missing 'nav' is OK if the mobile menu is collapsed off-screen.\n"
  );
}

async function main() {
  const args = parseArgs(process.argv);
  if (!args.url) {
    console.error("Error: --url is required (the rendered staging/prod page to analyze).");
    process.exit(1);
  }
  const out = args.out || "assets/css/critical.min.css";
  const width = Number(args.width || 393);
  const height = Number(args.height || 852);

  let penthouse;
  try {
    ({ default: penthouse } = await import("penthouse"));
  } catch {
    console.error(
      "Error: penthouse is not installed. Run `npm i -D penthouse` (bundles puppeteer),\n" +
        "or invoke via `npx -y -p penthouse node scripts/generate-critical-css.mjs ...`."
    );
    process.exit(1);
  }

  console.log(`Analyzing ${args.url}  (viewport ${width}×${height})`);
  let cssString = "";
  if (args.css.length) {
    console.log(`  Using ${args.css.length} local CSS source file(s).`);
    cssString = args.css.map((p) => fs.readFileSync(p, "utf8")).join("\n");
  } else {
    console.log("  No --css given; auto-collecting stylesheets from the page.");
    cssString = await collectCssFromPage(args.url);
  }
  if (!cssString.trim()) {
    console.error("Error: no CSS source collected. Pass --css=<path> explicitly.");
    process.exit(1);
  }

  const raw = await penthouse({
    url: args.url,
    cssString,
    width,
    height,
    timeout: 60000,
  });

  const minified = minifyCss(raw);
  const outPath = path.resolve(out);
  fs.mkdirSync(path.dirname(outPath), { recursive: true });
  fs.writeFileSync(outPath, minified, "utf8");

  reportCoverage(minified);
  const kb = (Buffer.byteLength(minified, "utf8") / 1024).toFixed(1);
  console.log(`Wrote ${outPath}  (${kb} KB).`);
  console.log(
    "Next: inline this file in <head>, load the rest non-blocking, then re-run Lighthouse\n" +
      "and confirm the above-the-fold screenshot is not broken. Regenerate whenever the\n" +
      "above-the-fold markup or styles change."
  );
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});

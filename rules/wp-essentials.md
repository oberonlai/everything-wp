# WordPress Essentials

Core WordPress-specific rules that must ALWAYS be followed. These are the most critical and commonly violated standards.

## 1. WordPress-Specific PHP Rules

### Yoda Conditions (CRITICAL)
Put constants/literals on LEFT, variables on RIGHT:

```php
// ✅ CORRECT
if ( true === $the_force ) { }
if ( 10 === $count ) { }
if ( 'publish' === $post->post_status ) { }

// ❌ WRONG
if ( $the_force === true ) { }
if ( $count === 10 ) { }
```

**Why**: Prevents accidental assignment bugs (`=` instead of `==`)

### Long Array Syntax (CRITICAL)
Use `array()`, NOT `[]`:

```php
// ✅ CORRECT
$args = array( 'post_type' => 'post' );

// ❌ WRONG
$args = [ 'post_type' => 'post' ];
```

### WordPress Functions Priority
Always use WordPress functions over PHP native:

```php
// ✅ CORRECT
wp_remote_get( $url );
wp_json_encode( $data );
wp_safe_redirect( $url );

// ❌ WRONG
file_get_contents( $url );
json_encode( $data );
header( 'Location: ' . $url );
```

### Hook Naming with Interpolation
Use curly braces and double quotes for dynamic hooks:

```php
// ✅ CORRECT
do_action( "{$new_status}_{$post->post_type}", $post );

// ❌ WRONG
do_action( $new_status . '_' . $post->post_type, $post );
```

### Text Domain Must Be String Constant

```php
// ✅ CORRECT
__( 'Hello', 'myplugin' );

// ❌ WRONG
__( 'Hello', $domain );  // Can't use variable
```

---

## 2. Security (CRITICAL)

### Nonce Verification (ALWAYS Required)

```php
// Generate nonce
wp_nonce_field( 'myplugin_action', 'myplugin_nonce' );

// Verify nonce (REQUIRED before processing)
if ( ! wp_verify_nonce( $_POST['myplugin_nonce'], 'myplugin_action' ) ) {
    wp_die( 'Security check failed' );
}
```

### Sanitize Input, Escape Output

```php
// INPUT: Sanitize
$title = sanitize_text_field( $_POST['title'] );
$content = wp_kses_post( $_POST['content'] );
$url = esc_url_raw( $_POST['url'] );
$id = absint( $_POST['id'] );

// OUTPUT: Escape
echo esc_html( $text );
echo '<input value="' . esc_attr( $value ) . '">';
echo '<a href="' . esc_url( $url ) . '">Link</a>';
```

### Database Queries (ALWAYS use prepare)

```php
// ✅ CORRECT
$wpdb->query(
    $wpdb->prepare(
        "UPDATE $wpdb->posts SET post_title = %s WHERE ID = %d",
        $title,
        $id
    )
);

// ❌ WRONG - SQL Injection Risk
$wpdb->query( "UPDATE $wpdb->posts SET post_title = '$title' WHERE ID = $id" );
```

### Permission Checks

```php
// Check capability before operations
if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( 'Permission denied' );
}

// Check post-specific permission
if ( ! current_user_can( 'edit_post', $post_id ) ) {
    wp_die( 'Permission denied' );
}
```

---

## 3. Code Quality

### Visibility Declaration (REQUIRED)
All class properties and methods MUST declare visibility:

```php
// ✅ CORRECT
class My_Class {
    private $private_var;
    protected $protected_var;
    public $public_var;
    
    public function public_method() { }
    private function private_method() { }
}

// ❌ WRONG
class My_Class {
    var $some_var;  // Missing visibility
    function some_method() { }  // Missing visibility
}
```

### File Naming Convention

```php
// Class: MyPlugin_Settings_Page
// File:  class-myplugin-settings-page.php

// Class: WP_Error
// File:  class-wp-error.php
```

---

## 4. Testing Requirements

### TDD Workflow (REQUIRED)
1. Write failing test first (RED)
2. Write minimal code to pass (GREEN)
3. Refactor and improve (REFACTOR)

### Coverage Requirement
The single source of truth for coverage thresholds is **§11 Testing Requirements**. In short:
- **Diff coverage ≥ 80%** — of the executable lines this change adds or modifies
- **Overall coverage must not regress** below `.coverage-baseline` by more than 0.5 points
- All public methods must have tests
- Critical paths must have integration tests

### PHPUnit Setup
```bash
# Install dependencies
composer require --dev phpunit/phpunit
composer require --dev yoast/phpunit-polyfills

# Run tests
composer test
```

---

## 5. PHPStan Configuration

### Baseline Level: 5

Level 5 is what `/init-plugin` and `/init-theme` generate. Raise it project by
project once the codebase is clean — do not lower it.

```neon
# phpstan.neon
includes:
    # Teaches PHPStan the WordPress function/class signatures. Without this
    # include the szepeviktor package is installed but has no effect.
    - vendor/szepeviktor/phpstan-wordpress/extension.neon
parameters:
    level: 5
    # Scan the project root, not a hard-coded directory list: PHPStan aborts
    # with "Path ... does not exist" when a listed path is missing, and layouts
    # differ (src/, includes/, blocks/, ...).
    paths:
        - .
    excludePaths:
        # "(?)" marks the path as optional (PHPStan >= 2.0) — without it PHPStan
        # aborts when the directory does not exist yet.
        - vendor
        - node_modules (?)
        - build (?)
        - tests (?)
```

> Raising the level on an existing codebase: generate a baseline
> (`vendor/bin/phpstan analyse --generate-baseline`), commit it, and shrink it
> over time. Never narrow `paths` to hide errors — a path that later disappears
> aborts PHPStan entirely.

### Run Analysis
```bash
composer exec phpstan analyse
```

---

---

## 11. Testing Requirements

**Rule**: **diff coverage ≥ 80%** — of the executable lines the current change adds or
modifies, at least 80% must be covered by tests. Overall coverage additionally may not fall
more than 0.5 points below `.coverage-baseline` (the ratchet).

Diff coverage, not an absolute overall percentage, is the gate: an existing project can
never pass an absolute threshold on day one, but every line it *adds* can be tested. This
is also what `/review` uses to judge whether the tests written during `/todo` are adequate.

```bash
composer test                # Run tests (fast, no coverage)
composer test:coverage       # Run tests with coverage → build/coverage/clover.xml
composer test:coverage-gate  # Run coverage, then enforce the thresholds
```

`test:coverage` needs a coverage driver: **PCOV** (`pecl install pcov`, fast, line coverage)
or **Xdebug** (`XDEBUG_MODE=coverage`, slower, adds branch coverage). Without one, the gate
exits with code **2 = cannot measure** — which is neither a pass nor a failure. Never report
a coverage number that did not come from an actual gate run.

Gate exit codes: `0` pass · `1` below threshold or regressed · `2` cannot measure.

**Critical features that must have tests**:
- Plugin activation/deactivation
- Settings save and read
- Database operations (CRUD)
- REST API endpoints
- Security (nonces, capabilities)

**For the depth ladder** (when to climb from unit tests to branch coverage or mutation testing): see `@everything-wp/rules/acceptance-criteria.md` §4.

**For how assertions are written and how a red test is diagnosed** (observe the real output before asserting; a newly failing test is the assertion's fault until proven otherwise; never weaken an assertion to reach green): see `@everything-wp/rules/test-assertions.md`.

---

## 12. Static Analysis

**Rule**: PHPStan level ≥ 5

```bash
composer require --dev phpstan/phpstan
composer require --dev szepeviktor/phpstan-wordpress

vendor/bin/phpstan analyse
```

**Requirements**:
- PHPStan level 5 or higher
- WordPress stubs loaded
- No new baseline errors

**For complete PHPStan setup**: See `@wp-backend/phpstan.md`

---

## Learned Rules

Rules promoted from real `/review` and `/verify` findings — mistakes the AI actually made in this project. Appended only after human approval; deduped against all sections above before proposing. Each entry: `###` title, one-line rule, minimal ✅/❌ example, and origin (command + date).

<!-- Accepted proposals are appended below this line. -->

### OAuth / Social Login Binding Must Verify Initiator, Not Landing Session

In any third-party login/binding callback (LINE, Google, FB…), **never** decide which site account to bind using only the landing browser's current session (`wp_validate_auth_cookie()` / `get_current_user_id()`). A callback is a no-nonce top-level GET — a `SameSite=Lax` `logged_in` cookie is sent when a victim clicks a crafted link, so an attacker's third-party account gets bound to the victim (account takeover). Sign the **initiator's** uid into the HMAC-protected OAuth `state` at `/login`, and only bind when `initiator === current logged-in user`.

```php
// ❌ WRONG — trusts whoever is logged in at the landing browser → binding CSRF / takeover
$uid = wp_validate_auth_cookie( '', 'logged_in' );
if ( $uid ) {
    update_user_meta( $uid, 'line_user_id', $third_party_id ); // Bound to the current cookie's owner.
}

// ✅ CORRECT — gate binding on the signed initiator
$initiator_id = get_initiator_from_state( $state ); // Extracted from verified, HMAC-signed state.
$current_id   = wp_validate_auth_cookie( '', 'logged_in' );
if ( 0 < $initiator_id && $initiator_id === $current_id ) {
    update_user_meta( $current_id, 'line_user_id', $third_party_id ); // Owner binding in own browser.
} else {
    // initiator 0 → ignore landing cookie, log in as third-party identity.
    // initiator ≠ current → suspicious, do not bind; fall back to third-party login.
}
```

Carry the initiator through `state` (survives iOS / in-app cross-browser hand-off), **not** a cookie. `sanitize_*()` does not help here — this is an authorization-logic flaw, not an input-sanitization one.

Origin: distilled from `woocommerce-notify` LINE-login OAuth binding CSRF fix (2026-07-31).

### Custom-Capability CPTs for Privileged / Synced Content

A CPT whose save triggers a privileged action (calling an external API with site-wide credentials, writing to another system) must **not** inherit the default `post` capabilities — otherwise any Contributor/Author/Editor can create/edit it and reach that action with the admin's credentials. Register a distinct `capability_type` + `map_meta_cap` and grant the derived caps to trusted roles only.

```php
// ❌ WRONG — inherits edit_posts; a Contributor can create the CPT and trigger the global-token sync.
register_post_type( 'dobbiz_vendor', array( 'public' => true ) );

// ✅ CORRECT — own capabilities, granted to administrator only.
register_post_type(
	'dobbiz_vendor',
	array(
		'capability_type' => array( 'dobbiz_vendor', 'dobbiz_vendors' ),
		'map_meta_cap'    => true,
	)
);
// Then grant create_dobbiz_vendors, edit_others_dobbiz_vendors, … to the administrator role.
```

The front-end owner dashboard authors posts directly (`wp_insert_post`), so it is unaffected by these caps; only wp-admin editing is gated.

Origin: distilled from `dobbiz-biz` full-plugin `/code-review` fix (2026-08-25).

### Never Persist Recoverable Passwords / Tokens in Options or Postmeta

Generated login passwords, bearer tokens and external secrets must never be stored as plaintext — any DB/backup read, or any user who can edit the post, then owns them. Prefer a one-time reset link; if a value must be retrievable, encrypt at rest and render it masked/read-only, gated by capability.

```php
// ❌ WRONG — plaintext, and rendered in a normal editable text input.
update_post_meta( $vendor_id, '_biz_login_password', $password );

// ✅ CORRECT — encrypted at rest (sodium secretbox), decrypted only to show masked + read-only.
update_post_meta( $vendor_id, '_biz_login_password', $store->encrypt( $password ) );
```

Origin: distilled from `dobbiz-biz` full-plugin `/code-review` fix (2026-08-25).

### Serialize AJAX-Driven + wp-cron Batch Jobs With an Atomic Lock

When a batch job is driven by both a browser AJAX poller and a wp-cron backstop (cron handlers register on every request), the two can process the same queue unit concurrently — a lost-update on the shared transient causes duplicated records and corrupted tallies. Wrap each run in an atomic lock keyed by job id.

```php
// ✅ CORRECT — atomic acquire via INSERT IGNORE on the unique options.option_name (core WP_Upgrader pattern).
if ( ! $lock->acquire( $job_id ) ) {
	return; // Another driver holds it; it drains the queue and reschedules if needed.
}
try {
	// Read transient, process a slice, write it back.
} finally {
	$lock->release( $job_id );
}
```

Origin: distilled from `dobbiz-biz` full-plugin `/code-review` fix (2026-08-25).

### Attachment IDs From Requests Must Be Type- and Owner-Checked

A front-end field carrying an attachment ID (logo, gallery CSV, featured image) must be validated before use — `absint()` alone lets a user pin another account's media, or any attachment on the site, onto their own public page (IDOR). Confirm it is an `attachment` the current user owns, and gate media writes on `upload_files`.

```php
// ❌ WRONG — any attachment id on the site is accepted.
update_post_meta( $vendor_id, '_dobbiz_logo', absint( $_POST['logo'] ) );

// ✅ CORRECT — capability gate + owned-attachment guard.
if ( current_user_can( 'upload_files' ) && $this->is_owned_attachment( $id, $user_id ) ) {
	update_post_meta( $vendor_id, '_dobbiz_logo', $id );
}
```

Origin: distilled from `dobbiz-biz` full-plugin `/code-review` fix (2026-08-25).

### Resource-Scoped REST Routes Must Verify the Child Belongs to the URL Parent

For a route like `/vendors/{slug}/goods/{uuid}`, resolving the child by `{uuid}` alone ignores `{slug}` — any parent path can then read, delete or re-parent another parent's child. Resolve the parent and confirm the relationship before acting; 404 on mismatch.

```php
// ❌ WRONG — uuid-only lookup ignores the {slug} scope in the URL.
$goods = $repo->find_by_key( $request['uuid'] );

// ✅ CORRECT — confirm the goods belongs to the vendor named in the path.
if ( ! $goods instanceof WP_Post || (int) get_post_meta( $goods->ID, '_dobbiz_vendor_id', true ) !== $vendor->ID ) {
	return new WP_Error( 'not_found', '', array( 'status' => 404 ) );
}
```

Origin: distilled from `dobbiz-biz` full-plugin `/code-review` fix (2026-08-25).

### Guard Remote Image Sideloading Against SSRF, Then Cap Size and Timeout

`download_url()` does not block link-local `169.254.0.0/16` (cloud metadata) or arbitrary internal hosts. When the URL comes from an external payload, reject hosts resolving to a private/reserved IP, use a short timeout, and cap the downloaded size.

```php
// ✅ CORRECT — reject non-public hosts before downloading.
$ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );
if ( filter_var( $ip, FILTER_VALIDATE_IP ) && false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
	return 0; // Private, reserved or link-local.
}
$tmp = download_url( $url, 20 ); // Bounded timeout; then reject via filesize() over the cap.
```

Origin: distilled from `dobbiz-biz` full-plugin `/code-review` fix (2026-08-25).

---

## Quick Checklist

Before committing code:
- [ ] Yoda Conditions used (constants on left)
- [ ] Long array syntax `array()` used
- [ ] All nonces verified
- [ ] All input sanitized
- [ ] All output escaped
- [ ] Database queries use `$wpdb->prepare()`
- [ ] Permission checks in place
- [ ] OAuth/social-login callback binds on signed initiator, not landing session
- [ ] Privileged/synced CPTs use custom capabilities (not default `post`)
- [ ] No recoverable passwords/tokens stored in plaintext
- [ ] Request-supplied attachment IDs are owner-checked; media writes gated on `upload_files`
- [ ] Resource-scoped REST routes verify the child belongs to the URL parent
- [ ] Remote sideloading blocks private/link-local hosts and caps size/timeout
- [ ] Visibility declared on all class members
- [ ] Tests written and passing (diff coverage ≥80%, overall not regressed)
- [ ] PHPStan level 5 passes

---

## For Complete Standards

See detailed documentation in Skills:
- **PHP Full Standards**: `@wp-development/coding-standards/php.md`
- **Security Guide**: `@wp-development/security.md`
- **OOP Patterns**: `@wp-development/oop-patterns.md`
- **Performance**: `@wp-development/performance.md`

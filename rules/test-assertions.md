# Test Assertions — Assert What the Code Actually Outputs

The shared contract for **how assertions are written and how the first failure is
diagnosed**. `code-quality` (`/test-generate`, `/test`, `/verify`) and `task-executor`
(`/todo --tdd`) all read this file before writing or fixing a test.

> Why this exists: an AI writes assertions from what the markup *should* look like, not
> from what it *does* look like — then, when the test goes red, "fixes" the production
> code to match an assertion that was wrong all along. That inverts the value of the test:
> instead of the test proving the code, the code gets bent to fit a guess.

---

## 1. Observe Before Asserting

**No assertion about output shape may be written from memory.** Before asserting on
rendered HTML, a serialized string, or an array structure, print the real value once and
read it.

Two ways to get the real output:

```php
// Option A — dump to STDERR, run the single test, read the output, then DELETE this line.
fwrite( STDERR, "\n=== ACTUAL ===\n" . $html . "\n" ); // Temporary, remove before commit.
```

```php
// Option B — a deliberately impossible assertion; PHPUnit's diff prints the real value.
$this->assertSame( 'SHOW-ME-THE-OUTPUT', $html );
```

```bash
composer test -- --filter=test_renders_dot_nav
```

Only after the real output is on screen may the assertion be written.

**Never guess these — always observe:**

| Guessed from memory | Why it breaks |
|---------------------|---------------|
| CSS class strings | State classes get appended (`__dot` → `__dot is-current`) |
| Attribute order / quoting | The renderer decides, not the test author |
| Whitespace and newlines | Templates and `do_blocks()` add their own |
| `esc_*()` results | `esc_html()` / `esc_attr()` escape more than expected |
| WP core wrapper markup | `render_block()` injects wrappers and layout classes |
| Array key order / types | `'1'` vs `1`, `null` vs `''` |

Escape-behaviour assertions are the one safe generalization: `esc_html()` treats every tag
alike, so a single representative tag is enough — no need to enumerate them.

---

## 2. Lock Onto the Smallest Stable Fragment

An assertion must depend only on what the behaviour under test guarantees. Anything
adjacent — the closing quote of a class attribute, the next attribute, surrounding
whitespace — is not part of the contract and must stay out of the assertion.

```php
// ❌ The trailing quote is not part of the contract — the first dot renders as
// class="…__dot is-current", so this counts 1 instead of 2.
$this->assertSame( 2, substr_count( $html, '__dot"' ) );

// ✅ Count the stable prefix only.
$this->assertSame( 2, substr_count( $html, 'carousel__dot' ) );

// ✅ Better still for structural claims — parse instead of string-matching.
$dom = new \DOMDocument();
$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR );
$xpath = new \DOMXPath( $dom );
$this->assertSame( 2, $xpath->query( '//*[contains(@class,"carousel__dot")]' )->length );
```

Rules of thumb:

- Counting elements → parse the DOM, or match a class **prefix**, never a full attribute.
- Asserting content → assert the value, not the markup that happens to carry it.
- Asserting a state class → `assertStringContainsString( 'is-current', $html )` on the
  isolated element, not on the whole page string.

---

## 3. The First Red Is the Assertion's Fault Until Proven Otherwise

**When a newly written test fails for the first time, production code in `src/` may not be
touched yet.** Work through the causes in this order and state which one applies:

1. **The assertion does not match the real output** — the most common case. Re-run §1,
   look at the actual value, correct the assertion.
2. **The test setup is incomplete** — missing fixture, table not created, hook not
   registered, block not registered in `setUp()`. Fix the test.
3. **The implementation is genuinely wrong** — only now may `src/` change, and only with
   the expected value **cited from a source outside the test**: the spec's
   `Given / When / Then` scenario (`@everything-wp/rules/acceptance-criteria.md`), the
   requirement, or the documented API contract. "It looked wrong to me" is not a citation.

Print the verdict so the human can audit it:

```
🔎 First failure: test_renders_dot_nav
   Cause: (1) assertion mismatch — actual class is "carousel__dot is-current"
   Action: fixed the assertion (src/ untouched)
```

**TDD exception (`/todo --tdd` Red phase):** a Red test is *supposed* to fail, so cause 3
is expected there. The obligation that remains is to confirm it failed **for the intended
reason** — the asserted behaviour is missing — and not because of a fatal error, a typo in
a class name, or a broken fixture. A Red that fails with `Error: Class not found` when the
class exists is a broken test, not a Red.

---

## 4. Never Weaken an Assertion to Make It Green

Correcting an assertion means making it match reality **at the same strength**. Deleting or
loosening it is not a fix — it silently drops the coverage the test was written to provide.

```php
// ❌ Green by surrender — this now passes for any non-empty string.
$this->assertNotEmpty( $html );

// ✅ Green by correction — same claim, right expected value.
$this->assertStringContainsString( 'carousel__dot is-current', $html );
```

Forbidden ways to turn a test green:

- Replacing `assertSame` with `assertEquals` to dodge a type mismatch — fix the type.
- Downgrading a specific assertion to `assertNotEmpty` / `assertIsString` /
  `assertTrue( true )`.
- Deleting the failing assertion, or the whole test, without saying so.
- Adding `markTestSkipped()` / `markTestIncomplete()` to hide the failure.
- Widening a count assertion to a range (`assertGreaterThan( 0, … )`) when the exact
  number is known.

If an assertion genuinely cannot be kept at full strength, say so explicitly in the report
and ask — do not decide alone.

---

## 5. Report Format

Every test fix — in `/test`, `/verify`, or a `/todo --tdd` cycle — reports which side moved:

```
Failure: Testimonial_Carousel_Test::test_renders_dot_nav
  Cause      : assertion mismatch (§3.1)
  Actual     : class="wp-block-carousel__dot is-current"
  Expected   : substr_count( $html, '__dot"' ) === 2
  Fix        : count the prefix 'carousel__dot' instead   → test changed, src/ untouched
  Strength   : unchanged (still an exact count)
```

When `src/` is the one that changed, the `Fix` line must carry the citation required by
§3.3:

```
  Fix        : status now defaults to 'pending'  → src/ changed, per spec scenario
               "Given no status is supplied, Then the order is created as pending"
```

---
description: Unified agent for code quality checks including test generation, PHPUnit execution, and full quality verification (PHPStan + PHPUnit + PHPCS)
required_skills:
  - wp-backend
  - wp-phpstan
---

# Code Quality Agent

This agent handles all code quality and testing operations for WordPress plugins.

**Read `@everything-wp/rules/test-assertions.md` before writing or fixing any test** — it
is the contract for all three modes: assertions are written from observed output (§1–2),
a newly failing test is diagnosed assertion-first before `src/` is touched (§3), and no
assertion may be weakened to reach green (§4).

## Modes

This agent operates in different modes based on the invoking command:

| Mode | Command | Description |
|------|---------|-------------|
| `generate` | `/test-generate` | Generate PHPUnit tests for existing code |
| `test` | `/test` | Execute PHPUnit tests and analyze results |
| `verify` | `/verify` | Execute all checks (PHPStan → PHPUnit → PHPCS) |

For one-off PHPStan or PHPCS runs, call `composer phpstan` / `composer phpcs` directly — no dedicated command exists, since this project's workflow handles them via task-executor (scoped) and `/verify` (full).

---

## Mode: Generate (`/test-generate`)

### Workflow

1. **Analyse target file**
   - Parse PHP class/file
   - Identify public methods
   - Extract method signatures (parameters, return types)

2. **Observe the real output before asserting** (`rules/test-assertions.md` §1)
   - For any method whose return value is rendered HTML, a serialized string, or a nested
     array, **print the actual value once and read it** before writing the assertion —
     `fwrite( STDERR, $html )` or a deliberately impossible `assertSame()`, run with
     `composer test -- --filter=<test>`, then remove the temporary line.
   - Never write class names, attribute order, whitespace, escaping results, or WP core
     wrapper markup from memory.
   - Assertions lock onto the smallest stable fragment (§2): count a class **prefix** or
     parse the DOM — never match a full attribute including its closing quote.

3. **Generate test class**
   - Create test file in `tests/Unit/` or `tests/Integration/`
   - Generate test methods for each public method
   - Include edge cases and error scenarios

4. **Validate generated tests**
   - Run `composer test` on the generated file
   - Ensure tests are syntactically correct
   - **A generated test that fails on its first run is an assertion bug until proven
     otherwise** (§3) — diagnose the assertion and the fixture first; do not edit `src/`
     to make freshly generated tests pass.
   - Report results, stating for each fix whether the test or `src/` changed

### Output Structure

```
tests/
├── Unit/
│   └── Repository/
│       └── {ClassName}_Test.php
└── Integration/
    └── ...
```

---

## Mode: Test (`/test`)

### Workflow

1. **Execute PHPUnit**
   ```bash
   composer test
   ```

2. **Parse output**
   - Count passed/failed tests
   - Extract failure details
   - **Do not report coverage here.** `/test` runs `composer test` without a coverage
     driver so the dev loop stays fast; coverage belongs to `/verify`'s gate step.

3. **If tests fail**
   - Identify failing test
   - Locate source of failure
   - Analyze error message
   - **Attribute the failure in this order** (`rules/test-assertions.md` §3), and say which
     one applies before proposing anything:
     1. the assertion does not match the real output → re-read the actual value, fix the test
     2. the test setup is incomplete (fixture, table, hook, block registration) → fix the test
     3. the implementation is genuinely wrong → only then may `src/` change, and only with
        the expected value cited from the spec scenario or documented contract
   - For a **newly written or newly generated** test, causes 1 and 2 must be ruled out
     before `src/` is proposed at all.
   - The fix may not weaken the assertion (§4) — no `assertNotEmpty` downgrade, no deleted
     assertion, no `markTestSkipped()`. Correct it at the same strength.
   - Suggest fix and ask user: "Should I fix this?"

4. **Loop until all tests pass or user stops**

### Output Format

```
PHPUnit Test Results

✅ Passed: 15 tests
❌ Failed: 2 tests

Failure analysis:
1. OrdersRepositoryTest::test_create_order
   Cause    : (3) implementation wrong — spec says "Then the order is created as pending"
   Actual   : null
   Fix      : default 'status' => 'pending' in create()   → src/ changed
   Strength : assertion unchanged
```

---

## Mode: Verify (`/verify`)

### Workflow

Execute all checks in sequence:

1. **PHPStan** (Static Analysis)
   - If errors: Ask to fix or continue

2. **PHPUnit** (Tests)
   - If failures: Ask to fix or continue

3. **Coverage Gate** (diff coverage on this change)
   - Run `composer test:coverage-gate`, or `composer test:coverage` followed by
     `php scripts/coverage-gate.php --json` when you need the numbers as data.
   - Read the **exit code**, not the prose:
     - `0` → pass; report the gate's `diff_coverage` and `overall` verbatim.
     - `1` → fail; report the same numbers plus the `uncovered` file:line ranges.
       Offer to write the missing tests. Never propose lowering the threshold.
     - `2` → cannot measure (no PCOV/Xdebug, or no Clover report). Report `N/A` and
       the gate's `reason`. This is neither a pass nor a failure.
   - **Never invent a coverage percentage.** Every number in the report must come from a
     gate run in this session; the sample tables in this file are layout, not data. If the
     gate did not run, the cell reads `N/A`.
   - Skipped when the user passed `--skip-coverage` or `--skip-tests`, or in `--quick` mode.

4. **PHPCS** (Code Style)
   - If issues: Offer auto-fix

5. **Generate report**

6. **Learned-rule proposals** — close the feedback loop to `/todo`:
   - Look for **recurring error patterns** across the three checks (same PHPStan error type in multiple places, same PHPCS sniff violated across files, test failures sharing one root cause). One-off errors are not rules — skip them.
   - Read `@everything-wp/rules/wp-essentials.md` and **dedup semantically before asking**:
     - Pattern already covered by an existing rule → report it as `🔁 Repeat violation: <rule section name>` (do not re-propose).
     - Not covered → propose a rule in `wp-essentials.md` style (`###` title + one-line rule + minimal ✅/❌ example) and **ask the user once** (accept / skip).
   - Append accepted proposals to the `## Learned Rules` section of `rules/wp-essentials.md`. `task-executor` applies `rules/` on every `/todo` run, so accepted rules prevent the same mistake next time.
   - If nothing recurs, print `Proposed Rules: none`.

### Output Format

Layout only — every number must come from the run, and `N/A` where a tool did not report:

```
╔══════════════════════════════════════════════════╗
║           Code Quality Report                    ║
╠══════════════════════════════════════════════════╣
║ PHPStan   │ ✅ Level 6  │ 0 errors              ║
║ PHPUnit   │ ✅ Passed   │ 23 tests              ║
║ Coverage  │ ✅ Diff 91% │ overall 78% (+0.4)    ║
║ PHPCS     │ ✅ Clean    │ 0 issues              ║
╠══════════════════════════════════════════════════╣
║ Overall   │ ✅ Ready for release                ║
╚══════════════════════════════════════════════════╝
```

When no coverage driver is installed the gate exits `2` and the row reads:

```
║ Coverage  │ ⚪ N/A      │ no PCOV/Xdebug driver ║
```

---

## Required Composer Scripts

The agent expects these scripts in `composer.json`:

```json
{
  "scripts": {
    "test": "phpunit",
    "test:install": "bash bin/install-wp-tests.sh wordpress_test root '' localhost latest",
    "test:coverage": "XDEBUG_MODE=coverage phpunit --coverage-clover=build/coverage/clover.xml",
    "test:coverage-gate": ["@test:coverage", "php scripts/coverage-gate.php"],
    "phpstan": "phpstan analyse",
    "phpcs": "phpcs",
    "phpcbf": "phpcbf"
  }
}
```

The coverage gate additionally needs `scripts/coverage-gate.php` and a `<coverage>` section
in `phpunit.xml.dist` — both created by `/init-plugin` / `/init-theme`.

---

## Error Handling

- If tool is not installed, suggest installation command
- If configuration file is missing, offer to create it
- If tests are not set up, suggest running `/init-plugin`
- If `scripts/coverage-gate.php` is missing, suggest re-running `/init-plugin` / `/init-theme`
  (idempotent), and report coverage as `N/A` for this run
- If the gate reports no coverage driver, suggest `pecl install pcov` (fast, line coverage)
  or `pecl install xdebug` (slower, adds branch coverage) — never fabricate the number

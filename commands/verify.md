---
description: Run all code quality checks (PHPStan, PHPUnit, coverage gate, PHPCS) and generate comprehensive report
required_skills:
  - wp-backend
  - wp-phpstan
invokes_agent: code-quality
agent_mode: verify
---

# Verify Command

This command runs all code quality checks in sequence and generates a comprehensive quality report. This is the recommended command to run before committing, merging, or releasing.

## What This Command Does

1. **PHPStan** - Static analysis for type errors and bugs
2. **PHPUnit** - Execute unit tests
3. **Coverage Gate** - Measure diff coverage on this change and enforce the threshold
4. **PHPCS** - Check code style
5. **Generate Report** - Summarize all results
6. **Learned Rules** - Recurring error patterns are checked against `rules/wp-essentials.md`: already-covered patterns are reported as `🔁 Repeat violation`; new patterns are proposed as rules (you accept or skip each). Accepted rules land in the `## Learned Rules` section and are applied automatically on every future `/todo` run.

## When to Use

Use `/verify` when:
- Before committing to main branch
- Before creating a pull request
- Before releasing a new version
- After completing a feature

## How It Works

### Execution Order

```
┌───────────┐
│  PHPStan  │ ← Static analysis (find type errors first)
└─────┬─────┘
      ↓ (pass or continue)
┌───────────┐
│  PHPUnit  │ ← Unit tests (verify logic)
└─────┬─────┘
      ↓ (pass or continue)
┌───────────┐
│ Coverage  │ ← Diff coverage gate (are the new lines tested?)
└─────┬─────┘
      ↓ (pass or continue)
┌───────────┐
│   PHPCS   │ ← Code style
└─────┬─────┘
      ↓
┌───────────┐
│  Report   │
└───────────┘
```

### Coverage Gate (Step 3)

Run the gate and read its JSON output — never estimate:

```bash
composer test:coverage        # produces build/coverage/clover.xml
php scripts/coverage-gate.php --json
```

Or in one step: `composer test:coverage-gate` (human-readable output).

Exit code decides the verdict:

| Exit | Meaning | What to report |
|------|---------|----------------|
| `0` | Pass | `✅ Diff <n>%` using the exact numbers from the gate |
| `1` | Fail | `❌ Diff <n>%` plus the uncovered file:line ranges the gate listed |
| `2` | Cannot measure | `⚪ N/A` plus the gate's `reason` — this is **neither** a pass nor a failure |

**Hard rule — never invent a coverage number.** Every percentage in the report must come
from an actual gate run in this session. If the gate exits `2` (no PCOV/Xdebug installed, no
Clover report), write `N/A` and surface the install hint. Do not fill the number in from the
example tables below; those are layout samples, not data.

On exit `1`, offer the same three options as the other steps (Fix / Continue / Stop). "Fix"
means writing the missing tests for the uncovered lines the gate named, then re-running the
gate — not lowering the threshold.

### Failure Handling

At each step, if errors occur:
1. Show error summary
2. Ask: "Fix now or continue to next check?"
3. Options:
   - **Fix**: Apply fixes and re-run this step
   - **Continue**: Move to next check
   - **Stop**: Exit and show current results

## Example Interaction

```
User: /verify

Claude:
Starting full quality check...

═══════════════════════════════════════
Step 1/4: PHPStan Static Analysis
═══════════════════════════════════════

$ composer phpstan

✅ PHPStan Level 6: 0 errors

═══════════════════════════════════════
Step 2/4: PHPUnit Unit Tests
═══════════════════════════════════════

$ composer test

PHPUnit 9.6.13

....F.........

❌ 1 test failed, 14 passed

Failure: OrdersRepositoryTest::test_create_order
Cause: Expected 'pending', got null

Continue to the coverage gate anyway? [Y/n]

User: Y

═══════════════════════════════════════
Step 3/4: Coverage Gate
═══════════════════════════════════════

$ composer test:coverage-gate

=== Coverage Gate ===
Base            : HEAD
Diff coverage   : 62.50% (10/16 new lines covered) — threshold 80% ❌
Overall coverage: 71.20% (534/750 lines)
Baseline        : 71.05% (delta +0.15, tolerance 0.50) ✅

Uncovered new lines:
  src/Repository/OrdersRepository.php:88-93

❌ Coverage gate failed

Write the missing tests now, or continue to PHPCS? [Fix/Continue/Stop]

User: Continue

═══════════════════════════════════════
Step 4/4: PHPCS Code Style
═══════════════════════════════════════

$ composer phpcs

✅ PHPCS: 0 errors, 2 warnings (auto-fixable)

Run phpcbf to fix? [Y/n]

User: Y

Fixed 2 warnings.

═══════════════════════════════════════
            Full Report
═══════════════════════════════════════

╔══════════════════════════════════════════════════╗
║           Code Quality Report                    ║
╠══════════════════════════════════════════════════╣
║ PHPStan   │ ✅ Level 6  │ 0 errors              ║
║ PHPUnit   │ ❌ Failed   │ 14/15 passed          ║
║ Coverage  │ ❌ Diff 62% │ threshold 80%         ║
║ PHPCS     │ ✅ Clean    │ 0 errors              ║
╠══════════════════════════════════════════════════╣
║ Overall   │ ⚠️ Fix failing PHPUnit tests        ║
╚══════════════════════════════════════════════════╝

Suggestions:
1. Fix test_create_order test failure
2. Add default status in create() method

Should I fix this issue? [Y/n]
```

## Output Format

> The numbers below are **layout placeholders**. Fill each cell from the tool that produced
> it in this run; if a tool did not run or could not measure, write `N/A`, never a guess.

### All Pass

```
╔══════════════════════════════════════════════════╗
║           Code Quality Report                    ║
╠══════════════════════════════════════════════════╣
║ PHPStan   │ ✅ Level 6  │ 0 errors              ║
║ PHPUnit   │ ✅ Passed   │ 23 tests              ║
║ Coverage  │ ✅ Diff 91% │ overall 78% (+0.4)    ║
║ PHPCS     │ ✅ Clean    │ 0 errors              ║
╠══════════════════════════════════════════════════╣
║ Overall   │ ✅ Ready for release!               ║
╚══════════════════════════════════════════════════╝
```

### Some Issues

```
╔══════════════════════════════════════════════════╗
║           Code Quality Report                    ║
╠══════════════════════════════════════════════════╣
║ PHPStan   │ ✅ Level 6  │ 0 errors              ║
║ PHPUnit   │ ❌ Failed   │ 21/23 tests           ║
║ Coverage  │ ❌ Diff 62% │ threshold 80%         ║
║ PHPCS     │ ⚠️ Warnings │ 0 errors, 3 warnings  ║
╠══════════════════════════════════════════════════╣
║ Overall   │ ⚠️ Needs attention                  ║
╚══════════════════════════════════════════════════╝
```

### No Coverage Driver

```
╔══════════════════════════════════════════════════╗
║           Code Quality Report                    ║
╠══════════════════════════════════════════════════╣
║ PHPStan   │ ✅ Level 6  │ 0 errors              ║
║ PHPUnit   │ ✅ Passed   │ 23 tests              ║
║ Coverage  │ ⚪ N/A      │ no PCOV/Xdebug driver ║
║ PHPCS     │ ✅ Clean    │ 0 errors              ║
╠══════════════════════════════════════════════════╣
║ Overall   │ ⚠️ Coverage unverified              ║
╚══════════════════════════════════════════════════╝

Install a driver to enable the gate:
  pecl install pcov      # fast, line coverage
  pecl install xdebug    # slower, adds branch coverage
```

## Skip Options

You can skip specific checks:

```
/verify --skip-phpstan    # Skip PHPStan
/verify --skip-tests      # Skip PHPUnit (also skips the coverage gate)
/verify --skip-coverage   # Skip the coverage gate only
/verify --skip-phpcs      # Skip PHPCS
```

## Quick Mode

For faster checks (less strict):

```
/verify --quick
```

This runs:
- PHPStan Level 5 (instead of 6)
- Only unit tests (skip integration)
- Coverage gate skipped (it needs a full test run to be meaningful)
- PHPCS errors only (ignore warnings)

## Requirements

Ensure these Composer scripts exist:

```json
{
  "scripts": {
    "phpstan": "phpstan analyse",
    "test": "phpunit",
    "test:coverage": "XDEBUG_MODE=coverage phpunit --coverage-clover=build/coverage/clover.xml",
    "test:coverage-gate": ["@test:coverage", "php scripts/coverage-gate.php"],
    "phpcs": "phpcs",
    "phpcbf": "phpcbf"
  }
}
```

Plus `scripts/coverage-gate.php` and a `<coverage>` section in `phpunit.xml.dist`. Both are
created by `/init-plugin` and `/init-theme`; if they are missing, re-run the init command
(it is idempotent) or copy the template from
`@everything-wp/skills/wp-plugin-dev-init/templates/coverage-gate.php.template`.

## CI/CD Integration

Run `/verify` in GitHub Actions:

```yaml
- name: Run Quality Checks
  run: |
    composer phpstan
    composer test
    composer test:coverage-gate
    composer phpcs
```

## Related Commands

- `/test` - Run only PHPUnit (useful during dev iteration)
- `/review` - Diff-scoped senior code review (run before `/verify`)
- `composer phpstan` / `composer phpcs` - Run individual tools directly
- `/init-plugin` - Set up testing environment

## Related Agent

This command invokes the `code-quality` agent in `verify` mode.
Located at: `@everything-wp/agents/code-quality.md`

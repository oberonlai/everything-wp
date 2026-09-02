# WordPress PHPStan Rules

## 1. PHPStan Level Requirements

**Rule**: New projects must achieve PHPStan Level 5 or higher

```bash
composer require --dev "phpstan/phpstan:^2.0" "szepeviktor/phpstan-wordpress:^2.0"
```

### phpstan.neon

This is what `/init-plugin` and `/init-theme` generate — keep project configs in
the same shape.

```neon
includes:
    # Teaches PHPStan the WordPress function/class signatures. Without this
    # include the szepeviktor package is installed but has no effect.
    - vendor/szepeviktor/phpstan-wordpress/extension.neon
parameters:
    level: 5
    # Scan the project root, not a hard-coded directory list: PHPStan aborts
    # with "Path ... does not exist" when a listed path is missing, and layouts
    # differ (src/, includes/, blocks/, ...). Scanning "." also picks up files
    # added later — e.g. blocks/*/render.php from /make-block — for free.
    paths:
        - .
    excludePaths:
        # "(?)" marks the path as optional (PHPStan >= 2.0). Without it PHPStan
        # aborts when an excluded directory does not exist yet — build/ only
        # appears after `composer build`, node_modules/ only with an npm setup.
        - vendor
        - node_modules (?)
        - build (?)
        # tests/ needs the WP test framework from /tmp/wordpress-tests-lib,
        # whose path differs between CI and local machines.
        - tests (?)
```

## 2. WordPress Type Annotations

**Rule**: Use WordPress-specific type annotations

```php
/**
 * @param WP_REST_Request<array{id: int, name: string}> $request
 * @return WP_REST_Response|WP_Error
 */
function my_rest_callback( $request ) {
    // PHPStan now knows the structure of $request
}
```

## 3. Baseline Management

**Rule**: Do not add new errors to baseline

```bash
# Only generate baseline during initialization
vendor/bin/phpstan analyse --generate-baseline

# Daily development must pass PHPStan
vendor/bin/phpstan analyse
```

## Checklist

- [ ] PHPStan Level ≥ 5
- [ ] WordPress stubs loaded
- [ ] Baseline hasn't grown
- [ ] All public APIs have type annotations

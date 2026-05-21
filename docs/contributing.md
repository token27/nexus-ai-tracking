# Contributing

Any improvements for `nexus-ai-tracking` or the Nexus AI ecosystem are welcome!

## General Contribution Flow

1. All changes must strictly adhere to the **Coding Standard (PHP-CS-Fixer)** and guarantee rigorous type coverage (**PHPStan Level 8**).
2. Any new `ExecutionStoreInterface` inside `Store/` must possess its mocked/tested validation via `ExecutionStoreIntegrationTest`.
3. Maintain immutability: an Event that enters never mutates (Append-Only log).
4. Do not subclass or wrap the engine if you do not provide a Custom Provider via `StoreProviderInterface`.

## Local Development Environment Setup

Clone the central environment or the independent library locally. Make sure to run:

```bash
composer install
```

## Internal Quality Assurance

Before starting a PR or applying a substantial commit, run the triple quality axis:

### Static Analysis (PHPStan)

Guarantees robust typing. This library does not negotiate warnings or loose ends in the code.

```bash
composer analyse
# or php vendor/bin/phpstan analyse --level=8 src/
```

### Styling Rules (PHP-CS-Fixer)

Uniformity guaranteed without double spaces or mistyped line breaks.

```bash
composer lint
# to see the differential dry-run use: composer lint -- --dry-run --diff
```

### Unified Tests (PHPUnit)

They corroborate that the ecosystem and SQLite integration remain alive and 100% deterministic.

```bash
composer test
# For more detail: php vendor/bin/phpunit --testdox
```

Add your code, check the checklist, compile, and open the PR :)

---
[❮ Previous: Testing](testing.md)

# Contributing

## Requirements

- PHP 8.1 or newer
- Composer

## Checks

Install dependencies and verify the source and protocol behavior:

```bash
composer validate
composer lint
composer test
```

Please keep the client dependency-free, add tests for protocol behavior, and never include real credentials in commits or examples.

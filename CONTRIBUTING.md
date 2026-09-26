# Contributing

## Requirements

- PHP 8.1 or newer
- Composer

## Checks

Install dependencies and verify the source parses cleanly:

```bash
composer validate
php -l src/Pop3Client.php
```

Please keep the client dependency-free, add tests for protocol behavior, and never include real credentials in commits or examples.

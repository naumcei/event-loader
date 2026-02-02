# Event Loader

A PHP library for loading events from multiple sources in parallel. It handles rate limiting, locking, and state management so you don't have to.

## Requirements

- PHP 8.2+
- Composer

## Installation

```bash
composer install
```

## Running Tests

```bash
./vendor/bin/phpunit
```

## Code Formatting

Check if your code follows the standards:

```bash
composer cs-check
```

Fix formatting automatically:

```bash
composer cs-fix
```

## Static Analysis

Run PHPStan to check for bugs and type errors:

```bash
composer phpstan
```

## Running Tests with Xdebug

If you have Xdebug installed and want to debug your tests:

```bash
XDEBUG_MODE=debug
./vendor/bin/phpunit
```

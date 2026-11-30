# Contributing

Thank you for helping improve Filament Flow Builder.

This repository is the **source of truth**. You do not need the [Banyan CMS](https://github.com/BanyanCMS/banyan) monorepo to develop, test, or contribute.

## Issues

- Open bugs and feature requests in [Issues](https://github.com/BanyanCMS/filament-flow-builder/issues).
- Include PHP, Laravel, Filament and package versions, and a minimal reproduction when you can.
- Security reports go through [SECURITY.md](SECURITY.md), not public issues.

## Pull requests

1. Fork this repository and create a branch from `main`.
2. Install and check your change:

   ```bash
   composer install
   composer test
   composer analyse
   composer format
   ```

3. Keep the change focused. Update docs or the purchase-request example when behaviour changes.
4. Open a pull request against `BanyanCMS/filament-flow-builder` (`main`).

CI runs Pest, Pint (dirty check) and PHPStan on every pull request.

## Local workbench

```bash
composer serve
```

Opens the Testbench panel at `http://127.0.0.1:8090/admin/purchase-flow`.

## Releases

Maintainers tag this repository (for example `v0.2.1`) and publish a GitHub release. Packagist picks up `banyancms/filament-flow-builder` from here. Banyan consumes the published package; it does not own development of this plugin.

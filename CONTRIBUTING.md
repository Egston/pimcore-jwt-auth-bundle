# Contributing

## Getting started

Fork and clone the repository, then:

```bash
cd pimcore-jwt-auth-bundle
composer install
```

## Running checks

| Command | What it does |
|---------|-------------|
| `composer test` | PHPUnit unit tests |
| `composer cs:check` | PHP CS Fixer — check style without modifying files |
| `composer cs:fix` | PHP CS Fixer — fix style in-place |
| `composer stan` | PHPStan static analysis (level 6) |
| `composer md` | phpmd complexity report — informational, not a CI gate |
| `composer lint` | `cs:check` + `stan` — the CI style gate |
| `composer ci` | `lint` + `test` — full pipeline, run this before opening a PR |

**`composer ci` must pass before opening a pull request.** `composer md` is informational — use it to spot complexity hotspots, but failures there do not block a PR.

## Pull request checklist

- [ ] `composer ci` passes locally
- [ ] New behaviour is covered by a unit test
- [ ] Public API changes are reflected in the README

## Testing notes

`Pimcore\Model\User` is declared `final` and requires a Symfony container at construction time. Tests build instances via `ReflectionClass::newInstanceWithoutConstructor()` and populate properties through reflection — do the same for any new tests that need a `PimcoreUser` instance.

`PimcoreAdminUserProvider::loadUserByIdentifier()` is not unit-tested because `Pimcore\Model\User::getByName()` is a static call on a `final` class. Those paths (load, inactive user, not found) are covered by manual testing against a running Pimcore instance.

## Code style

The project uses PHP CS Fixer with `@PSR12` + `@Symfony` as a base, with a few overrides (spaces around `.`, camelCase test method names). Run `composer cs:fix` to apply all rules automatically. The full configuration is in `.php-cs-fixer.dist.php`.

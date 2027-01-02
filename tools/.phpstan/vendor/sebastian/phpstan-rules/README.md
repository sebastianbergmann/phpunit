[![No Maintenance Intended](https://unmaintained.tech/badge.svg)](https://unmaintained.tech/)
[![Latest Stable Version](https://poser.pugx.org/sebastian/phpstan-rules/v)](https://packagist.org/packages/sebastian/phpstan-rules)
[![CI Status](https://github.com/sebastianbergmann/phpstan-rules/workflows/CI/badge.svg)](https://github.com/sebastianbergmann/phpstan-rules/actions)
[![codecov](https://codecov.io/gh/sebastianbergmann/phpstan-rules/branch/main/graph/badge.svg)](https://codecov.io/gh/sebastianbergmann/phpstan-rules)

# sebastian/phpstan-rules

Collection of rules for [PHPStan](https://phpstan.org/).

Please note that this is a [low maintenance project](https://github.com/sebastianbergmann/phpstan-rules/blob/main/.github/CONTRIBUTING.md#low-maintenance-project).

## Installation

You can add this package as a local, per-project, development-time dependency to your project using [Composer](https://getcomposer.org/):

```
composer require --dev sebastian/phpstan-rules
```

If you use [phpstan/extension-installer](https://github.com/phpstan/extension-installer) then the rules are enabled automatically. Otherwise, include `rules.neon` in your project's PHPStan configuration:

```neon
includes:
    - vendor/sebastian/phpstan-rules/rules.neon
```

## Rules

### `NoAsymmetricVisibilityRule`

Reports the use of asymmetric visibility (`public(set)`, `protected(set)`, and `private(set)`), including its use with constructor property promotion. Each property is reported separately.

The implicit `protected(set)` visibility of `readonly` properties is not reported by this rule.

Error identifier: `asymmetricVisibility.notAllowed`

### `NoConstructorPropertyPromotionRule`

Reports the use of constructor property promotion. Each promoted property is reported separately.

Error identifier: `constructorPropertyPromotion.notAllowed`

### `NoNullCoalescingAssignmentOperatorRule`

Reports the use of the null coalescing assignment operator (`??=`).

Error identifier: `nullCoalescingAssignment.notAllowed`

### `NoPropertyHookRule`

Reports the use of property hooks, including their declaration in interfaces and abstract classes. Each hook is reported separately.

Error identifier: `propertyHook.notAllowed`

### `NoTernaryOperatorRule`

Reports the use of the ternary operator, except when it selects between the singular and the plural form of a word, for example `$count !== 1 ? 's' : ''`.

The short form of the ternary operator (`?:`) is not reported by this rule. Use the `disallowedShortTernary` rule of [phpstan/phpstan-strict-rules](https://github.com/phpstan/phpstan-strict-rules) for that.

Error identifier: `ternary.notAllowed`

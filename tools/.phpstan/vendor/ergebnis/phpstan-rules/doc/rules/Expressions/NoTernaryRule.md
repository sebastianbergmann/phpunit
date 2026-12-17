# `Expressions\NoTernaryRule`

This rule reports an error when the [ternary operator](https://www.php.net/manual/en/language.operators.comparison.php#language.operators.comparison.ternary) is used in its full form `$a ? $b : $c`. For the short form `$a ?: $c`, enable the `disallowedShortTernary` rule of [`phpstan/phpstan-strict-rules`](https://github.com/phpstan/phpstan-strict-rules).

## Rationale

The ternary operator puts a condition and two branches into a single expression, which is harder to read, to extend, and to step through with a debugger than an `if` statement.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

function greeting(string $name): string
{
    return '' === $name ? 'Hello, stranger!' : sprintf('Hello, %s!', $name);
}
```

### Not reported

```php
<?php

declare(strict_types=1);

function greeting(string $name): string
{
    if ('' === $name) {
        return 'Hello, stranger!';
    }

    return sprintf('Hello, %s!', $name);
}
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		noTernary:
			enabled: false
```

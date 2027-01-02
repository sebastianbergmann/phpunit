# `Expressions\NoAssertRule`

This rule reports an error when the function [`assert()`](https://www.php.net/assert) is used.

## Rationale

With `zend.assertions` set to `-1`, the value in `php.ini-production`, PHP does not run calls to `assert()`, while static analysis still narrows types as if they had run. Throw an exception when a value can be wrong. In a test, use a PHPUnit assertion such as `self::assertInstanceOf()`, which PHPStan understands through `phpstan/phpstan-phpunit`. Use a `@var` annotation only when neither fits.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

function length(?string $value): int
{
    \assert(null !== $value);

    return \strlen($value);
}
```

### Not reported

```php
<?php

declare(strict_types=1);

function length(?string $value): int
{
    if (null === $value) {
        throw new \InvalidArgumentException('Value should not be null.');
    }

    return \strlen($value);
}
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		noAssert:
			enabled: false
```

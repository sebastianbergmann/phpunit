# `Constants\NoAccessToConstantViaInstanceRule`

This rule reports an error when a class constant is accessed via an instance, for example `$foo::BAR`, instead of via a class name, for example `Foo::BAR`, `self::BAR`, `static::BAR`, or `parent::BAR`. It does not report `$foo::class`, which returns the name of the class of an object.

## Rationale

Accessing a constant via an instance reads like an access to the object, but resolves the constant on the class of the object at runtime. Accessing the constant via a class name states which class is meant.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

final class Foo
{
    public const BAR = 'bar';
}

$foo = new Foo();

$bar = $foo::BAR;
```

### Not reported

```php
<?php

declare(strict_types=1);

final class Foo
{
    public const BAR = 'bar';
}

$foo = new Foo();

$bar = Foo::BAR;
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		noAccessToStaticMemberViaInstance:
			enabled: false
```

💡 The `enabled` parameter for `noAccessToStaticMemberViaInstance` also enables or disables the following rules:

- [`Methods\NoAccessToStaticMethodViaInstanceRule`](../../../doc/rules/Methods/NoAccessToStaticMethodViaInstanceRule.md)
- [`Properties\NoAccessToStaticPropertyViaInstanceRule`](../../../doc/rules/Properties/NoAccessToStaticPropertyViaInstanceRule.md)

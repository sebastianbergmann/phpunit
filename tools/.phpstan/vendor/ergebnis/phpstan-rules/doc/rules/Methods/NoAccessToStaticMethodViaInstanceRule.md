# `Methods\NoAccessToStaticMethodViaInstanceRule`

This rule reports an error when a static method is called via an instance, for example `$foo::bar()`, instead of via a class name, for example `Foo::bar()`, `self::bar()`, `static::bar()`, or `parent::bar()`.

## Rationale

Calling a static method via an instance reads like a call on the object, but resolves the method on the class of the object at runtime. Calling the method via a class name states which class is meant.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

final class Foo
{
    public static function bar(): string
    {
        return 'bar';
    }
}

$foo = new Foo();

$bar = $foo::bar();
```

### Not reported

```php
<?php

declare(strict_types=1);

final class Foo
{
    public static function bar(): string
    {
        return 'bar';
    }
}

$foo = new Foo();

$bar = Foo::bar();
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

- [`Constants\NoAccessToConstantViaInstanceRule`](../../../doc/rules/Constants/NoAccessToConstantViaInstanceRule.md)
- [`Properties\NoAccessToStaticPropertyViaInstanceRule`](../../../doc/rules/Properties/NoAccessToStaticPropertyViaInstanceRule.md)

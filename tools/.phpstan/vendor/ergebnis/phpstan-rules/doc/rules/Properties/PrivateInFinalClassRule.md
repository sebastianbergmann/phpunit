# `Properties\PrivateInFinalClassRule`

This rule reports an error when a property in a `final` class is `protected` but could be `private`.

## Rationale

A `final` class cannot be extended, so a `protected` property in it can only be used like a `private` property, unless a parent class accesses it. Declaring the property `private` makes that explicit.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

namespace Example;

final class Greeting
{
    protected string $salutation = 'Hello';
}
```

### Not reported

```php
<?php

declare(strict_types=1);

namespace Example;

final class Greeting
{
    private string $salutation = 'Hello';
}
```

### Not reported

```php
<?php

declare(strict_types=1);

namespace Example;

abstract class Greeter
{
    public static function greet(): string
    {
        return static::$salutation;
    }
}

final class Greeting extends Greeter
{
    protected static string $salutation = 'Hello';
}
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		privateInFinalClass:
			enabled: false
```

💡 The `enabled` parameter for `privateInFinalClass` also enables or disables the following rules:

- [`Constants\PrivateInFinalClassRule`](../../../doc/rules/Constants/PrivateInFinalClassRule.md)
- [`Methods\PrivateInFinalClassRule`](../../../doc/rules/Methods/PrivateInFinalClassRule.md)

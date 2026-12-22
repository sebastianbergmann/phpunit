# `Constants\PrivateInFinalClassRule`

This rule reports an error when a constant in a `final` class is `protected` but could be `private`.

## Rationale

A `final` class cannot be extended, so a `protected` constant in it can only be used like a `private` constant, unless a parent class accesses it. Declaring the constant `private` makes that explicit.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

namespace Example;

final class Greeting
{
    protected const SALUTATION = 'Hello';
}
```

### Not reported

```php
<?php

declare(strict_types=1);

namespace Example;

final class Greeting
{
    private const SALUTATION = 'Hello';
}
```

### Not reported

```php
<?php

declare(strict_types=1);

namespace Example;

abstract class Greeter
{
    public function greet(): string
    {
        return static::SALUTATION;
    }
}

final class Greeting extends Greeter
{
    protected const SALUTATION = 'Hello';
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

- [`Methods\PrivateInFinalClassRule`](../../../doc/rules/Methods/PrivateInFinalClassRule.md)
- [`Properties\PrivateInFinalClassRule`](../../../doc/rules/Properties/PrivateInFinalClassRule.md)

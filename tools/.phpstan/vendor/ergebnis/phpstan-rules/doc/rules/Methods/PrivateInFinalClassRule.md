# `Methods\PrivateInFinalClassRule`

This rule reports an error when a method in a `final` class is `protected` but could be `private`.

## Rationale

A `final` class cannot be extended, so a `protected` method in it can only be used like a `private` method, unless a parent class accesses it. Declaring the method `private` makes that explicit.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

namespace Example;

final class Greeting
{
    protected function salutation(): string
    {
        return 'Hello';
    }
}
```

### Not reported

```php
<?php

declare(strict_types=1);

namespace Example;

final class Greeting
{
    private function salutation(): string
    {
        return 'Hello';
    }
}
```

### Not reported

```php
<?php

declare(strict_types=1);

namespace Example;

abstract class Greeter
{
    public static function create(string $salutation): self
    {
        return new Greeting($salutation);
    }
}

final class Greeting extends Greeter
{
    private string $salutation;

    protected function __construct(string $salutation)
    {
        $this->salutation = $salutation;
    }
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
- [`Properties\PrivateInFinalClassRule`](../../../doc/rules/Properties/PrivateInFinalClassRule.md)

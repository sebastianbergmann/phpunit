# `ArrowFunctions\NoReturnByReferenceRule`

This rule reports an error when an arrow function [returns by reference](https://www.php.net/manual/en/language.references.return.php).

## Rationale

Returning by reference lets the caller change state that the arrow function reaches, such as a property of the bound object, which makes the code harder to follow. Return a value instead.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

final class Registry
{
    private array $values = [];

    public function values(): \Closure
    {
        return fn &(): array => $this->values;
    }
}
```

### Not reported

```php
<?php

declare(strict_types=1);

final class Registry
{
    private array $values = [];

    public function values(): \Closure
    {
        return fn (): array => $this->values;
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
		noReturnByReference:
			enabled: false
```

💡 The `enabled` parameter for `noReturnByReference` also enables or disables the following rules:

- [`Closures\NoReturnByReferenceRule`](../../../doc/rules/Closures/NoReturnByReferenceRule.md)
- [`Functions\NoReturnByReferenceRule`](../../../doc/rules/Functions/NoReturnByReferenceRule.md)
- [`Methods\NoReturnByReferenceRule`](../../../doc/rules/Methods/NoReturnByReferenceRule.md)
- [`PropertyHooks\NoReturnByReferenceRule`](../../../doc/rules/PropertyHooks/NoReturnByReferenceRule.md)

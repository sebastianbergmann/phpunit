# `Statements\NoGlobalRule`

This rule reports an error when the keyword [`global`](https://www.php.net/manual/en/language.variables.scope.php#language.variables.scope.global) is used.

## Rationale

The keyword `global` imports a variable from the global scope into a function, which makes the function depend on global state that its signature does not show. Pass the value as an argument instead.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

$name = 'Jane';

function greet(): string
{
    global $name;

    return 'Hello, ' . $name;
}
```

### Not reported

```php
<?php

declare(strict_types=1);

$name = 'Jane';

function greet(string $name): string
{
    return 'Hello, ' . $name;
}
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		noGlobal:
			enabled: false
```

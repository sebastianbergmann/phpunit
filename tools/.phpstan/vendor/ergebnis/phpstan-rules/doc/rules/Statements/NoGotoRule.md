# `Statements\NoGotoRule`

This rule reports an error when the operator [`goto`](https://www.php.net/goto) is used.

## Rationale

The operator `goto` jumps to a label anywhere in the same function or file, which makes the control flow hard to follow. Use loops, conditionals, or early returns instead.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

$attempts = 0;

retry:

++$attempts;

if (3 > $attempts) {
    goto retry;
}
```

### Not reported

```php
<?php

declare(strict_types=1);

$attempts = 0;

while (3 > $attempts) {
    ++$attempts;
}
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		noGoto:
			enabled: false
```

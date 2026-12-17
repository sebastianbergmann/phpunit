# `Expressions\NoExtractRule`

This rule reports an error when the function [`extract()`](https://www.php.net/extract) is used.

## Rationale

The function `extract()` creates variables from the keys of an array, which static analysis and automated refactoring cannot follow, and it can overwrite variables that already exist. Read the values from the array explicitly instead.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

$context = [
    'name' => 'Jane',
];

\extract($context);

echo $name;
```

### Not reported

```php
<?php

declare(strict_types=1);

$context = [
    'name' => 'Jane',
];

$name = $context['name'];

echo $name;
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		noExtract:
			enabled: false
```

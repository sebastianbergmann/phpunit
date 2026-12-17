# `Expressions\NoAssignByReferenceRule`

This rule reports an error when [a variable is assigned by reference](https://www.php.net/manual/en/language.references.whatdo.php#language.references.whatdo.assign), iterated over by reference with `foreach`, imported into a closure by reference, or used as an array item by reference.

## Rationale

Assigning by reference makes two variables share one value, so changing one changes the other, which makes the code harder to follow.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

$values = [
    'foo',
];

$alias = &$values;

foreach ($values as &$value) {
    $value = 'bar';
}

$closure = static function () use (&$values): void {
    $values[] = 'baz';
};

$aliases = [
    &$values,
];
```

### Not reported

```php
<?php

declare(strict_types=1);

$values = [
    'foo',
];

$copy = $values;

foreach ($values as $value) {
    echo $value;
}

$closure = static function () use ($values): array {
    return $values;
};

$copies = [
    $values,
];
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		noAssignByReference:
			enabled: false
```

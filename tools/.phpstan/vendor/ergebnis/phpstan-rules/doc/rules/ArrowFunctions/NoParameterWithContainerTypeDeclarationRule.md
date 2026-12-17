# `ArrowFunctions\NoParameterWithContainerTypeDeclarationRule`

This rule reports an error when an arrow function has a parameter with a type declaration for a known dependency injection container or service locator.

## Rationale

An arrow function that receives a dependency injection container or service locator hides its actual dependencies. Pass the dependencies directly instead.

## Examples

### Reported

```php
<?php

declare(strict_types=1);

namespace Example;

use Psr\Container;

$greet = static fn (Container\ContainerInterface $container): string => $container->get('salutation');
```

### Not reported

```php
<?php

declare(strict_types=1);

namespace Example;

final class Salutation
{
    public function toString(): string
    {
        return 'Hello';
    }
}

$greet = static fn (Salutation $salutation): string => $salutation->toString();
```

## Parameters

### `enabled`

By default, this rule is enabled, unless you set the [`allRules`](../../../README.md#disabling-all-rules) parameter to `false`.

You can set the `enabled` parameter to `false` to disable this rule.

```neon
parameters:
	ergebnis:
		noParameterWithContainerTypeDeclaration:
			enabled: false
```

💡 The `enabled` parameter for `noParameterWithContainerTypeDeclaration` also enables or disables the following rules:

- [`Closures\NoParameterWithContainerTypeDeclarationRule`](../../../doc/rules/Closures/NoParameterWithContainerTypeDeclarationRule.md)
- [`Functions\NoParameterWithContainerTypeDeclarationRule`](../../../doc/rules/Functions/NoParameterWithContainerTypeDeclarationRule.md)
- [`Methods\NoParameterWithContainerTypeDeclarationRule`](../../../doc/rules/Methods/NoParameterWithContainerTypeDeclarationRule.md)

### `interfacesImplementedByContainers`

By default, this rule disallows the use of type declarations indicating an implementation of

- [`Psr\Container\ContainerInterface`](https://github.com/php-fig/container/blob/1.0.0/src/ContainerInterface.php)

is expected to be passed to an arrow function.

You can set the `interfacesImplementedByContainers` parameter to a list of interface names of additional containers and service locators.

Default value: `[Psr\Container\ContainerInterface]`

Example:

```neon
parameters:
	ergebnis:
		noParameterWithContainerTypeDeclaration:
			interfacesImplementedByContainers:
				- Fancy\DependencyInjection\ContainerInterface
				- Other\ServiceLocatorInterface
```

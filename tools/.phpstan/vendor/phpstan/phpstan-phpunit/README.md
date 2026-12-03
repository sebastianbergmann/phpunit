# PHPStan PHPUnit extensions and rules

[![Build](https://github.com/phpstan/phpstan-phpunit/workflows/Build/badge.svg)](https://github.com/phpstan/phpstan-phpunit/actions)
[![Latest Stable Version](https://poser.pugx.org/phpstan/phpstan-phpunit/v/stable)](https://packagist.org/packages/phpstan/phpstan-phpunit)
[![License](https://poser.pugx.org/phpstan/phpstan-phpunit/license)](https://packagist.org/packages/phpstan/phpstan-phpunit)

* [PHPStan](https://phpstan.org/)
* [PHPUnit](https://phpunit.de)

This extension provides following features:

* `createMock()`, `getMockForAbstractClass()` and `getMockFromWsdl()` methods return an intersection type (see the [detailed explanation of intersection types](https://phpstan.org/blog/union-types-vs-intersection-types)) of the mock object and the mocked class so that both methods from the mock object (like `expects`) and from the mocked class are available on the object.
* `getMock()` called on `MockBuilder` is also supported.
* Interprets `Foo|MockObject` in phpDoc so that it results in an intersection type instead of a union type.
* Defines early terminating method calls for the `PHPUnit\Framework\TestCase` class to prevent undefined variable errors.
* Specifies types of expressions passed to various `assert` methods like `assertInstanceOf`, `assertTrue`, `assertInternalType` etc.
* Combined with PHPStan's level 4, it points out always-true and always-false asserts like `assertTrue(true)` etc.

It also contains this strict framework-specific rules (can be enabled separately):

* Check that you are not using `assertSame()` with `true` as expected value. `assertTrue()` should be used instead.
* Check that you are not using `assertSame()` with `false` as expected value. `assertFalse()` should be used instead.
* Check that you are not using `assertSame()` with `null` as expected value. `assertNull()` should be used instead.
* Check that you are not using `assertSame()` with `count($variable)` as second parameter. `assertCount($variable)` should be used instead.
* Check that you are not using `assertEquals()` with same types (`assertSame()` should be used)
* Check that you are not using `assertNotEquals()` with same types (`assertNotSame()` should be used)
* If PHPStan Strict Rules are enabled, PHPUnit's `assertEmpty()` and `assertNotEmpty()` assertions are disallowed as well.

## How to document mock objects in phpDocs?

If you need to configure the mock even after you assign it to a property or return it from a method, you should add `\PHPUnit\Framework\MockObject\MockObject` to the type:

```php
private function createFooMock(): Foo&\PHPUnit\Framework\MockObject\MockObject
{
	return $this->createMock(Foo::class);
}

public function testSomething(): void
{
	$fooMock = $this->createFooMock();
	$fooMock->method('doFoo')->will($this->returnValue('test'));
	$fooMock->doFoo();
}
```

If you cannot use native intersection types yet, you can use PHPDoc instead.

```php
/**
 * @return Foo&\PHPUnit\Framework\MockObject\MockObject
 */
private function createFooMock(): Foo
{
	return $this->createMock(Foo::class);
}
```

Please note that the correct syntax for intersection types is `Foo&\PHPUnit\Framework\MockObject\MockObject`. `Foo|\PHPUnit\Framework\MockObject\MockObject` is also supported, but only for ecosystem and legacy reasons.

If the mock is fully configured and only the methods of the mocked class are supposed to be called on the value, it's fine to typehint only the mocked class:

```php
private Foo $foo;

protected function setUp(): void
{
	$fooMock = $this->createMock(Foo::class);
	$fooMock->method('doFoo')->will($this->returnValue('test'));
	$this->foo = $fooMock;
}

public function testSomething(): void
{
	$this->foo->doFoo();
	// $this->foo->method() and expects() can no longer be called
}
```


## Installation

To use this extension, require it in [Composer](https://getcomposer.org/):

```
composer require --dev phpstan/phpstan-phpunit
```

If you also install [phpstan/extension-installer](https://github.com/phpstan/extension-installer) then you're all set!

<details>
  <summary>Manual installation</summary>

If you don't want to use `phpstan/extension-installer`, include extension.neon in your project's PHPStan config:

```
includes:
    - vendor/phpstan/phpstan-phpunit/extension.neon
```

To perform framework-specific checks, include also this file:

```
    - vendor/phpstan/phpstan-phpunit/rules.neon
```

</details>

## Enabling rules one-by-one

All rules from `rules.neon` are enabled by default. Each of them can be disabled individually:

```neon
parameters:
	phpunit:
		assertSameWithCount: false
```

To enable only the rules you want, disable all of them and then turn the ones you want back on:

```neon
parameters:
	phpunit:
		allRules: false
		classCoversExists: true
```

Rules added in future releases are covered by `allRules` as well, so with `allRules: false` no new rule is enabled until you opt in.

| Parameter | Rule | Enabled by default |
|---|---|---|
| `assertSameBooleanExpected` | `AssertSameBooleanExpectedRule` | yes |
| `assertSameNullExpected` | `AssertSameNullExpectedRule` | yes |
| `assertSameWithCount` | `AssertSameWithCountRule` | yes |
| `classCoversExists` | `ClassCoversExistsRule` | yes |
| `classMethodCoversExists` | `ClassMethodCoversExistsRule` | yes |
| `mockMethodCall` | `MockMethodCallRule` | yes |
| `noMissingSpaceInClassAnnotation` | `NoMissingSpaceInClassAnnotationRule` | yes |
| `noMissingSpaceInMethodAnnotation` | `NoMissingSpaceInMethodAnnotationRule` | yes |
| `shouldCallParentMethods` | `ShouldCallParentMethodsRule` | yes |
| `dataProviderDeclaration` | `DataProviderDeclarationRule` | yes |
| `attributeRequiresPhpVersion` | `AttributeRequiresPhpVersionRule` | yes |
| `dataProviderData` | `DataProviderDataRule` | with [Bleeding Edge](https://phpstan.org/blog/what-is-bleeding-edge) |
| `classAttributeRequiresPhpVersion` | `ClassAttributeRequiresPhpVersionRule` | with Bleeding Edge |
| `emptyDataProvider` | `EmptyDataProviderRule` | with Bleeding Edge |
| `assertEqualsIsDiscouraged` | `AssertEqualsIsDiscouragedRule` | with Bleeding Edge and [phpstan-strict-rules](https://github.com/phpstan/phpstan-strict-rules) |
| `assertEmptyIsDiscouraged` | `AssertEmptyIsDiscouragedRule` | with Bleeding Edge and phpstan-strict-rules |

Setting a parameter to `true` enables the rule regardless of Bleeding Edge and phpstan-strict-rules.

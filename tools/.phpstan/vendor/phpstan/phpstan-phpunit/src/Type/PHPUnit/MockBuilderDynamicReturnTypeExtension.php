<?php declare(strict_types = 1);

namespace PHPStan\Type\PHPUnit;

use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPUnit\Framework\MockObject\MockBuilder;

class MockBuilderDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{

	public function getClass(): string
	{
		return MockBuilder::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		// Only the fluent methods that return the builder itself, declared as self, static, or $this.
		// The type of the object they are called on keeps the mocked class of MockBuilder<T>.
		$builderType = new ObjectType(MockBuilder::class);
		// never is a subtype of the builder too: a method that never returns, or getMock() on a final class.
		foreach ($methodReflection->getVariants() as $variant) {
			$returnType = $variant->getReturnType();
			if ($returnType instanceof NeverType || !$builderType->isSuperTypeOf($returnType)->yes()) {
				return false;
			}
		}

		return true;
	}

	public function getTypeFromMethodCall(MethodReflection $methodReflection, MethodCall $methodCall, Scope $scope): Type
	{
		return $scope->getType($methodCall->var);
	}

}

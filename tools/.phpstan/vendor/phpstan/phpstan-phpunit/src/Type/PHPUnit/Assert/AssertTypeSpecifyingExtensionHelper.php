<?php declare(strict_types = 1);

namespace PHPStan\Type\PHPUnit\Assert;

use ArrayAccess;
use Closure;
use Countable;
use EmptyIterator;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\LNumber;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\SpecifiedTypes;
use PHPStan\Analyser\TypeSpecifier;
use PHPStan\Analyser\TypeSpecifierContext;
use PHPStan\Type\FloatType;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\StringType;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use PHPStan\Type\UnionType;
use ReflectionObject;
use function array_key_exists;
use function count;
use function in_array;
use function strlen;
use function strpos;
use function substr;

class AssertTypeSpecifyingExtensionHelper
{

	/** @var Closure[] */
	private static ?array $resolvers = null;

	/**
	 * Those can specify types correctly, but would produce always-true issue
	 * @var string[]
	 */
	private static array $resolversCausingAlwaysTrue = ['ContainsOnlyInstancesOf', 'ContainsEquals', 'Contains'];

	/**
	 * @param Arg[] $args
	 */
	public static function isSupported(
		string $name,
		array $args
	): bool
	{
		[$trimmedName] = self::trimName($name);
		$resolvers = self::getExpressionResolvers();

		if (!array_key_exists($trimmedName, $resolvers)) {
			return false;
		}

		$resolver = $resolvers[$trimmedName];
		$resolverReflection = new ReflectionObject($resolver);

		return count($args) >= count($resolverReflection->getMethod('__invoke')->getParameters()) - 1;
	}

	/**
	 * @return array{string, bool} the name without "assert" and "Not", and whether it was negated
	 */
	private static function trimName(string $name): array
	{
		if (strpos($name, 'assert') !== 0) {
			return [$name, false];
		}

		$name = substr($name, strlen('assert'));

		if (strpos($name, 'Not') === 0) {
			return [substr($name, 3), true];
		}

		if (strpos($name, 'IsNot') === 0) {
			return ['Is' . substr($name, 5), true];
		}

		return [$name, false];
	}

	/**
	 * @param Arg[] $args $args
	 */
	public static function specifyTypes(
		TypeSpecifier $typeSpecifier,
		Scope $scope,
		string $name,
		array $args
	): SpecifiedTypes
	{
		$expression = self::createExpression($scope, $name, $args);
		if ($expression === null) {
			return new SpecifiedTypes([], []);
		}

		[$trimmedName, $isNegated] = self::trimName($name);
		$bypassAlwaysTrueIssue = in_array($trimmedName, self::$resolversCausingAlwaysTrue, true);

		$specifiedTypes = $typeSpecifier->specifyTypesInCondition(
			$scope,
			$expression,
			TypeSpecifierContext::createTruthy(),
		);
		if ($trimmedName === 'ArrayHasKey' && !$isNegated) {
			$specifiedTypes = self::narrowToAssertedArrayAccess($typeSpecifier, $scope, $specifiedTypes, $args[1]->value);
		}

		return $specifiedTypes->setRootExpr($bypassAlwaysTrueIssue ? new Expr\BinaryOp\BooleanAnd($expression, new Expr\Variable('nonsense')) : $expression);
	}

	/**
	 * `instanceof ArrayAccess` narrows a value of an unknown type to ArrayAccess<*, *>,
	 * which the next assertion would not accept. An ArrayAccess the assertion passed
	 * but would not accept is narrowed to the ArrayAccess<array-key, mixed> it takes.
	 */
	private static function narrowToAssertedArrayAccess(
		TypeSpecifier $typeSpecifier,
		Scope $scope,
		SpecifiedTypes $specifiedTypes,
		Expr $array
	): SpecifiedTypes
	{
		$assertedArrayAccess = new GenericObjectType(ArrayAccess::class, [
			new UnionType([new IntegerType(), new StringType()]),
			new MixedType(),
		]);

		foreach ($specifiedTypes->getSureTypes() as [$expr, $type]) {
			if ($expr !== $array) {
				continue;
			}

			$narrowedTypes = [];
			foreach (TypeUtils::flattenTypes($type) as $innerType) {
				if (
					$innerType->getObjectClassNames() === [ArrayAccess::class]
					&& $innerType->isSuperTypeOf($assertedArrayAccess)->yes()
					&& !$assertedArrayAccess->accepts($innerType, true)->yes()
				) {
					$innerType = $assertedArrayAccess;
				}
				$narrowedTypes[] = $innerType;
			}

			return $specifiedTypes->unionWith($typeSpecifier->create(
				$array,
				TypeCombinator::union(...$narrowedTypes),
				TypeSpecifierContext::createTruthy(),
				$scope,
			));
		}

		return $specifiedTypes;
	}

	/**
	 * @param Arg[] $args
	 */
	private static function createExpression(
		Scope $scope,
		string $name,
		array $args
	): ?Expr
	{
		[$trimmedName, $isNegated] = self::trimName($name);
		$resolvers = self::getExpressionResolvers();
		if ($isNegated && array_key_exists('Not' . $trimmedName, $resolvers)) {
			return $resolvers['Not' . $trimmedName]($scope, ...$args);
		}

		$resolver = $resolvers[$trimmedName];
		$expression = $resolver($scope, ...$args);
		if ($expression === null) {
			return null;
		}

		if ($isNegated) {
			$expression = new BooleanNot($expression);
		}

		return $expression;
	}

	/**
	 * @return Closure[]
	 */
	private static function getExpressionResolvers(): array
	{
		if (self::$resolvers === null) {
			self::$resolvers = [
				'Count' => static fn (Scope $scope, Arg $expected, Arg $actual): Identical => new Identical(
					$expected->value,
					new FuncCall(new Name('count'), [$actual]),
				),
				'NotCount' => static fn (Scope $scope, Arg $expected, Arg $actual): BooleanNot => new BooleanNot(
					new Identical(
						$expected->value,
						new FuncCall(new Name('count'), [$actual]),
					),
				),
				'GreaterThan' => static fn (Scope $scope, Arg $expected, Arg $actual): Expr\BinaryOp\Greater => new Expr\BinaryOp\Greater(
					$actual->value,
					$expected->value,
				),
				'GreaterThanOrEqual' => static function (Scope $scope, Arg $expected, Arg $actual): ?Expr\BinaryOp\GreaterOrEqual {
					if (!self::isIntOrFloat($scope, $expected) || !self::isIntOrFloat($scope, $actual)) {
						return null;
					}

					return new Expr\BinaryOp\GreaterOrEqual(
						$actual->value,
						$expected->value,
					);
				},
				'LessThan' => static fn (Scope $scope, Arg $expected, Arg $actual): Expr\BinaryOp\Smaller => new Expr\BinaryOp\Smaller(
					$actual->value,
					$expected->value,
				),
				'LessThanOrEqual' => static function (Scope $scope, Arg $expected, Arg $actual): ?Expr\BinaryOp\SmallerOrEqual {
					if (!self::isIntOrFloat($scope, $expected) || !self::isIntOrFloat($scope, $actual)) {
						return null;
					}

					return new Expr\BinaryOp\SmallerOrEqual(
						$actual->value,
						$expected->value,
					);
				},
				'InstanceOf' => static fn (Scope $scope, Arg $class, Arg $object): Instanceof_ => new Instanceof_(
					$object->value,
					$class->value,
				),
				'Same' => static fn (Scope $scope, Arg $expected, Arg $actual): Identical => new Identical(
					$expected->value,
					$actual->value,
				),
				'True' => static fn (Scope $scope, Arg $actual): Identical => new Identical(
					$actual->value,
					new ConstFetch(new Name('true')),
				),
				'False' => static fn (Scope $scope, Arg $actual): Identical => new Identical(
					$actual->value,
					new ConstFetch(new Name('false')),
				),
				'Null' => static fn (Scope $scope, Arg $actual): Identical => new Identical(
					$actual->value,
					new ConstFetch(new Name('null')),
				),
				'Empty' => static fn (Scope $scope, Arg $actual): Expr\BinaryOp\BooleanOr => new Expr\BinaryOp\BooleanOr(
					new Instanceof_($actual->value, new Name(EmptyIterator::class)),
					new Expr\BinaryOp\BooleanOr(
						new Expr\BinaryOp\BooleanAnd(
							new Instanceof_($actual->value, new Name(Countable::class)),
							new Identical(new FuncCall(new Name('count'), [new Arg($actual->value)]), new LNumber(0)),
						),
						new Expr\Empty_($actual->value),
					),
				),
				'IsArray' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_array'), [$actual]),
				'IsBool' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_bool'), [$actual]),
				'IsCallable' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_callable'), [$actual]),
				'IsFloat' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_float'), [$actual]),
				'IsInt' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_int'), [$actual]),
				'IsIterable' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_iterable'), [$actual]),
				'IsNumeric' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_numeric'), [$actual]),
				'IsObject' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_object'), [$actual]),
				'IsResource' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_resource'), [$actual]),
				'IsString' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_string'), [$actual]),
				'IsScalar' => static fn (Scope $scope, Arg $actual): FuncCall => new FuncCall(new Name('is_scalar'), [$actual]),
				'InternalType' => static function (Scope $scope, Arg $type, Arg $value): ?FuncCall {
					$typeNames = $scope->getType($type->value)->getConstantStrings();
					if (count($typeNames) !== 1) {
						return null;
					}

					switch ($typeNames[0]->getValue()) {
						case 'numeric':
							$functionName = 'is_numeric';
							break;
						case 'integer':
						case 'int':
							$functionName = 'is_int';
							break;

						case 'double':
						case 'float':
						case 'real':
							$functionName = 'is_float';
							break;

						case 'string':
							$functionName = 'is_string';
							break;

						case 'boolean':
						case 'bool':
							$functionName = 'is_bool';
							break;

						case 'scalar':
							$functionName = 'is_scalar';
							break;

						case 'null':
							$functionName = 'is_null';
							break;

						case 'array':
							$functionName = 'is_array';
							break;

						case 'object':
							$functionName = 'is_object';
							break;

						case 'resource':
							$functionName = 'is_resource';
							break;

						case 'callable':
							$functionName = 'is_callable';
							break;
						default:
							return null;
					}

					return new FuncCall(
						new Name($functionName),
						[
							$value,
						],
					);
				},
				'ArrayHasKey' => static fn (Scope $scope, Arg $key, Arg $array): Expr => new Expr\BinaryOp\BooleanOr(
					new Expr\BinaryOp\BooleanAnd(
						new Expr\Instanceof_($array->value, new Name('ArrayAccess')),
						new Expr\MethodCall($array->value, 'offsetExists', [$key]),
					),
					new FuncCall(new Name('array_key_exists'), [$key, $array]),
				),
				'ObjectHasAttribute' => static fn (Scope $scope, Arg $property, Arg $object): FuncCall => new FuncCall(new Name('property_exists'), [$object, $property]),
				'ObjectHasProperty' => static fn (Scope $scope, Arg $property, Arg $object): FuncCall => new FuncCall(new Name('property_exists'), [$object, $property]),
				'Contains' => static fn (Scope $scope, Arg $needle, Arg $haystack): Expr => new Expr\BinaryOp\BooleanOr(
					new Expr\Instanceof_($haystack->value, new Name('Traversable')),
					new FuncCall(new Name('in_array'), [$needle, $haystack, new Arg(new ConstFetch(new Name('true')))]),
				),
				'ContainsEquals' => static fn (Scope $scope, Arg $needle, Arg $haystack): Expr => new Expr\BinaryOp\BooleanOr(
					new Expr\Instanceof_($haystack->value, new Name('Traversable')),
					new Expr\BinaryOp\BooleanAnd(
						new Expr\BooleanNot(new Expr\Empty_($haystack->value)),
						new FuncCall(new Name('in_array'), [$needle, $haystack, new Arg(new ConstFetch(new Name('false')))]),
					),
				),
				'NotContains' => static fn (Scope $scope, Arg $needle, Arg $haystack): Expr => new Expr\BinaryOp\BooleanOr(
					new Expr\Instanceof_($haystack->value, new Name('Traversable')),
					new Expr\BooleanNot(new FuncCall(new Name('in_array'), [$needle, $haystack, new Arg(new ConstFetch(new Name('true')))])),
				),
				'NotContainsEquals' => static fn (Scope $scope, Arg $needle, Arg $haystack): Expr => new Expr\BinaryOp\BooleanOr(
					new Expr\Instanceof_($haystack->value, new Name('Traversable')),
					new Expr\BooleanNot(new FuncCall(new Name('in_array'), [$needle, $haystack, new Arg(new ConstFetch(new Name('false')))])),
				),
				'ContainsOnlyInstancesOf' => static fn (Scope $scope, Arg $className, Arg $haystack): Expr => new Expr\BinaryOp\BooleanOr(
					new Expr\Instanceof_($haystack->value, new Name('Traversable')),
					new Identical(
						$haystack->value,
						new FuncCall(new Name('array_filter'), [
							$haystack,
							new Arg(new Expr\Closure([
								'static' => true,
								'params' => [
									new Param(new Expr\Variable('_')),
								],
								'stmts' => [
									new Stmt\Return_(
										new FuncCall(new Name('is_a'), [new Arg(new Expr\Variable('_')), $className]),
									),
								],
							])),
						]),
					),
				),
			];
		}

		return self::$resolvers;
	}

	private static function isIntOrFloat(Scope $scope, Arg $arg): bool
	{
		return (new UnionType([new IntegerType(), new FloatType()]))->isSuperTypeOf($scope->getType($arg->value))->yes();
	}

}

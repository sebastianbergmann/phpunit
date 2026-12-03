<?php declare(strict_types = 1);

namespace PHPStan\Rules\PHPUnit;

use PhpParser\Node;
use PHPStan\Analyser\NodeCallbackInvoker;
use PHPStan\Analyser\Scope;
use PHPStan\BetterReflection\Reflection\ReflectionMethod;
use PHPStan\Node\Expr\TypeExpr;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function array_slice;
use function count;
use function max;
use const PHP_INT_MAX;

/**
 * @implements MultipleNodeTypesRule<Node>
 */
class DataProviderDataRule implements MultipleNodeTypesRule
{

	private TestMethodsHelper $testMethodsHelper;

	private DataProviderHelper $dataProviderHelper;

	private PHPUnitVersion $PHPUnitVersion;

	public function __construct(
		TestMethodsHelper $testMethodsHelper,
		DataProviderHelper $dataProviderHelper,
		PHPUnitVersion $PHPUnitVersion
	)
	{
		$this->testMethodsHelper = $testMethodsHelper;
		$this->dataProviderHelper = $dataProviderHelper;
		$this->PHPUnitVersion = $PHPUnitVersion;
	}

	public function getNodeTypes(): array
	{
		return [Node\Stmt\Return_::class, Node\Expr\Yield_::class, Node\Expr\YieldFrom::class];
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$node instanceof Node\Stmt\Return_
			&& !$node instanceof Node\Expr\Yield_
			&& !$node instanceof Node\Expr\YieldFrom
		) {
			return [];
		}

		$classReflection = $scope->getClassReflection();
		if ($classReflection === null) {
			return [];
		}

		$method = $scope->getFunction();
		if ($method === null) {
			$testMethodWithProviderClosure = $this->findTestMethodWithDataProviderClosure($node, $scope, $classReflection);
			if ($testMethodWithProviderClosure === null) {
				return [];
			}

			[$testMethod, $validateArgumentCount] = $testMethodWithProviderClosure;
			$this->checkDataProviderData(
				$node,
				$scope,
				$classReflection,
				[[$testMethod, !$validateArgumentCount && !$testMethod->isVariadic()]],
			);

			return [];
		}
		if ($scope->isInAnonymousFunction()) {
			return [];
		}

		$testWithProviderMethods = [];
		$testMethods = $this->testMethodsHelper->getTestMethods($classReflection, $scope);
		foreach ($testMethods as $testMethod) {
			foreach ($this->dataProviderHelper->getDataProviderMethods($scope, $testMethod, $classReflection) as [, $providerMethodName]) {
				if ($providerMethodName === $method->getName()) {
					$testWithProviderMethods[] = $testMethod;
					continue 2;
				}
			}
		}

		if (count($testWithProviderMethods) === 0) {
			return [];
		}

		$maxNumberOfParameters = $this->getMaxNumberOfParameters($testWithProviderMethods);

		$testMethodsToCheck = [];
		foreach ($testWithProviderMethods as $testWithProviderMethod) {
			$testMethodsToCheck[] = [
				$testWithProviderMethod,
				!$testWithProviderMethod->isVariadic()
				&& $testWithProviderMethod->getNumberOfParameters() !== $maxNumberOfParameters,
			];
		}

		$this->checkDataProviderData($node, $scope, $classReflection, $testMethodsToCheck);

		return [];
	}

	/**
	 * @param Node\Stmt\Return_|Node\Expr\Yield_|Node\Expr\YieldFrom $node
	 * @param Scope&NodeCallbackInvoker $scope
	 * @param list<array{ReflectionMethod, bool}> $testMethods test methods with a flag whether to trim arguments to the number of parameters
	 */
	private function checkDataProviderData(Node $node, Scope $scope, ClassReflection $classReflection, array $testMethods): void
	{
		$arraysTypes = $this->buildArrayTypesFromNode($node, $scope);
		if ($arraysTypes === []) {
			return;
		}

		foreach ($testMethods as [$testMethod, $trimArgs]) {
			$numberOfParameters = $testMethod->getNumberOfParameters();

			foreach ($arraysTypes as [$startLine, $arraysType]) {
				$args = $this->arrayItemsToArgs($arraysType, $numberOfParameters);
				if ($args === null) {
					continue;
				}

				if ($trimArgs) {
					$args = array_slice($args, 0, $numberOfParameters);
				}

				$scope->invokeNodeCallback(new Node\Expr\MethodCall(
					new TypeExpr(new ObjectType($classReflection->getName())),
					$testMethod->getName(),
					$args,
					['startLine' => $startLine],
				));
			}
		}
	}

	/**
	 * Finds the test method whose #[DataProviderClosure] attribute contains the closure
	 * the given node is directly declared in.
	 *
	 * @return array{ReflectionMethod, bool}|null test method and whether the argument count should be validated
	 */
	private function findTestMethodWithDataProviderClosure(Node $node, Scope $scope, ClassReflection $classReflection): ?array
	{
		if (!$scope->isInAnonymousFunction()) {
			return null;
		}

		// test methods declared in traits are not considered by TestMethodsHelper.
		// line numbers of a trait would also be compared with closures of the using class file.
		if ($scope->isInTrait()) {
			return null;
		}

		// skip closures nested within the data provider closure
		$parentScope = $scope->getParentScope();
		if ($parentScope === null || $parentScope->isInAnonymousFunction()) {
			return null;
		}

		$nodeStartPos = $node->getStartFilePos();
		$testMethods = $this->testMethodsHelper->getTestMethods($classReflection, $scope);
		foreach ($testMethods as $testMethod) {
			foreach ($this->dataProviderHelper->getDataProviderClosures($testMethod) as [$closure, $validateArgumentCount]) {
				if (
					$nodeStartPos < $closure->getStartFilePos()
					|| $nodeStartPos > $closure->getEndFilePos()
				) {
					continue;
				}

				return [
					$testMethod,
					$validateArgumentCount === null || !$scope->getType($validateArgumentCount)->isFalse()->yes(),
				];
			}
		}

		return null;
	}

	/**
	 * @param non-empty-array<ReflectionMethod> $testMethods
	 */
	private function getMaxNumberOfParameters(array $testMethods): int
	{
		$maxNumberOfParameters = null;
		foreach ($testMethods as $testMethod) {
			$num = $testMethod->getNumberOfParameters();
			if ($testMethod->isVariadic()) {
				return PHP_INT_MAX;
			}
			if ($maxNumberOfParameters === null) {
				$maxNumberOfParameters = $num;
				continue;
			}

			$maxNumberOfParameters = max($maxNumberOfParameters, $num);
		}

		return $maxNumberOfParameters;
	}

	/**
	 * @return array<Node\Arg>
	 */
	private function arrayItemsToArgs(Type $array, int $numberOfParameters): ?array
	{
		$args = [];

		$constArrays = $array->getConstantArrays();
		if ($constArrays !== [] && count($constArrays) === 1) {
			$keyTypes = $constArrays[0]->getKeyTypes();
			$valueTypes = $constArrays[0]->getValueTypes();
		} elseif ($array->isArray()->yes()) {
			$keyTypes = [];
			$valueTypes = [];
			for ($i = 0; $i < $numberOfParameters; ++$i) {
				$keyTypes[$i] = $array->getIterableKeyType();
				$valueTypes[$i] = $array->getIterableValueType();
			}
		} else {
			return null;
		}

		foreach ($valueTypes as $i => $valueType) {
			$key = $keyTypes[$i]->getConstantStrings();
			if (count($key) > 1) {
				return null;
			}

			if (count($key) === 0 || !$this->PHPUnitVersion->supportsNamedArgumentsInDataProvider()->yes()) {
				$arg = new Node\Arg(new TypeExpr($valueType));
				$args[] = $arg;
				continue;
			}

			$arg = new Node\Arg(
				new TypeExpr($valueType),
				false,
				false,
				[],
				new Node\Identifier($key[0]->getValue()),
			);
			$args[] = $arg;
		}

		return $args;
	}

	/**
	 * @param Node\Stmt\Return_|Node\Expr\Yield_|Node\Expr\YieldFrom $node
	 *
	 * @return list<list{int, Type}>
	 */
	private function buildArrayTypesFromNode(Node $node, Scope $scope): array
	{
		$arraysTypes = [];

		// special case for providers only containing static data, so we get more precise error lines
		if (
			($node instanceof Node\Stmt\Return_ && $node->expr instanceof Node\Expr\Array_)
			|| ($node instanceof Node\Expr\YieldFrom && $node->expr instanceof Node\Expr\Array_)
		) {
			foreach ($node->expr->items as $item) {
				if (!$item->value instanceof Node\Expr\Array_) {
					$arraysTypes = [];
					break;
				}

				$constArrays = $scope->getType($item->value)->getConstantArrays();
				if ($constArrays === []) {
					$arraysTypes = [];
					break;
				}

				foreach ($constArrays as $constArray) {
					$arraysTypes[] = [$item->value->getStartLine(), $constArray];
				}
			}

			if ($arraysTypes !== []) {
				return $arraysTypes;
			}
		}

		// general case with less precise error message lines
		if ($node instanceof Node\Stmt\Return_ || $node instanceof Node\Expr\YieldFrom) {
			if ($node->expr === null) {
				return [];
			}

			$exprType = $scope->getType($node->expr);
			$exprConstArrays = $exprType->getConstantArrays();
			foreach ($exprConstArrays as $constArray) {
				foreach ($constArray->getValueTypes() as $valueType) {
					foreach ($valueType->getConstantArrays() as $constValueArray) {
						$arraysTypes[] = [$node->getStartLine(), $constValueArray];
					}
				}
			}

			if ($arraysTypes === []) {
				foreach ($exprType->getIterableValueType()->getArrays() as $arrayType) {
					$arraysTypes[] = [$node->getStartLine(), $arrayType];
				}
			}
		} elseif ($node instanceof Node\Expr\Yield_) {
			if ($node->value === null) {
				return [];
			}

			$exprType = $scope->getType($node->value);
			foreach ($exprType->getConstantArrays() as $constValueArray) {
				$arraysTypes[] = [$node->getStartLine(), $constValueArray];
			}
		}

		return $arraysTypes;
	}

}

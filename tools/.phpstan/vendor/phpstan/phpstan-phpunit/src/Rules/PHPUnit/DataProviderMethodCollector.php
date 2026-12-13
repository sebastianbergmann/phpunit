<?php declare(strict_types = 1);

namespace PHPStan\Rules\PHPUnit;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;

/**
 * Collects the files and the start lines of the data provider methods of test classes,
 * so that DataProviderReturnTypeIgnoreExtension recognizes them in errors reported without their scope,
 * such as the errors of rules on CollectedDataNode.
 *
 * @implements Collector<InClassNode, list<array{string, int}>>
 */
final class DataProviderMethodCollector implements Collector
{

	private TestMethodsHelper $testMethodsHelper;

	private DataProviderHelper $dataProviderHelper;

	public function __construct(
		TestMethodsHelper $testMethodsHelper,
		DataProviderHelper $dataProviderHelper
	)
	{
		$this->testMethodsHelper = $testMethodsHelper;
		$this->dataProviderHelper = $dataProviderHelper;
	}

	public function getNodeType(): string
	{
		return InClassNode::class;
	}

	public function processNode(Node $node, Scope $scope)
	{
		$classReflection = $node->getClassReflection();
		$nativeReflection = $classReflection->getNativeReflection();
		$methods = [];
		foreach ($this->testMethodsHelper->getTestMethods($classReflection, $scope) as $testMethod) {
			// like DataProviderReturnTypeIgnoreExtension, only the methods of the test class itself
			foreach ($this->dataProviderHelper->getDataProviderMethods($scope, $testMethod, $classReflection) as [, $providerMethodName]) {
				if (!$nativeReflection->hasMethod($providerMethodName)) {
					continue;
				}

				$providerMethod = $nativeReflection->getMethod($providerMethodName);
				$fileName = $providerMethod->getFileName();
				$startLine = $providerMethod->getStartLine();
				if ($fileName === false || $startLine === false) {
					continue;
				}

				$methods[] = [$fileName, $startLine];
			}
		}

		if ($methods === []) {
			return null;
		}

		return $methods;
	}

}

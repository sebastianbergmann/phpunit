<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI;

use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\TestCase;
use PHPUnit\TextUI\CliArguments\Builder as CliBuilder;
use PHPUnit\TextUI\Configuration\Merger;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;

#[CoversClass(FailurePolicy::class)]
#[Medium]
#[Group('textui')]
final class FailurePolicyTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{list<non-empty-string>, list<non-empty-string>}>
     */
    public static function provider(): array
    {
        return [
            'defaults' => [
                [],
                ['phpunitWarning'],
            ],
            'all issues' => [
                ['--fail-on-all-issues'],
                ['deprecationWithUnknownTrigger', 'selfDeprecation', 'directDeprecation', 'indirectDeprecation', 'phpunitDeprecation', 'phpunitNotice', 'phpunitWarning', 'emptyTestSuite', 'incomplete', 'notice', 'risky', 'skipped', 'warning'],
            ],
            'all issues but one of each kind' => [
                ['--fail-on-all-issues', '--do-not-fail-on-deprecation', '--do-not-fail-on-phpunit-deprecation', '--do-not-fail-on-phpunit-notice', '--do-not-fail-on-phpunit-warning', '--do-not-fail-on-empty-test-suite', '--do-not-fail-on-incomplete', '--do-not-fail-on-notice', '--do-not-fail-on-risky', '--do-not-fail-on-skipped', '--do-not-fail-on-warning'],
                [],
            ],
            'deprecations' => [
                ['--fail-on-deprecation'],
                ['deprecationWithUnknownTrigger', 'selfDeprecation', 'directDeprecation', 'indirectDeprecation', 'phpunitWarning'],
            ],
            'deprecations but those triggered by first-party code in first-party code' => [
                ['--fail-on-deprecation', '--do-not-fail-on-self-deprecation'],
                ['deprecationWithUnknownTrigger', 'directDeprecation', 'indirectDeprecation', 'phpunitWarning'],
            ],
            'deprecations but those triggered by first-party code in third-party code' => [
                ['--fail-on-deprecation', '--do-not-fail-on-direct-deprecation'],
                ['deprecationWithUnknownTrigger', 'selfDeprecation', 'indirectDeprecation', 'phpunitWarning'],
            ],
            'deprecations but those triggered by third-party code in third-party code' => [
                ['--fail-on-deprecation', '--do-not-fail-on-indirect-deprecation'],
                ['deprecationWithUnknownTrigger', 'selfDeprecation', 'directDeprecation', 'phpunitWarning'],
            ],
            'only deprecations triggered by first-party code in first-party code' => [
                ['--fail-on-self-deprecation'],
                ['selfDeprecation', 'phpunitWarning'],
            ],
            'only deprecations triggered by first-party code in third-party code' => [
                ['--fail-on-direct-deprecation'],
                ['directDeprecation', 'phpunitWarning'],
            ],
            'only deprecations triggered by third-party code in third-party code' => [
                ['--fail-on-indirect-deprecation'],
                ['indirectDeprecation', 'phpunitWarning'],
            ],
            'each kind of issue that is not a deprecation' => [
                ['--fail-on-phpunit-deprecation', '--fail-on-phpunit-notice', '--fail-on-phpunit-warning', '--fail-on-empty-test-suite', '--fail-on-incomplete', '--fail-on-notice', '--fail-on-risky', '--fail-on-skipped', '--fail-on-warning'],
                ['phpunitDeprecation', 'phpunitNotice', 'phpunitWarning', 'emptyTestSuite', 'incomplete', 'notice', 'risky', 'skipped', 'warning'],
            ],
        ];
    }

    /**
     * @param list<non-empty-string> $parameters
     * @param list<non-empty-string> $expected
     */
    #[DataProvider('provider')]
    public function testKnowsWhichIssuesMakeTestRunUnsuccessful(array $parameters, array $expected): void
    {
        $emitter = $this->createStub(Emitter::class);

        $policy = FailurePolicy::from(
            new Merger($emitter)->merge(
                new CliBuilder($emitter)->fromParameters($parameters),
                DefaultConfiguration::create(),
            ),
        );

        $actual = [];

        $settings = [
            'deprecationWithUnknownTrigger' => $policy->failOnDeprecationWithUnknownTrigger(),
            'selfDeprecation'               => $policy->failOnSelfDeprecation(),
            'directDeprecation'             => $policy->failOnDirectDeprecation(),
            'indirectDeprecation'           => $policy->failOnIndirectDeprecation(),
            'phpunitDeprecation'            => $policy->failOnPhpunitDeprecation(),
            'phpunitNotice'                 => $policy->failOnPhpunitNotice(),
            'phpunitWarning'                => $policy->failOnPhpunitWarning(),
            'emptyTestSuite'                => $policy->failOnEmptyTestSuite(),
            'incomplete'                    => $policy->failOnIncomplete(),
            'notice'                        => $policy->failOnNotice(),
            'risky'                         => $policy->failOnRisky(),
            'skipped'                       => $policy->failOnSkipped(),
            'warning'                       => $policy->failOnWarning(),
        ];

        foreach ($settings as $setting => $value) {
            if ($value) {
                $actual[] = $setting;
            }
        }

        $this->assertSame($expected, $actual);
    }
}

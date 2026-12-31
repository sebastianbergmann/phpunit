<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner;

use function extension_loaded;
use function gmp_random_seed;
use function hash;
use function mt_srand;
use PHPUnit\TextUI\Configuration\Configuration;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Seeds the random number generators whose state is global to the PHP process:
 * the Mt19937 random number generator that mt_rand(), rand(), shuffle(),
 * str_shuffle(), and array_rand() use, and the random number generator of the
 * gmp extension.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class RandomNumberGeneratorSeeder
{
    private Configuration $configuration;

    /**
     * Derives a seed from the seed of the test run and the given ID.
     *
     * @return non-negative-int
     */
    public static function derive(int $seedOfTestRun, string $id): int
    {
        $randomizer = new Randomizer(
            new Xoshiro256StarStar(hash('sha256', $seedOfTestRun . "\0" . $id, true)),
        );

        // the upper bound is not PHP_INT_MAX, so that the same seed is derived
        // regardless of the size of an integer on the platform
        return $randomizer->getInt(0, 0x7FFFFFFF);
    }

    public function __construct(Configuration $configuration)
    {
        $this->configuration = $configuration;
    }

    /**
     * Seeds the random number generators with the seed of the test run.
     */
    public function seed(): void
    {
        if (!$this->configuration->seedRandomNumberGenerators()) {
            return;
        }

        $this->seedWith($this->configuration->randomSeed());
    }

    /**
     * Seeds the random number generators with a seed that is derived from the
     * seed of the test run and the given ID, so that what is run for this ID
     * gets the same random numbers regardless of filtering, execution order,
     * process isolation, and what was run before it.
     *
     * Does nothing when the random number generators are not seeded, or only
     * once, with the seed of the test run.
     */
    public function seedFor(string $id): void
    {
        if (!$this->configuration->reseedRandomNumberGenerators()) {
            return;
        }

        $this->seedWith(self::derive($this->configuration->randomSeed(), $id));
    }

    private function seedWith(int $seed): void
    {
        mt_srand($seed);

        if (extension_loaded('gmp')) {
            gmp_random_seed($seed);
        }
    }
}

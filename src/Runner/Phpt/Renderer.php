<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Phpt;

use function assert;
use function defined;
use function dirname;
use function file_put_contents;
use function strtr;
use function var_export;
use PHPUnit\Framework\TestRunner\ChildProcessBootstrap;
use SebastianBergmann\Template\InvalidArgumentException;
use SebastianBergmann\Template\Template;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @see https://qa.php.net/phpt_details.php
 *
 * @phpstan-import-type CoverageFiles from TestCase
 */
final readonly class Renderer
{
    /**
     * @param non-empty-string $phptFile
     * @param non-empty-string $code
     *
     * @return non-empty-string
     */
    public function render(string $phptFile, string $code): string
    {
        $rendered = strtr(
            $code,
            [
                '__DIR__'  => var_export(dirname($phptFile), true),
                '__FILE__' => var_export($phptFile, true),
            ],
        );

        assert($rendered !== '');

        return $rendered;
    }

    /**
     * @param non-empty-string $job
     * @param CoverageFiles    $files
     *
     * @param-out non-empty-string $job
     *
     * @throws InvalidArgumentException
     */
    public function renderForCoverage(string &$job, bool $branchCoverage, bool $pathCoverage, ?string $codeCoverageCacheDirectory, string $bootstrap, string $configurationFile, string $sourceMapFile, array $files): void
    {
        $template = new Template(
            __DIR__ . '/templates/phpt.tpl',
        );

        $composerAutoload = '\'\'';

        if (defined('PHPUNIT_COMPOSER_INSTALL')) {
            $composerAutoload = var_export(PHPUNIT_COMPOSER_INSTALL, true);
        }

        $phar = '\'\'';

        if (defined('__PHPUNIT_PHAR__')) {
            // @codeCoverageIgnoreStart
            $phar = var_export(__PHPUNIT_PHAR__, true);
            // @codeCoverageIgnoreEnd
        }

        if ($codeCoverageCacheDirectory === null) {
            $codeCoverageCacheDirectory = 'null';
        } else {
            $codeCoverageCacheDirectory = var_export($codeCoverageCacheDirectory, true);
        }

        if ($branchCoverage) {
            $branchCoverageValue = 'true';
        } else {
            $branchCoverageValue = 'false';
        }

        if ($pathCoverage) {
            $pathCoverageValue = 'true';
        } else {
            $pathCoverageValue = 'false';
        }

        $template->setVar(
            [
                'bootstrap'                  => var_export($bootstrap, true),
                'configurationFile'          => ChildProcessBootstrap::stringLiteralFragment($configurationFile),
                'sourceMapFile'              => ChildProcessBootstrap::stringLiteralFragment($sourceMapFile),
                'composerAutoload'           => $composerAutoload,
                'phar'                       => $phar,
                'job'                        => var_export($files['job'], true),
                'coverageFile'               => var_export($files['coverage'], true),
                'branchCoverage'             => $branchCoverageValue,
                'pathCoverage'               => $pathCoverageValue,
                'codeCoverageCacheDirectory' => $codeCoverageCacheDirectory,
            ],
        );

        file_put_contents($files['job'], $job);

        $rendered = $template->render();

        assert($rendered !== '');

        $job = $rendered;
    }
}

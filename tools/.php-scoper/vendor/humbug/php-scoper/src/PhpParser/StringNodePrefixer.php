<?php

declare(strict_types=1);

/*
 * This file is part of the humbug/php-scoper package.
 *
 * Copyright (c) 2017 Théo FIDRY <theo.fidry@gmail.com>,
 *                    Pádraic Brady <padraic.brady@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Humbug\PhpScoper\PhpParser;

use Humbug\PhpScoper\Scoper\PhpScoper;
use PhpParser\Error as PhpParserError;
use PhpParser\Node\Scalar\String_;
use Psr\Log\LoggerInterface;
use function sprintf;
use function substr;

/**
 * Scopes the PHP code held in a string, e.g. a nowdoc or the code given to
 * `eval()`. Code that cannot be parsed is left as is, with a warning.
 *
 * @private
 */
final readonly class StringNodePrefixer
{
    public function __construct(
        private PhpScoper $scoper,
        private LoggerInterface $logger,
        private string $filePath,
    ) {
    }

    public function prefixNowdoc(String_ $node): void
    {
        $this->prefixStringValue($node, 'nowdoc', 'nowdoc code');
    }

    public function prefixEvalCode(String_ $node): void
    {
        $this->prefixStringValue($node, 'eval() call', "eval()'d code");
    }

    /**
     * @param string $source   What the string is, to tell the user which code
     *                         was left unscoped.
     * @param string $codeName Name of the code in its virtual path, see
     *                         createVirtualPath().
     */
    private function prefixStringValue(String_ $node, string $source, string $codeName): void
    {
        $line = $node->getStartLine();

        try {
            $lastChar = substr($node->value, -1);

            $newValue = $this->scoper->scopePhp(
                $node->value,
                $this->createVirtualPath($line, $codeName),
            );

            if ("\n" !== $lastChar) {
                $newValue = substr($newValue, 0, -1);
            }

            $node->value = $newValue;
        } catch (PhpParserError $error) {
            $this->warnOfUnparsableCode($source, $line, $error);
        }
    }

    /**
     * The code of the string is not a file, and its lines count from the start
     * of the string. So the location of a problem found in it is given like
     * PHP does for eval()'d code, e.g. "src/Foo.php(12) : nowdoc code:3" for
     * the line 3 of the nowdoc starting at the line 12 of src/Foo.php.
     */
    private function createVirtualPath(int $line, string $codeName): string
    {
        return sprintf(
            '%s(%d) : %s',
            $this->filePath,
            $line,
            $codeName,
        );
    }

    private function warnOfUnparsableCode(string $source, int $line, PhpParserError $error): void
    {
        // The raw message omits the line, which counts from the start of the
        // string rather than of the file.
        $this->logger->warning(
            sprintf(
                'The PHP code of the %s (%s:%d) could not be parsed and is left unscoped: %s.',
                $source,
                $this->filePath,
                $line,
                $error->getRawMessage(),
            ),
            [
                'file' => $this->filePath,
                'line' => $line,
            ],
        );
    }
}

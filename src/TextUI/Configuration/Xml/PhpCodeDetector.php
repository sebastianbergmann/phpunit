<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\XmlConfiguration;

use function assert;
use function file_get_contents;
use function preg_match;

/**
 * PHP executes the code between an opening tag and a closing tag no matter
 * what kind of file they are in. The XML configuration file would therefore
 * be executed if it were, for instance, also configured to be the bootstrap
 * script.
 *
 * The contents of the file are searched, and not the document that was
 * created from it, because PHP does not know about XML: it also executes
 * code in a comment, in a CDATA section, or in the declaration of an entity.
 *
 * Every opening tag is considered to begin PHP code, except for those that XML
 * itself uses, because it depends on PHP's short_open_tag setting whether "<?"
 * does.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class PhpCodeDetector
{
    /**
     * @param non-empty-string $filename
     */
    public function containsPhpCode(string $filename): bool
    {
        $contents = file_get_contents($filename);

        assert($contents !== false);

        return preg_match('/<\?(?!xml(-model|-stylesheet)?\s)/', $contents) === 1;
    }
}

<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Phar;

use function sprintf;
use SebastianBergmann\Exporter\ExportContext;
use SebastianBergmann\Exporter\Exporter;
use SebastianBergmann\Exporter\ObjectExporter;
use SebastianBergmann\Exporter\ObjectNotSupportedException;

final class MessageExporter implements ObjectExporter
{
    public function handles(object $object): bool
    {
        return $object instanceof Message;
    }

    public function export(object $object, Exporter $exporter, int $indentation, ExportContext $context): string
    {
        if (!$object instanceof Message) {
            throw new ObjectNotSupportedException;
        }

        return sprintf(
            'Message "%s" to %s',
            $object->text(),
            $exporter->export($object->recipients(), $indentation, $context),
        );
    }
}

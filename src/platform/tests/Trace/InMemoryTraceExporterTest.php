<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\AI\Platform\Tests\Trace;

use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Trace\InMemoryTraceExporter;
use Symfony\AI\Platform\Trace\Trace;

final class InMemoryTraceExporterTest extends TestCase
{
    public function testStoresExportedTraces()
    {
        $exporter = new InMemoryTraceExporter();

        $this->assertSame([], $exporter->getTraces());

        $first = new Trace('trace1');
        $second = new Trace('trace2');
        $exporter->export($first);
        $exporter->export($second);

        $this->assertSame([$first, $second], $exporter->getTraces());
    }

    public function testResetClearsTheTraces()
    {
        $exporter = new InMemoryTraceExporter();
        $exporter->export(new Trace('trace1'));

        $exporter->reset();

        $this->assertSame([], $exporter->getTraces());
    }
}

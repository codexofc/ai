<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\AI\Platform\Trace;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Keeps completed traces in memory, e.g. for the profiler or tests.
 *
 * @author Arthur Michon <michon.arthurperso@gmail.com>
 */
final class InMemoryTraceExporter implements TraceExporterInterface, ResetInterface
{
    /**
     * @var Trace[]
     */
    private array $traces = [];

    public function export(Trace $trace): void
    {
        $this->traces[] = $trace;
    }

    /**
     * @return Trace[]
     */
    public function getTraces(): array
    {
        return $this->traces;
    }

    public function reset(): void
    {
        $this->traces = [];
    }
}

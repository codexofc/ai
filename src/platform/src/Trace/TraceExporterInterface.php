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

/**
 * Receives completed traces, e.g. to feed the profiler, logs or an external
 * observability backend.
 *
 * @author Arthur Michon <michon.arthurperso@gmail.com>
 */
interface TraceExporterInterface
{
    public function export(Trace $trace): void;
}

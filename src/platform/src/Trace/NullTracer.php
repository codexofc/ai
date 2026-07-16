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
 * Default tracer: no trace is recorded, no exporter is called.
 *
 * @author Arthur Michon <michon.arthurperso@gmail.com>
 */
final class NullTracer implements TracerInterface
{
    public function startSpan(SpanType $type, string $name, array $attributes = [], ?Span $parent = null): Span
    {
        return new Span('0', $type, $name, new \DateTimeImmutable());
    }

    public function endSpan(Span $span): void
    {
    }

    public function trace(SpanType $type, string $name, callable $fn, array $attributes = []): mixed
    {
        return $fn($this->startSpan($type, $name, $attributes));
    }
}

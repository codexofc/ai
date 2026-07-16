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

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MonotonicClock;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Default tracer implementation.
 *
 * Trace and span ids use the W3C Trace Context format (16 and 8 random
 * bytes, hex encoded) so they can be handed to OpenTelemetry-based backends
 * as-is.
 *
 * @author Arthur Michon <michon.arthurperso@gmail.com>
 */
final class Tracer implements TracerInterface, ResetInterface
{
    private ?Trace $trace = null;

    /**
     * @var Span[]
     */
    private array $stack = [];

    /**
     * @param TraceExporterInterface[] $exporters
     */
    public function __construct(
        private readonly iterable $exporters = [],
        private readonly ClockInterface $clock = new MonotonicClock(),
    ) {
    }

    public function startSpan(SpanType $type, string $name, array $attributes = [], ?Span $parent = null): Span
    {
        $this->trace ??= new Trace(bin2hex(random_bytes(16)));

        $parent ??= [] === $this->stack ? null : end($this->stack);

        $span = new Span(
            bin2hex(random_bytes(8)),
            $type,
            $name,
            $this->clock->now(),
            $parent?->getId(),
            $attributes,
        );

        $this->trace->addSpan($span);
        $this->stack[] = $span;

        return $span;
    }

    public function endSpan(Span $span): void
    {
        if (!$span->isEnded()) {
            $span->end($this->clock->now());
        }

        $this->stack = array_values(array_filter(
            $this->stack,
            static fn (Span $open): bool => $span->getId() !== $open->getId(),
        ));

        if ([] === $this->stack && null !== $this->trace) {
            $trace = $this->trace;
            $this->trace = null;

            foreach ($this->exporters as $exporter) {
                $exporter->export($trace);
            }
        }
    }

    public function trace(SpanType $type, string $name, callable $fn, array $attributes = []): mixed
    {
        $span = $this->startSpan($type, $name, $attributes);

        try {
            return $fn($span);
        } catch (\Throwable $exception) {
            $span->fail($exception);

            throw $exception;
        } finally {
            $this->endSpan($span);
        }
    }

    public function reset(): void
    {
        $this->trace = null;
        $this->stack = [];
    }
}

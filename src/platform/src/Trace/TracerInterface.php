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
 * Records execution traces as trees of typed spans.
 *
 * Two levels of API: trace() wraps a callable and guarantees the span is
 * closed, which fits synchronous steps. startSpan()/endSpan() give manual
 * control for steps whose end is deferred, e.g. a model span that must stay
 * open until a streamed result completes, or parallel executions that need
 * an explicit parent instead of the implicit current span.
 *
 * @author Arthur Michon <michon.arthurperso@gmail.com>
 */
interface TracerInterface
{
    /**
     * @param array<string, mixed> $attributes
     * @param Span|null            $parent     Explicit parent; defaults to the current span
     */
    public function startSpan(SpanType $type, string $name, array $attributes = [], ?Span $parent = null): Span;

    public function endSpan(Span $span): void;

    /**
     * Opens a span, runs $fn and closes the span afterwards, also when $fn
     * throws. Nested calls attach to the enclosing span; when the outermost
     * span closes, the completed trace is handed to the exporters.
     *
     * @template T
     *
     * @param callable(Span): T    $fn
     * @param array<string, mixed> $attributes
     *
     * @return T
     */
    public function trace(SpanType $type, string $name, callable $fn, array $attributes = []): mixed;
}

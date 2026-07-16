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
use Symfony\AI\Platform\Trace\NullTracer;
use Symfony\AI\Platform\Trace\SpanType;

final class NullTracerTest extends TestCase
{
    public function testTraceReturnsTheCallableResult()
    {
        $tracer = new NullTracer();

        $this->assertSame('done', $tracer->trace(SpanType::AGENT, 'agent', static fn (): string => 'done'));
    }

    public function testStartSpanReturnsAUsableSpan()
    {
        $tracer = new NullTracer();

        $span = $tracer->startSpan(SpanType::TOOL, 'get_weather');
        $span->setAttribute('key', 'value');
        $tracer->endSpan($span);

        $this->assertSame(SpanType::TOOL, $span->getType());
        $this->assertSame('get_weather', $span->getName());
    }

    public function testExceptionsBubbleUp()
    {
        $tracer = new NullTracer();

        $this->expectException(\RuntimeException::class);

        $tracer->trace(SpanType::AGENT, 'agent', static function (): void {
            throw new \RuntimeException('boom');
        });
    }
}

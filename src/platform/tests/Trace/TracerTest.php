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
use Symfony\AI\Platform\Trace\Span;
use Symfony\AI\Platform\Trace\SpanType;
use Symfony\AI\Platform\Trace\Tracer;
use Symfony\Component\Clock\MockClock;

final class TracerTest extends TestCase
{
    public function testTraceReturnsTheCallableResult()
    {
        $tracer = new Tracer();

        $result = $tracer->trace(SpanType::AGENT, 'agent', static fn (): string => 'done');

        $this->assertSame('done', $result);
    }

    public function testCompletedTraceIsExportedWhenRootSpanCloses()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $tracer->trace(SpanType::AGENT, 'agent', static fn (): null => null);

        $this->assertCount(1, $exporter->getTraces());

        $trace = $exporter->getTraces()[0];
        $this->assertCount(1, $trace->getSpans());
        $this->assertSame('agent', $trace->getRootSpan()->getName());
    }

    public function testIdsUseTheW3CTraceContextFormat()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $tracer->trace(SpanType::AGENT, 'agent', static fn (): null => null);

        $trace = $exporter->getTraces()[0];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $trace->getId());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $trace->getRootSpan()->getId());
    }

    public function testNestedSpansAreAttachedToTheirParent()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $tracer->trace(SpanType::AGENT, 'agent', static function () use ($tracer): void {
            $tracer->trace(SpanType::MODEL, 'gpt-4o-mini', static fn (): null => null);
            $tracer->trace(SpanType::TOOL, 'get_weather', static fn (): null => null);
        });

        $trace = $exporter->getTraces()[0];
        $spans = $trace->getSpans();

        $this->assertCount(3, $spans);

        [$agent, $model, $tool] = $spans;
        $this->assertNull($agent->getParentId());
        $this->assertSame($agent->getId(), $model->getParentId());
        $this->assertSame($agent->getId(), $tool->getParentId());
        $this->assertSame([$model, $tool], $trace->getChildren($agent));
    }

    public function testSpanDurationsUseTheClock()
    {
        $clock = new MockClock('2026-07-17 10:00:00');
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter], $clock);

        $tracer->trace(SpanType::AGENT, 'agent', static function () use ($clock): void {
            $clock->sleep(1.5);
        });

        $root = $exporter->getTraces()[0]->getRootSpan();
        $this->assertEqualsWithDelta(1.5, $root->getDuration(), 0.000001);
    }

    public function testExceptionsAreRecordedAndRethrown()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $caught = null;

        try {
            $tracer->trace(SpanType::TOOL, 'get_weather', static function (): void {
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $caught);
        $this->assertSame('boom', $caught->getMessage());

        $this->assertCount(1, $exporter->getTraces());

        $span = $exporter->getTraces()[0]->getRootSpan();
        $this->assertTrue($span->hasFailed());
        $this->assertTrue($span->isEnded());
        $this->assertSame(\RuntimeException::class, $span->getAttribute('error.type'));
        $this->assertSame('boom', $span->getAttribute('error.message'));
    }

    public function testAnExceptionInANestedSpanStillExportsTheFullTrace()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $caught = null;

        try {
            $tracer->trace(SpanType::AGENT, 'agent', static function () use ($tracer): void {
                $tracer->trace(SpanType::MODEL, 'claude', static function (): void {
                    throw new \RuntimeException('rate limited');
                });
            });
        } catch (\RuntimeException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $caught);

        $trace = $exporter->getTraces()[0];
        $this->assertCount(2, $trace->getSpans());
        $this->assertTrue($trace->getRootSpan()->hasFailed());
        $this->assertTrue($trace->getSpans(SpanType::MODEL)[0]->hasFailed());
    }

    public function testManualSpansSupportDeferredClosing()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $root = $tracer->startSpan(SpanType::AGENT, 'agent');
        $model = $tracer->startSpan(SpanType::MODEL, 'claude');

        $this->assertSame([], $exporter->getTraces());

        $tracer->endSpan($model);

        $this->assertSame([], $exporter->getTraces());

        $tracer->endSpan($root);

        $this->assertCount(1, $exporter->getTraces());
        $this->assertCount(2, $exporter->getTraces()[0]->getSpans());
    }

    public function testExplicitParentOverridesTheCurrentSpan()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $root = $tracer->startSpan(SpanType::AGENT, 'agent');
        $first = $tracer->startSpan(SpanType::TOOL, 'first');
        $second = $tracer->startSpan(SpanType::TOOL, 'second', parent: $root);

        $this->assertSame($root->getId(), $second->getParentId());
        $this->assertSame($root->getId(), $first->getParentId());

        $tracer->endSpan($second);
        $tracer->endSpan($first);
        $tracer->endSpan($root);

        $this->assertCount(1, $exporter->getTraces());
    }

    public function testSequentialRunsProduceSeparateTraces()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $tracer->trace(SpanType::AGENT, 'first run', static fn (): null => null);
        $tracer->trace(SpanType::AGENT, 'second run', static fn (): null => null);

        $traces = $exporter->getTraces();
        $this->assertCount(2, $traces);
        $this->assertNotSame($traces[0]->getId(), $traces[1]->getId());
    }

    public function testExportsToAllExporters()
    {
        $first = new InMemoryTraceExporter();
        $second = new InMemoryTraceExporter();
        $tracer = new Tracer([$first, $second]);

        $tracer->trace(SpanType::AGENT, 'agent', static fn (): null => null);

        $this->assertCount(1, $first->getTraces());
        $this->assertCount(1, $second->getTraces());
    }

    public function testInitialAttributesArePassedToTheSpan()
    {
        $tracer = new Tracer();

        $span = $tracer->startSpan(SpanType::MODEL, 'claude', ['gen_ai.request.model' => 'claude-sonnet']);

        $this->assertSame('claude-sonnet', $span->getAttribute('gen_ai.request.model'));
    }

    public function testEndSpanKeepsAnAlreadyRecordedEndTime()
    {
        $clock = new MockClock('2026-07-17 10:00:00');
        $tracer = new Tracer([], $clock);

        $span = $tracer->startSpan(SpanType::MODEL, 'claude');
        $endedAt = new \DateTimeImmutable('2026-07-17 10:00:01');
        $span->end($endedAt);

        $clock->sleep(10);
        $tracer->endSpan($span);

        $this->assertSame($endedAt, $span->getEndedAt());
    }

    public function testResetDiscardsTheOpenTrace()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $root = $tracer->startSpan(SpanType::AGENT, 'agent');
        $tracer->reset();
        $tracer->endSpan($root);

        $this->assertSame([], $exporter->getTraces());
    }

    public function testTheCallableReceivesTheSpan()
    {
        $tracer = new Tracer();

        $tracer->trace(SpanType::MODEL, 'claude', function (Span $span): void {
            $this->assertSame('claude', $span->getName());
            $span->setAttribute('gen_ai.usage.input_tokens', 42);
        });
    }
}

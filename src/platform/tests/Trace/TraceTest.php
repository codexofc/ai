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
use Symfony\AI\Platform\Trace\Span;
use Symfony\AI\Platform\Trace\SpanType;
use Symfony\AI\Platform\Trace\Trace;

final class TraceTest extends TestCase
{
    public function testEmptyTrace()
    {
        $trace = new Trace('trace1');

        $this->assertSame('trace1', $trace->getId());
        $this->assertSame([], $trace->getSpans());
        $this->assertNull($trace->getRootSpan());
        $this->assertNull($trace->getDuration());
    }

    public function testSpansAreKeptInInsertionOrder()
    {
        $trace = new Trace('trace1');
        $agent = $this->createSpan('a', SpanType::AGENT);
        $model = $this->createSpan('b', SpanType::MODEL, 'a');

        $trace->addSpan($agent);
        $trace->addSpan($model);

        $this->assertSame([$agent, $model], $trace->getSpans());
        $this->assertSame($agent, $trace->getRootSpan());
    }

    public function testGetSpansFiltersByType()
    {
        $trace = new Trace('trace1');
        $agent = $this->createSpan('a', SpanType::AGENT);
        $model = $this->createSpan('b', SpanType::MODEL, 'a');
        $tool = $this->createSpan('c', SpanType::TOOL, 'a');

        $trace->addSpan($agent);
        $trace->addSpan($model);
        $trace->addSpan($tool);

        $this->assertSame([$model], $trace->getSpans(SpanType::MODEL));
        $this->assertSame([$tool], $trace->getSpans(SpanType::TOOL));
        $this->assertSame([], $trace->getSpans(SpanType::RETRIEVER));
    }

    public function testGetChildrenReturnsDirectChildrenOnly()
    {
        $trace = new Trace('trace1');
        $agent = $this->createSpan('a', SpanType::AGENT);
        $model = $this->createSpan('b', SpanType::MODEL, 'a');
        $tool = $this->createSpan('c', SpanType::TOOL, 'b');

        $trace->addSpan($agent);
        $trace->addSpan($model);
        $trace->addSpan($tool);

        $this->assertSame([$model], $trace->getChildren($agent));
        $this->assertSame([$tool], $trace->getChildren($model));
        $this->assertSame([], $trace->getChildren($tool));
    }

    public function testDurationComesFromTheRootSpan()
    {
        $trace = new Trace('trace1');
        $root = new Span('a', SpanType::AGENT, 'agent', new \DateTimeImmutable('2026-07-17 10:00:00.000000'));
        $root->end(new \DateTimeImmutable('2026-07-17 10:00:02.000000'));
        $trace->addSpan($root);

        $this->assertEqualsWithDelta(2.0, $trace->getDuration(), 0.000001);
    }

    private function createSpan(string $id, SpanType $type, ?string $parentId = null): Span
    {
        return new Span($id, $type, $id, new \DateTimeImmutable(), $parentId);
    }
}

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

final class SpanTest extends TestCase
{
    public function testExposesConstructorValues()
    {
        $startedAt = new \DateTimeImmutable('2026-07-17 10:00:00');
        $span = new Span('abc123', SpanType::TOOL, 'get_weather', $startedAt, 'parent42', ['gen_ai.tool.name' => 'get_weather']);

        $this->assertSame('abc123', $span->getId());
        $this->assertSame(SpanType::TOOL, $span->getType());
        $this->assertSame('get_weather', $span->getName());
        $this->assertSame($startedAt, $span->getStartedAt());
        $this->assertSame('parent42', $span->getParentId());
        $this->assertSame(['gen_ai.tool.name' => 'get_weather'], $span->getAttributes());
    }

    public function testParentIdDefaultsToNull()
    {
        $span = new Span('abc123', SpanType::AGENT, 'agent', new \DateTimeImmutable());

        $this->assertNull($span->getParentId());
    }

    public function testIsNotEndedInitially()
    {
        $span = new Span('abc123', SpanType::AGENT, 'agent', new \DateTimeImmutable());

        $this->assertFalse($span->isEnded());
        $this->assertNull($span->getEndedAt());
        $this->assertNull($span->getDuration());
    }

    public function testEndClosesTheSpan()
    {
        $span = new Span('abc123', SpanType::MODEL, 'gpt-4o-mini', new \DateTimeImmutable('2026-07-17 10:00:00.000000'));
        $endedAt = new \DateTimeImmutable('2026-07-17 10:00:01.500000');

        $span->end($endedAt);

        $this->assertTrue($span->isEnded());
        $this->assertSame($endedAt, $span->getEndedAt());
        $this->assertEqualsWithDelta(1.5, $span->getDuration(), 0.000001);
    }

    public function testFailRecordsTheException()
    {
        $span = new Span('abc123', SpanType::TOOL, 'get_weather', new \DateTimeImmutable());

        $this->assertFalse($span->hasFailed());

        $span->fail(new \RuntimeException('Service unavailable'));

        $this->assertTrue($span->hasFailed());
        $this->assertSame(\RuntimeException::class, $span->getAttribute('error.type'));
        $this->assertSame('Service unavailable', $span->getAttribute('error.message'));
    }

    public function testAttributeAccess()
    {
        $span = new Span('abc123', SpanType::MODEL, 'claude', new \DateTimeImmutable());

        $this->assertNull($span->getAttribute('missing'));
        $this->assertSame('fallback', $span->getAttribute('missing', 'fallback'));

        $span->setAttribute('gen_ai.usage.input_tokens', 128);

        $this->assertSame(128, $span->getAttribute('gen_ai.usage.input_tokens'));
        $this->assertSame(['gen_ai.usage.input_tokens' => 128], $span->getAttributes());
    }
}

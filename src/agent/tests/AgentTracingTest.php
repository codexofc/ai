<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\AI\Agent\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\Agent;
use Symfony\AI\Platform\Message\Content\Text;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\PlainConverter;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\Result\RawResultInterface;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\AI\Platform\TokenUsage\TokenUsage;
use Symfony\AI\Platform\Trace\InMemoryTraceExporter;
use Symfony\AI\Platform\Trace\SpanType;
use Symfony\AI\Platform\Trace\Tracer;

final class AgentTracingTest extends TestCase
{
    public function testCallProducesAnAgentSpanWithANestedModelSpan()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $agent = new Agent($this->createPlatform(), 'gpt-4o', name: 'research', tracer: $tracer);
        $agent->call(new MessageBag(new UserMessage(new Text('Hello'))));

        $this->assertCount(1, $exporter->getTraces());

        $trace = $exporter->getTraces()[0];
        $this->assertCount(2, $trace->getSpans());

        $agentSpan = $trace->getRootSpan();
        $this->assertSame(SpanType::AGENT, $agentSpan->getType());
        $this->assertSame('research', $agentSpan->getName());
        $this->assertSame('research', $agentSpan->getAttribute('gen_ai.agent.name'));
        $this->assertNull($agentSpan->getParentId());

        $modelSpan = $trace->getSpans(SpanType::MODEL)[0];
        $this->assertSame('gpt-4o', $modelSpan->getName());
        $this->assertSame('gpt-4o', $modelSpan->getAttribute('gen_ai.request.model'));
        $this->assertSame($agentSpan->getId(), $modelSpan->getParentId());
    }

    public function testModelSpanCarriesTokenUsage()
    {
        $exporter = new InMemoryTraceExporter();
        $tracer = new Tracer([$exporter]);

        $tokenUsage = new TokenUsage(promptTokens: 100, completionTokens: 25, cacheReadTokens: 80);
        $agent = new Agent($this->createPlatform($tokenUsage), 'claude-sonnet', tracer: $tracer);
        $agent->call(new MessageBag(new UserMessage(new Text('Hello'))));

        $modelSpan = $exporter->getTraces()[0]->getSpans(SpanType::MODEL)[0];
        $this->assertSame(100, $modelSpan->getAttribute('gen_ai.usage.input_tokens'));
        $this->assertSame(25, $modelSpan->getAttribute('gen_ai.usage.output_tokens'));
        $this->assertSame(80, $modelSpan->getAttribute('gen_ai.usage.cache_read.input_tokens'));
        $this->assertNull($modelSpan->getAttribute('gen_ai.usage.cache_creation.input_tokens'));
    }

    public function testCallWorksWithoutATracer()
    {
        $agent = new Agent($this->createPlatform(), 'gpt-4o');
        $result = $agent->call(new MessageBag(new UserMessage(new Text('Hello'))));

        $this->assertSame('Hi there!', $result->getContent());
    }

    private function createPlatform(?TokenUsage $tokenUsage = null): PlatformInterface
    {
        $result = new TextResult('Hi there!');
        if (null !== $tokenUsage) {
            $result->getMetadata()->add('token_usage', $tokenUsage);
        }

        $platform = $this->createMock(PlatformInterface::class);
        $platform->method('invoke')
            ->willReturn(new DeferredResult(new PlainConverter($result), $this->createMock(RawResultInterface::class), []));

        return $platform;
    }
}

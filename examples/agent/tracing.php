<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Symfony\AI\Agent\Agent;
use Symfony\AI\Agent\Bridge\Wikipedia\Wikipedia;
use Symfony\AI\Agent\Toolbox\AgentProcessor;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Bridge\Anthropic\Factory;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Trace\InMemoryTraceExporter;
use Symfony\AI\Platform\Trace\Span;
use Symfony\AI\Platform\Trace\Trace;
use Symfony\AI\Platform\Trace\Tracer;

require_once dirname(__DIR__).'/bootstrap.php';

/*
 * This example records an agent run as an execution trace: a tree of typed
 * spans covering the run itself, every model invocation (with token usage,
 * including provider cache hits) and every tool execution.
 */

$exporter = new InMemoryTraceExporter();
$tracer = new Tracer([$exporter]);

$platform = Factory::createPlatform(env('ANTHROPIC_API_KEY'), httpClient: http_client());

$toolbox = new Toolbox([new Wikipedia(http_client())], logger: logger(), tracer: $tracer);
$processor = new AgentProcessor($toolbox);
$agent = new Agent($platform, 'claude-sonnet-4-5-20250929', [$processor], [$processor], 'wikipedia-researcher', $tracer);

$messages = new MessageBag(Message::ofUser('Who is the current chancellor of Germany?'));
$result = $agent->call($messages);

echo $result->getContent().\PHP_EOL.\PHP_EOL;

print_trace($exporter->getTraces()[0]);

function print_trace(Trace $trace): void
{
    echo sprintf("Trace %s\n", $trace->getId());
    print_span($trace, $trace->getRootSpan(), '', '');
}

function print_span(Trace $trace, Span $span, string $prefix, string $childPrefix): void
{
    echo sprintf(
        "%s%s %s (%.2fs)%s%s\n",
        $prefix,
        $span->getType()->value,
        $span->getName(),
        $span->getDuration(),
        format_tokens($span),
        $span->hasFailed() ? ' ⚠ '.$span->getAttribute('error.type') : '',
    );

    $children = $trace->getChildren($span);
    foreach ($children as $i => $child) {
        $isLast = $i === count($children) - 1;
        print_span(
            $trace,
            $child,
            $childPrefix.($isLast ? '└── ' : '├── '),
            $childPrefix.($isLast ? '    ' : '│   '),
        );
    }
}

function format_tokens(Span $span): string
{
    $in = $span->getAttribute('gen_ai.usage.input_tokens');
    $out = $span->getAttribute('gen_ai.usage.output_tokens');
    $cached = $span->getAttribute('gen_ai.usage.cache_read.input_tokens');

    if (null === $in && null === $out) {
        return '';
    }

    return sprintf(
        ' · in: %s%s · out: %s',
        $in ?? '?',
        null !== $cached ? sprintf(' (cache: %s)', $cached) : '',
        $out ?? '?',
    );
}

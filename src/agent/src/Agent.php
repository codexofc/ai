<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\AI\Agent;

use Symfony\AI\Agent\Exception\InvalidArgumentException;
use Symfony\AI\Agent\Exception\RuntimeException;
use Symfony\AI\Platform\Exception\ExceptionInterface;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\ResultInterface;
use Symfony\AI\Platform\TokenUsage\TokenUsageInterface;
use Symfony\AI\Platform\Trace\NullTracer;
use Symfony\AI\Platform\Trace\Span;
use Symfony\AI\Platform\Trace\SpanType;
use Symfony\AI\Platform\Trace\TracerInterface;

/**
 * @author Christopher Hertel <mail@christopher-hertel.de>
 */
final class Agent implements AgentInterface
{
    /**
     * @param InputProcessorInterface[]  $inputProcessors
     * @param OutputProcessorInterface[] $outputProcessors
     * @param non-empty-string           $model
     */
    public function __construct(
        private readonly PlatformInterface $platform,
        private readonly string $model,
        private readonly iterable $inputProcessors = [],
        private readonly iterable $outputProcessors = [],
        private readonly string $name = 'agent',
        private readonly TracerInterface $tracer = new NullTracer(),
    ) {
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws InvalidArgumentException When the platform returns a client error (4xx) indicating invalid request parameters
     * @throws RuntimeException         When the platform returns a server error (5xx) or network failure occurs
     * @throws ExceptionInterface       When the platform converter throws an exception
     */
    public function call(MessageBag $messages, array $options = []): ResultInterface
    {
        return $this->tracer->trace(
            SpanType::AGENT,
            $this->name,
            fn (): ResultInterface => $this->doCall($messages, $options),
            ['gen_ai.agent.name' => $this->name],
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private function doCall(MessageBag $messages, array $options): ResultInterface
    {
        $input = new Input($this->getModel(), $messages, $options);
        foreach ($this->inputProcessors as $inputProcessor) {
            if (!$inputProcessor instanceof InputProcessorInterface) {
                throw new InvalidArgumentException(\sprintf('Input processor "%s" must implement "%s".', $inputProcessor::class, InputProcessorInterface::class));
            }

            if ($inputProcessor instanceof AgentAwareInterface) {
                $inputProcessor->setAgent($this);
            }

            $inputProcessor->processInput($input);
        }

        $model = $input->getModel();
        $messages = $input->getMessageBag();
        $options = $input->getOptions();

        $result = $this->tracer->trace(
            SpanType::MODEL,
            $model,
            function (Span $span) use ($model, $messages, $options): ResultInterface {
                $result = $this->platform->invoke($model, $messages, $options)->getResult();

                $tokenUsage = $result->getMetadata()->get('token_usage');
                if ($tokenUsage instanceof TokenUsageInterface) {
                    $usage = [
                        'gen_ai.usage.input_tokens' => $tokenUsage->getPromptTokens(),
                        'gen_ai.usage.output_tokens' => $tokenUsage->getCompletionTokens(),
                        'gen_ai.usage.cache_read.input_tokens' => $tokenUsage->getCacheReadTokens(),
                        'gen_ai.usage.cache_creation.input_tokens' => $tokenUsage->getCacheCreationTokens(),
                    ];
                    foreach ($usage as $attribute => $tokens) {
                        if (null !== $tokens) {
                            $span->setAttribute($attribute, $tokens);
                        }
                    }
                }

                return $result;
            },
            ['gen_ai.request.model' => $model],
        );

        $output = new Output($model, $result, $messages, $options);
        foreach ($this->outputProcessors as $outputProcessor) {
            if (!$outputProcessor instanceof OutputProcessorInterface) {
                throw new InvalidArgumentException(\sprintf('Output processor "%s" must implement "%s".', $outputProcessor::class, OutputProcessorInterface::class));
            }

            if ($outputProcessor instanceof AgentAwareInterface) {
                $outputProcessor->setAgent($this);
            }

            $outputProcessor->processOutput($output);
        }

        return $output->getResult();
    }
}

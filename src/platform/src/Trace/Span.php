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
 * A single step within an execution trace: an agent run, a model invocation,
 * a tool execution, a store query or a memory operation.
 *
 * Attribute names follow the OpenTelemetry GenAI semantic conventions where
 * one exists (e.g. "gen_ai.request.model", "gen_ai.usage.input_tokens",
 * "error.type") so exporting to OTel-based backends is a plain mapping.
 *
 * @author Arthur Michon <michon.arthurperso@gmail.com>
 */
final class Span
{
    private ?\DateTimeImmutable $endedAt = null;

    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        private readonly string $id,
        private readonly SpanType $type,
        private readonly string $name,
        private readonly \DateTimeImmutable $startedAt,
        private readonly ?string $parentId = null,
        private array $attributes = [],
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): SpanType
    {
        return $this->type;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getParentId(): ?string
    {
        return $this->parentId;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function end(\DateTimeImmutable $endedAt): void
    {
        $this->endedAt = $endedAt;
    }

    public function isEnded(): bool
    {
        return null !== $this->endedAt;
    }

    /**
     * @return float|null Duration in seconds, null while the span is still open
     */
    public function getDuration(): ?float
    {
        if (null === $this->endedAt) {
            return null;
        }

        return (float) $this->endedAt->format('U.u') - (float) $this->startedAt->format('U.u');
    }

    public function fail(\Throwable $exception): void
    {
        $this->attributes['error.type'] = $exception::class;
        $this->attributes['error.message'] = $exception->getMessage();
    }

    public function hasFailed(): bool
    {
        return isset($this->attributes['error.type']);
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function getAttribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }
}

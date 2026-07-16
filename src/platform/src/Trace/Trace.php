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
 * A tree of spans describing one top-level execution, e.g. an agent run.
 *
 * Spans are kept as a flat, insertion-ordered list; the tree structure is
 * expressed through each span's parent id.
 *
 * @author Arthur Michon <michon.arthurperso@gmail.com>
 */
final class Trace
{
    /**
     * @var Span[]
     */
    private array $spans = [];

    public function __construct(
        private readonly string $id,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function addSpan(Span $span): void
    {
        $this->spans[] = $span;
    }

    /**
     * @return Span[]
     */
    public function getSpans(?SpanType $type = null): array
    {
        if (null === $type) {
            return $this->spans;
        }

        return array_values(array_filter($this->spans, static fn (Span $span): bool => $type === $span->getType()));
    }

    public function getRootSpan(): ?Span
    {
        return $this->spans[0] ?? null;
    }

    /**
     * @return Span[]
     */
    public function getChildren(Span $parent): array
    {
        return array_values(array_filter($this->spans, static fn (Span $span): bool => $parent->getId() === $span->getParentId()));
    }

    /**
     * @return float|null Duration of the root span in seconds
     */
    public function getDuration(): ?float
    {
        return $this->getRootSpan()?->getDuration();
    }
}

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

use OskarStark\Enum\Trait\Comparable;

/**
 * The kind of step a span describes, following the same open-set pattern as
 * {@see \Symfony\AI\Platform\FinishReason\FinishReasonCase}: a typed set of
 * known cases plus OTHER for instrumentation of steps core does not know
 * about (reranking, guardrails, ...).
 *
 * @author Arthur Michon <michon.arthurperso@gmail.com>
 */
enum SpanType: string
{
    use Comparable;

    /**
     * One agent run, usually the root span.
     */
    case AGENT = 'agent';

    /**
     * One model/platform invocation.
     */
    case MODEL = 'model';

    /**
     * One tool execution.
     */
    case TOOL = 'tool';

    /**
     * A store query, e.g. a similarity search.
     */
    case RETRIEVER = 'retriever';

    /**
     * A memory read or write.
     */
    case MEMORY = 'memory';

    /**
     * Custom userland instrumentation.
     */
    case OTHER = 'other';
}

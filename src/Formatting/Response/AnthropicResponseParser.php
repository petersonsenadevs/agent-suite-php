<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Response;

use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Formatting\Tools\AnthropicToolFormatter;

/**
 * Response parser for Anthropic API.
 *
 * Handles the parsing of Anthropic messages responses with content blocks.
 */
class AnthropicResponseParser extends AbstractResponseParser
{
    private AnthropicToolFormatter $toolFormatter;

    /**
     * Creates a new AnthropicResponseParser.
     *
     * @param AnthropicToolFormatter|null $toolFormatter Optional tool formatter
     */
    public function __construct(?AnthropicToolFormatter $toolFormatter = null)
    {
        $this->toolFormatter = $toolFormatter ?? new AnthropicToolFormatter();
    }

    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'anthropic';
    }

    /**
     * {@inheritdoc}
     */
    public function parseResponse(array $data, ?string $model = null): Response
    {
        $message = $this->parseMessage($data);
        $usage = $this->parseUsage($data);
        $toolCalls = $this->toolFormatter->parseToolCalls($data);
        $finishReason = $this->mapFinishReason($data['stop_reason'] ?? 'end_turn');
        $metadata = $this->parseMetadata($data);

        return new Response(
            $message,
            $usage,
            $toolCalls,
            $finishReason,
            $data['model'] ?? $model,
            $metadata
        );
    }

    /**
     * {@inheritdoc}
     */
    public function parseMessage(array $data): Message
    {
        $content = '';

        // Parse content blocks - extract text content
        foreach ($data['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $content .= $block['text'] ?? '';
            }
        }

        return Message::assistant($content);
    }

    /**
     * {@inheritdoc}
     */
    public function parseUsage(array $data): ?Usage
    {
        if (!isset($data['usage'])) {
            return null;
        }

        $usage = $data['usage'];

        return new Usage(
            $usage['input_tokens'] ?? 0,
            $usage['output_tokens'] ?? 0,
            $usage['cache_read_input_tokens'] ?? null
        );
    }

    /**
     * {@inheritdoc}
     */
    public function parseMetadata(array $data): Metadata
    {
        return $this->createMetadata([
            'id' => $data['id'] ?? null,
            'type' => $data['type'] ?? null,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'end_turn', 'stop_sequence' => Response::FINISH_STOP,
            'tool_use' => Response::FINISH_TOOL_CALLS,
            'max_tokens' => Response::FINISH_LENGTH,
            default => Response::FINISH_STOP,
        };
    }
}

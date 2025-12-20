<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Response;

use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Formatting\Tools\OpenAIToolFormatter;

/**
 * Response parser for OpenAI API.
 *
 * Handles the parsing of OpenAI chat completion responses.
 */
class OpenAIResponseParser extends AbstractResponseParser
{
    private OpenAIToolFormatter $toolFormatter;

    /**
     * Creates a new OpenAIResponseParser.
     *
     * @param OpenAIToolFormatter|null $toolFormatter Optional tool formatter
     */
    public function __construct(?OpenAIToolFormatter $toolFormatter = null)
    {
        $this->toolFormatter = $toolFormatter ?? new OpenAIToolFormatter();
    }

    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'openai';
    }

    /**
     * {@inheritdoc}
     */
    public function parseResponse(array $data, ?string $model = null): Response
    {
        $choice = $data['choices'][0] ?? [];

        $message = $this->parseMessage($data);
        $usage = $this->parseUsage($data);
        $toolCalls = $this->toolFormatter->parseToolCalls($data);
        $finishReason = $this->mapFinishReason($choice['finish_reason'] ?? 'stop');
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
        $choice = $data['choices'][0] ?? [];
        $messageData = $choice['message'] ?? [];

        return Message::assistant($messageData['content'] ?? '');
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
            $usage['prompt_tokens'] ?? 0,
            $usage['completion_tokens'] ?? 0,
            $usage['prompt_tokens_details']['cached_tokens'] ?? null
        );
    }

    /**
     * {@inheritdoc}
     */
    public function parseMetadata(array $data): Metadata
    {
        return $this->createMetadata([
            'id' => $data['id'] ?? null,
            'created' => $data['created'] ?? null,
            'system_fingerprint' => $data['system_fingerprint'] ?? null,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'stop' => Response::FINISH_STOP,
            'tool_calls', 'function_call' => Response::FINISH_TOOL_CALLS,
            'length' => Response::FINISH_LENGTH,
            'content_filter' => Response::FINISH_CONTENT_FILTER,
            default => Response::FINISH_STOP,
        };
    }
}

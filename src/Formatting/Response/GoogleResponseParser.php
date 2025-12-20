<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Response;

use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Formatting\Tools\GoogleToolFormatter;

/**
 * Response parser for Google Gemini API.
 *
 * Handles the parsing of Google Gemini generateContent responses.
 */
class GoogleResponseParser extends AbstractResponseParser
{
    private GoogleToolFormatter $toolFormatter;

    /**
     * Creates a new GoogleResponseParser.
     *
     * @param GoogleToolFormatter|null $toolFormatter Optional tool formatter
     */
    public function __construct(?GoogleToolFormatter $toolFormatter = null)
    {
        $this->toolFormatter = $toolFormatter ?? new GoogleToolFormatter();
    }

    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'google';
    }

    /**
     * {@inheritdoc}
     */
    public function parseResponse(array $data, ?string $model = null): Response
    {
        $candidate = $data['candidates'][0] ?? [];

        $message = $this->parseMessage($data);
        $usage = $this->parseUsage($data);
        $toolCalls = $this->toolFormatter->parseToolCalls($data);
        $finishReason = $this->mapFinishReason($candidate['finishReason'] ?? 'STOP');
        $metadata = $this->parseMetadata($data);

        return new Response(
            $message,
            $usage,
            $toolCalls,
            $finishReason,
            $model,
            $metadata
        );
    }

    /**
     * {@inheritdoc}
     */
    public function parseMessage(array $data): Message
    {
        $candidate = $data['candidates'][0] ?? [];
        $content = $candidate['content'] ?? [];
        $parts = $content['parts'] ?? [];

        $textContent = '';

        // Extract text from parts
        foreach ($parts as $part) {
            if (isset($part['text'])) {
                $textContent .= $part['text'];
            }
        }

        return Message::assistant($textContent);
    }

    /**
     * {@inheritdoc}
     */
    public function parseUsage(array $data): ?Usage
    {
        if (!isset($data['usageMetadata'])) {
            return null;
        }

        $usage = $data['usageMetadata'];

        return new Usage(
            $usage['promptTokenCount'] ?? 0,
            $usage['candidatesTokenCount'] ?? 0,
            $usage['cachedContentTokenCount'] ?? null
        );
    }

    /**
     * {@inheritdoc}
     */
    public function parseMetadata(array $data): Metadata
    {
        $candidate = $data['candidates'][0] ?? [];

        return $this->createMetadata([
            'safety_ratings' => $candidate['safetyRatings'] ?? null,
            'citation_metadata' => $candidate['citationMetadata'] ?? null,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'STOP' => Response::FINISH_STOP,
            'TOOL_CALL', 'FUNCTION_CALL' => Response::FINISH_TOOL_CALLS,
            'MAX_TOKENS' => Response::FINISH_LENGTH,
            'SAFETY', 'RECITATION' => Response::FINISH_CONTENT_FILTER,
            default => Response::FINISH_STOP,
        };
    }
}

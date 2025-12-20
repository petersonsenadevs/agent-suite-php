<?php

declare(strict_types=1);

namespace AgentPHP\Contracts\Formatting;

use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;

/**
 * Interface for provider-specific response parsing.
 *
 * Implementations handle the conversion from provider API responses
 * to AgentPHP's internal Response objects.
 */
interface ResponseParserInterface
{
    /**
     * Gets the provider name this parser is for.
     *
     * @return string Provider identifier
     */
    public function getProviderName(): string;

    /**
     * Parses a complete API response into a Response object.
     *
     * @param array $data Raw response data from provider
     * @param string|null $model Optional model name to include in response
     *
     * @return Response Parsed response object
     */
    public function parseResponse(array $data, ?string $model = null): Response;

    /**
     * Parses the message content from response data.
     *
     * @param array $data Raw response data
     *
     * @return Message Parsed message
     */
    public function parseMessage(array $data): Message;

    /**
     * Parses usage statistics from response data.
     *
     * @param array $data Raw response data
     *
     * @return Usage|null Parsed usage or null if not available
     */
    public function parseUsage(array $data): ?Usage;

    /**
     * Parses metadata from response data.
     *
     * @param array $data Raw response data
     *
     * @return Metadata Parsed metadata
     */
    public function parseMetadata(array $data): Metadata;

    /**
     * Maps provider-specific finish reason to standard format.
     *
     * @param string $reason Provider's finish reason
     *
     * @return string Standard finish reason constant
     */
    public function mapFinishReason(string $reason): string;

    /**
     * Extracts error information from a failed response.
     *
     * @param array $data Raw response data
     *
     * @return array{message: string, code: string|null, details: array}
     */
    public function parseError(array $data): array;
}

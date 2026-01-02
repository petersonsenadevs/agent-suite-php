<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Response;

use AgentPHP\Contracts\Formatting\ResponseParserInterface;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Usage;

/**
 * Abstract base class for response parsers.
 *
 * Provides common functionality for parsing responses from LLM providers.
 */
abstract class AbstractResponseParser implements ResponseParserInterface
{
    /**
     * {@inheritdoc}
     */
    public function parseError(array $data): array
    {
        $error = $data['error'] ?? [];

        if (is_string($error) || !is_array($error)) {
            return [
                'message' => (string) $error,
                'code' => null,
                'details' => [],
            ];
        }

        return [
            'message' => $error['message'] ?? 'Unknown error',
            'code' => $error['code'] ?? $error['type'] ?? null,
            'details' => $error,
        ];
    }

    /**
     * Creates a Metadata object from an array, filtering null values.
     *
     * @param array $data The metadata data
     *
     * @return Metadata The metadata object
     */
    protected function createMetadata(array $data): Metadata
    {
        // Filter out null values
        $filtered = array_filter($data, fn ($value) => $value !== null);

        return Metadata::fromArray($filtered);
    }
}

<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Messages;

use AgentPHP\Contracts\Formatting\MessageFormatterInterface;
use AgentPHP\Core\Message;

/**
 * Abstract base class for message formatters.
 *
 * Provides common functionality for normalizing messages and
 * extracting system messages.
 */
abstract class AbstractMessageFormatter implements MessageFormatterInterface
{
    /**
     * Normalizes a message to array format.
     *
     * @param Message|array $message The message to normalize
     *
     * @return array The normalized message array
     */
    protected function normalizeMessage(Message|array $message): array
    {
        if ($message instanceof Message) {
            return $message->toArray();
        }

        return $message;
    }

    /**
     * {@inheritdoc}
     */
    public function formatMessages(array $messages, array $options = []): array
    {
        return array_map(
            fn ($message) => $this->formatMessage($message),
            $messages
        );
    }

    /**
     * {@inheritdoc}
     */
    public function extractSystemMessage(array $messages): array
    {
        $systemMessage = null;
        $conversationMessages = [];

        foreach ($messages as $message) {
            $normalized = $this->normalizeMessage($message);

            if (($normalized['role'] ?? '') === 'system') {
                // Concatenate multiple system messages
                if ($systemMessage === null) {
                    $systemMessage = $normalized['content'] ?? '';
                } else {
                    $systemMessage .= "\n" . ($normalized['content'] ?? '');
                }
            } else {
                $conversationMessages[] = $message;
            }
        }

        return [
            'system' => $systemMessage,
            'messages' => $conversationMessages,
        ];
    }

    /**
     * Encodes a result to string for content.
     *
     * @param mixed $result The result to encode
     *
     * @return string The encoded result
     */
    protected function encodeResult(mixed $result): string
    {
        if (is_string($result)) {
            return $result;
        }

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

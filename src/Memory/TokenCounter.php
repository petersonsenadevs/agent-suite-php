<?php

declare(strict_types=1);

namespace AgentPHP\Memory;

use AgentPHP\Core\Message;

/**
 * Estimates token counts for messages.
 *
 * Provides approximate token counting for different LLM providers.
 * Uses heuristic-based estimation when provider-specific tokenizers
 * are not available.
 *
 * @package AgentPHP\Memory
 */
class TokenCounter
{
    /**
     * Average characters per token for estimation.
     * This is a rough approximation that works reasonably well for English text.
     */
    private const DEFAULT_CHARS_PER_TOKEN = 4;

    /**
     * Overhead tokens per message (for role, formatting, etc.)
     */
    private const MESSAGE_OVERHEAD = 4;

    /**
     * @var float Characters per token ratio
     */
    private float $charsPerToken;

    /**
     * @var int Overhead tokens per message
     */
    private int $messageOverhead;

    /**
     * Creates a new TokenCounter instance.
     *
     * @param float $charsPerToken   Characters per token ratio
     * @param int   $messageOverhead Overhead tokens per message
     */
    public function __construct(
        float $charsPerToken = self::DEFAULT_CHARS_PER_TOKEN,
        int $messageOverhead = self::MESSAGE_OVERHEAD
    ) {
        $this->charsPerToken = $charsPerToken;
        $this->messageOverhead = $messageOverhead;
    }

    /**
     * Creates a counter configured for OpenAI models.
     *
     * @return self
     */
    public static function forOpenAI(): self
    {
        return new self(4.0, 4);
    }

    /**
     * Creates a counter configured for Anthropic models.
     *
     * @return self
     */
    public static function forAnthropic(): self
    {
        return new self(3.5, 3);
    }

    /**
     * Creates a counter configured for Google models.
     *
     * @return self
     */
    public static function forGoogle(): self
    {
        return new self(4.0, 4);
    }

    /**
     * Counts tokens in a string.
     *
     * @param string $text The text to count
     *
     * @return int Estimated token count
     */
    public function countString(string $text): int
    {
        if (empty($text)) {
            return 0;
        }

        // Basic estimation: characters / chars_per_token
        $charCount = mb_strlen($text, 'UTF-8');

        return (int) ceil($charCount / $this->charsPerToken);
    }

    /**
     * Counts tokens in a message.
     *
     * @param Message $message The message to count
     *
     * @return int Estimated token count
     */
    public function countMessage(Message $message): int
    {
        $tokens = $this->messageOverhead;

        // Count content
        $tokens += $this->countString($message->getContent());

        // Count name if present
        if ($message->getName() !== null) {
            $tokens += $this->countString($message->getName());
        }

        return $tokens;
    }

    /**
     * Counts tokens in an array of messages.
     *
     * @param Message[] $messages The messages to count
     *
     * @return int Estimated total token count
     */
    public function countMessages(array $messages): int
    {
        $total = 0;

        foreach ($messages as $message) {
            if ($message instanceof Message) {
                $total += $this->countMessage($message);
            }
        }

        // Add some overhead for the overall conversation structure
        if (!empty($messages)) {
            $total += 3; // conversation priming
        }

        return $total;
    }

    /**
     * Counts tokens in a message array (raw array format).
     *
     * @param array $messageArray The message data array
     *
     * @return int Estimated token count
     */
    public function countMessageArray(array $messageArray): int
    {
        $tokens = $this->messageOverhead;

        if (isset($messageArray['content'])) {
            $tokens += $this->countString((string) $messageArray['content']);
        }

        if (isset($messageArray['name'])) {
            $tokens += $this->countString((string) $messageArray['name']);
        }

        return $tokens;
    }

    /**
     * Estimates how many messages can fit within a token limit.
     *
     * @param Message[] $messages  The messages to check
     * @param int       $maxTokens Maximum token limit
     *
     * @return int Number of messages that fit (from the end)
     */
    public function getMessageCountWithinLimit(array $messages, int $maxTokens): int
    {
        $messages = array_values($messages);
        $count = count($messages);
        $tokens = 3; // conversation overhead

        for ($i = $count - 1; $i >= 0; $i--) {
            $messageTokens = $this->countMessage($messages[$i]);

            if ($tokens + $messageTokens > $maxTokens) {
                return $count - $i - 1;
            }

            $tokens += $messageTokens;
        }

        return $count;
    }

    /**
     * Gets the characters per token ratio.
     *
     * @return float
     */
    public function getCharsPerToken(): float
    {
        return $this->charsPerToken;
    }

    /**
     * Gets the message overhead.
     *
     * @return int
     */
    public function getMessageOverhead(): int
    {
        return $this->messageOverhead;
    }

    /**
     * Estimates tokens for a given character count.
     *
     * @param int $charCount Number of characters
     *
     * @return int Estimated tokens
     */
    public function estimateTokensFromChars(int $charCount): int
    {
        return (int) ceil($charCount / $this->charsPerToken);
    }

    /**
     * Estimates characters for a given token count.
     *
     * @param int $tokenCount Number of tokens
     *
     * @return int Estimated characters
     */
    public function estimateCharsFromTokens(int $tokenCount): int
    {
        return (int) floor($tokenCount * $this->charsPerToken);
    }
}

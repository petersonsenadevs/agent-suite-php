<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use JsonSerializable;

/**
 * Represents token usage statistics from an LLM response.
 *
 * This immutable value object tracks prompt tokens, completion tokens,
 * and provides the total count.
 *
 * @package AgentPHP\Core
 */
class Usage implements JsonSerializable
{
    /**
     * @var int Number of tokens in the prompt
     */
    private int $promptTokens;

    /**
     * @var int Number of tokens in the completion
     */
    private int $completionTokens;

    /**
     * @var int|null Cached tokens (for providers that support it)
     */
    private ?int $cachedTokens;

    /**
     * Creates a new Usage instance.
     *
     * @param int      $promptTokens     Number of tokens in the prompt
     * @param int      $completionTokens Number of tokens in the completion
     * @param int|null $cachedTokens     Number of cached tokens (optional)
     */
    public function __construct(
        int $promptTokens,
        int $completionTokens,
        ?int $cachedTokens = null
    ) {
        $this->promptTokens = $promptTokens;
        $this->completionTokens = $completionTokens;
        $this->cachedTokens = $cachedTokens;
    }

    /**
     * Gets the number of prompt tokens.
     *
     * @return int
     */
    public function getPromptTokens(): int
    {
        return $this->promptTokens;
    }

    /**
     * Gets the number of completion tokens.
     *
     * @return int
     */
    public function getCompletionTokens(): int
    {
        return $this->completionTokens;
    }

    /**
     * Gets the number of cached tokens.
     *
     * @return int|null
     */
    public function getCachedTokens(): ?int
    {
        return $this->cachedTokens;
    }

    /**
     * Gets the total number of tokens.
     *
     * @return int
     */
    public function getTotalTokens(): int
    {
        return $this->promptTokens + $this->completionTokens;
    }

    /**
     * Checks if there is cached token information.
     *
     * @return bool
     */
    public function hasCachedTokens(): bool
    {
        return $this->cachedTokens !== null;
    }

    /**
     * Adds another Usage to this one.
     *
     * @param Usage $other The usage to add
     *
     * @return self A new Usage with combined values
     */
    public function add(Usage $other): self
    {
        $cachedTokens = null;
        if ($this->cachedTokens !== null || $other->cachedTokens !== null) {
            $cachedTokens = ($this->cachedTokens ?? 0) + ($other->cachedTokens ?? 0);
        }

        return new self(
            $this->promptTokens + $other->promptTokens,
            $this->completionTokens + $other->completionTokens,
            $cachedTokens
        );
    }

    /**
     * Creates a Usage with zero values.
     *
     * @return self
     */
    public static function zero(): self
    {
        return new self(0, 0);
    }

    /**
     * Converts the usage to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'total_tokens' => $this->getTotalTokens(),
        ];

        if ($this->cachedTokens !== null) {
            $data['cached_tokens'] = $this->cachedTokens;
        }

        return $data;
    }

    /**
     * Creates a Usage from an array.
     *
     * @param array $data The array data
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['prompt_tokens'] ?? 0,
            $data['completion_tokens'] ?? 0,
            $data['cached_tokens'] ?? null
        );
    }

    /**
     * Serializes the usage to JSON.
     *
     * @return array
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}

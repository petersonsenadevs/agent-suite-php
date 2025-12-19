<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use JsonSerializable;

/**
 * Represents token usage statistics from an LLM response.
 *
 * This immutable value object tracks all token usage information
 * returned by the provider including input, output, cached,
 * reasoning tokens, and any additional provider-specific data.
 *
 * @package AgentPHP\Core
 */
class Usage implements JsonSerializable
{
    /**
     * @var int Number of tokens in the input/prompt
     */
    private int $inputTokens;

    /**
     * @var int Number of tokens in the output/completion
     */
    private int $outputTokens;

    /**
     * @var int|null Cached tokens (for providers that support caching)
     */
    private ?int $cachedTokens;

    /**
     * @var int|null Reasoning tokens (for o1 and similar models)
     */
    private ?int $reasoningTokens;

    /**
     * @var string|null The model used
     */
    private ?string $model;

    /**
     * @var string|null The finish reason (stop, length, tool_calls, etc.)
     */
    private ?string $finishReason;

    /**
     * @var array Raw usage data from the provider
     */
    private array $rawData;

    /**
     * Creates a new Usage instance.
     *
     * @param int         $inputTokens     Number of tokens in the input/prompt
     * @param int         $outputTokens    Number of tokens in the output/completion
     * @param int|null    $cachedTokens    Number of cached tokens (optional)
     * @param int|null    $reasoningTokens Number of reasoning tokens (optional)
     * @param string|null $model           The model used (optional)
     * @param string|null $finishReason    The finish reason (optional)
     * @param array       $rawData         Raw provider data (optional)
     */
    public function __construct(
        int $inputTokens,
        int $outputTokens,
        ?int $cachedTokens = null,
        ?int $reasoningTokens = null,
        ?string $model = null,
        ?string $finishReason = null,
        array $rawData = []
    ) {
        $this->inputTokens = $inputTokens;
        $this->outputTokens = $outputTokens;
        $this->cachedTokens = $cachedTokens;
        $this->reasoningTokens = $reasoningTokens;
        $this->model = $model;
        $this->finishReason = $finishReason;
        $this->rawData = $rawData;
    }

    /**
     * Gets the number of input/prompt tokens.
     *
     * @return int
     */
    public function getInputTokens(): int
    {
        return $this->inputTokens;
    }

    /**
     * Gets the number of input/prompt tokens (alias for getInputTokens).
     *
     * @return int
     */
    public function getPromptTokens(): int
    {
        return $this->inputTokens;
    }

    /**
     * Gets the number of output/completion tokens.
     *
     * @return int
     */
    public function getOutputTokens(): int
    {
        return $this->outputTokens;
    }

    /**
     * Gets the number of output/completion tokens (alias for getOutputTokens).
     *
     * @return int
     */
    public function getCompletionTokens(): int
    {
        return $this->outputTokens;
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
     * Gets the number of reasoning tokens (for o1 models).
     *
     * @return int|null
     */
    public function getReasoningTokens(): ?int
    {
        return $this->reasoningTokens;
    }

    /**
     * Gets the model used.
     *
     * @return string|null
     */
    public function getModel(): ?string
    {
        return $this->model;
    }

    /**
     * Gets the finish reason.
     *
     * @return string|null
     */
    public function getFinishReason(): ?string
    {
        return $this->finishReason;
    }

    /**
     * Gets the raw usage data from the provider.
     *
     * @return array
     */
    public function getRawData(): array
    {
        return $this->rawData;
    }

    /**
     * Gets a specific value from raw data.
     *
     * @param string $key     The key to look for
     * @param mixed  $default Default value if not found
     *
     * @return mixed
     */
    public function getRaw(string $key, $default = null)
    {
        return $this->rawData[$key] ?? $default;
    }

    /**
     * Gets the total number of tokens (input + output).
     *
     * @return int
     */
    public function getTotalTokens(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }

    /**
     * Gets the total billable tokens (excluding cached if applicable).
     *
     * @return int
     */
    public function getBillableTokens(): int
    {
        $billable = $this->inputTokens + $this->outputTokens;

        // Some providers don't charge for cached tokens
        if ($this->cachedTokens !== null) {
            $billable -= $this->cachedTokens;
        }

        return max(0, $billable);
    }

    /**
     * Checks if there is cached token information.
     *
     * @return bool
     */
    public function hasCachedTokens(): bool
    {
        return $this->cachedTokens !== null && $this->cachedTokens > 0;
    }

    /**
     * Checks if there is reasoning token information.
     *
     * @return bool
     */
    public function hasReasoningTokens(): bool
    {
        return $this->reasoningTokens !== null && $this->reasoningTokens > 0;
    }

    /**
     * Checks if the completion was stopped normally.
     *
     * @return bool
     */
    public function isComplete(): bool
    {
        return $this->finishReason === 'stop' || $this->finishReason === 'end_turn';
    }

    /**
     * Checks if the completion was stopped due to length limit.
     *
     * @return bool
     */
    public function isLengthLimited(): bool
    {
        return $this->finishReason === 'length' || $this->finishReason === 'max_tokens';
    }

    /**
     * Checks if the completion includes tool calls.
     *
     * @return bool
     */
    public function hasToolCalls(): bool
    {
        return $this->finishReason === 'tool_calls' || $this->finishReason === 'tool_use';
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

        $reasoningTokens = null;
        if ($this->reasoningTokens !== null || $other->reasoningTokens !== null) {
            $reasoningTokens = ($this->reasoningTokens ?? 0) + ($other->reasoningTokens ?? 0);
        }

        return new self(
            $this->inputTokens + $other->inputTokens,
            $this->outputTokens + $other->outputTokens,
            $cachedTokens,
            $reasoningTokens,
            $this->model ?? $other->model,
            $other->finishReason ?? $this->finishReason,
            array_merge($this->rawData, $other->rawData)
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
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
            'total_tokens' => $this->getTotalTokens(),
        ];

        if ($this->cachedTokens !== null) {
            $data['cached_tokens'] = $this->cachedTokens;
        }

        if ($this->reasoningTokens !== null) {
            $data['reasoning_tokens'] = $this->reasoningTokens;
        }

        if ($this->model !== null) {
            $data['model'] = $this->model;
        }

        if ($this->finishReason !== null) {
            $data['finish_reason'] = $this->finishReason;
        }

        if (!empty($this->rawData)) {
            $data['raw'] = $this->rawData;
        }

        // Include legacy keys for backwards compatibility
        $data['prompt_tokens'] = $this->inputTokens;
        $data['completion_tokens'] = $this->outputTokens;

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
        // Support both new and legacy key names
        $inputTokens = $data['input_tokens']
            ?? $data['prompt_tokens']
            ?? 0;

        $outputTokens = $data['output_tokens']
            ?? $data['completion_tokens']
            ?? 0;

        return new self(
            $inputTokens,
            $outputTokens,
            $data['cached_tokens'] ?? $data['cache_read_input_tokens'] ?? null,
            $data['reasoning_tokens'] ?? null,
            $data['model'] ?? null,
            $data['finish_reason'] ?? null,
            $data['raw'] ?? []
        );
    }

    /**
     * Creates a Usage from OpenAI response format.
     *
     * @param array       $usage        The usage data from OpenAI
     * @param string|null $model        The model used
     * @param string|null $finishReason The finish reason
     *
     * @return self
     */
    public static function fromOpenAI(array $usage, ?string $model = null, ?string $finishReason = null): self
    {
        return new self(
            $usage['prompt_tokens'] ?? 0,
            $usage['completion_tokens'] ?? 0,
            $usage['prompt_tokens_details']['cached_tokens'] ?? null,
            $usage['completion_tokens_details']['reasoning_tokens'] ?? null,
            $model,
            $finishReason,
            $usage
        );
    }

    /**
     * Creates a Usage from Anthropic response format.
     *
     * @param array       $usage        The usage data from Anthropic
     * @param string|null $model        The model used
     * @param string|null $finishReason The stop reason
     *
     * @return self
     */
    public static function fromAnthropic(array $usage, ?string $model = null, ?string $finishReason = null): self
    {
        return new self(
            $usage['input_tokens'] ?? 0,
            $usage['output_tokens'] ?? 0,
            $usage['cache_read_input_tokens'] ?? null,
            null, // Anthropic doesn't have reasoning tokens
            $model,
            $finishReason,
            $usage
        );
    }

    /**
     * Creates a Usage from Google response format.
     *
     * @param array       $usage        The usage metadata from Google
     * @param string|null $model        The model used
     * @param string|null $finishReason The finish reason
     *
     * @return self
     */
    public static function fromGoogle(array $usage, ?string $model = null, ?string $finishReason = null): self
    {
        return new self(
            $usage['promptTokenCount'] ?? 0,
            $usage['candidatesTokenCount'] ?? 0,
            $usage['cachedContentTokenCount'] ?? null,
            null,
            $model,
            $finishReason,
            $usage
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

    /**
     * Returns a human-readable summary of the usage.
     *
     * @return string
     */
    public function __toString(): string
    {
        $parts = [
            "Input: {$this->inputTokens}",
            "Output: {$this->outputTokens}",
            "Total: {$this->getTotalTokens()}",
        ];

        if ($this->cachedTokens !== null) {
            $parts[] = "Cached: {$this->cachedTokens}";
        }

        if ($this->reasoningTokens !== null) {
            $parts[] = "Reasoning: {$this->reasoningTokens}";
        }

        if ($this->model !== null) {
            $parts[] = "Model: {$this->model}";
        }

        if ($this->finishReason !== null) {
            $parts[] = "Finish: {$this->finishReason}";
        }

        return implode(' | ', $parts);
    }

    /**
     * Gets a detailed summary array for display purposes.
     *
     * @return array
     */
    public function getSummary(): array
    {
        $summary = [
            'tokens' => [
                'input' => $this->inputTokens,
                'output' => $this->outputTokens,
                'total' => $this->getTotalTokens(),
            ],
        ];

        if ($this->cachedTokens !== null) {
            $summary['tokens']['cached'] = $this->cachedTokens;
            $summary['tokens']['billable'] = $this->getBillableTokens();
        }

        if ($this->reasoningTokens !== null) {
            $summary['tokens']['reasoning'] = $this->reasoningTokens;
        }

        if ($this->model !== null) {
            $summary['model'] = $this->model;
        }

        if ($this->finishReason !== null) {
            $summary['finish_reason'] = $this->finishReason;
            $summary['status'] = $this->getStatusDescription();
        }

        return $summary;
    }

    /**
     * Gets a human-readable status description.
     *
     * @return string
     */
    public function getStatusDescription(): string
    {
        return match ($this->finishReason) {
            'stop', 'end_turn' => 'Completed normally',
            'length', 'max_tokens' => 'Stopped due to token limit',
            'tool_calls', 'tool_use' => 'Tool execution required',
            'content_filter' => 'Filtered by content policy',
            null => 'Unknown',
            default => ucfirst(str_replace('_', ' ', $this->finishReason)),
        };
    }
}

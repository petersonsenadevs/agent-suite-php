<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolResult;
use JsonSerializable;

/**
 * Represents a single step in the ReAct (Reasoning + Acting) loop.
 *
 * Each step contains information about what the agent is thinking,
 * what actions it decided to take, and what it observed from those actions.
 */
class ReActStep implements JsonSerializable
{
    public const TYPE_THOUGHT = 'thought';
    public const TYPE_ACTION = 'action';
    public const TYPE_OBSERVATION = 'observation';
    public const TYPE_FINAL = 'final';

    /** @var int The step number in the loop */
    private int $stepNumber;

    /** @var string The type of step (thought, action, observation, final) */
    private string $type;

    /** @var string|null The agent's thought/reasoning */
    private ?string $thought;

    /** @var ToolCall[]|null The tool calls decided by the agent */
    private ?array $actions;

    /** @var ToolResult[]|null The results from tool executions */
    private ?array $observations;

    /** @var string|null The final answer (for final steps) */
    private ?string $answer;

    /** @var bool Whether this is the final step */
    private bool $isFinal;

    /** @var array Additional metadata */
    private array $metadata;

    /** @var float|null Start timestamp of this step */
    private ?float $startTime;

    /** @var float|null End timestamp of this step */
    private ?float $endTime;

    /** @var int|null Input tokens used in this step */
    private ?int $inputTokens;

    /** @var int|null Output tokens used in this step */
    private ?int $outputTokens;

    /**
     * Creates a new ReActStep.
     *
     * @param int $stepNumber The step number
     * @param string $type The step type
     * @param string|null $thought The thought content
     * @param ToolCall[]|null $actions The actions taken
     * @param ToolResult[]|null $observations The observations
     * @param string|null $answer The final answer
     * @param bool $isFinal Whether this is final
     * @param array $metadata Additional metadata
     * @param float|null $startTime Start timestamp
     * @param float|null $endTime End timestamp
     * @param int|null $inputTokens Input tokens used
     * @param int|null $outputTokens Output tokens used
     */
    private function __construct(
        int $stepNumber,
        string $type,
        ?string $thought = null,
        ?array $actions = null,
        ?array $observations = null,
        ?string $answer = null,
        bool $isFinal = false,
        array $metadata = [],
        ?float $startTime = null,
        ?float $endTime = null,
        ?int $inputTokens = null,
        ?int $outputTokens = null
    ) {
        $this->stepNumber = $stepNumber;
        $this->type = $type;
        $this->thought = $thought;
        $this->actions = $actions;
        $this->observations = $observations;
        $this->answer = $answer;
        $this->isFinal = $isFinal;
        $this->metadata = $metadata;
        $this->startTime = $startTime;
        $this->endTime = $endTime;
        $this->inputTokens = $inputTokens;
        $this->outputTokens = $outputTokens;
    }

    /**
     * Creates a thought step.
     *
     * @param int $stepNumber The step number
     * @param string $thought The agent's thought/reasoning
     * @param array $metadata Additional metadata
     */
    public static function thought(int $stepNumber, string $thought, array $metadata = []): self
    {
        return new self(
            $stepNumber,
            self::TYPE_THOUGHT,
            $thought,
            null,
            null,
            null,
            false,
            $metadata
        );
    }

    /**
     * Creates an action step.
     *
     * @param int $stepNumber The step number
     * @param ToolCall[] $toolCalls The tool calls to execute
     * @param string|null $thought Optional thought before action
     * @param array $metadata Additional metadata
     */
    public static function action(int $stepNumber, array $toolCalls, ?string $thought = null, array $metadata = []): self
    {
        return new self(
            $stepNumber,
            self::TYPE_ACTION,
            $thought,
            $toolCalls,
            null,
            null,
            false,
            $metadata
        );
    }

    /**
     * Creates an observation step.
     *
     * @param int $stepNumber The step number
     * @param ToolResult[] $results The tool execution results
     * @param array $metadata Additional metadata
     */
    public static function observation(int $stepNumber, array $results, array $metadata = []): self
    {
        return new self(
            $stepNumber,
            self::TYPE_OBSERVATION,
            null,
            null,
            $results,
            null,
            false,
            $metadata
        );
    }

    /**
     * Creates a final step with the answer.
     *
     * @param int $stepNumber The step number
     * @param string $answer The final answer
     * @param string|null $thought Optional final thought
     * @param bool $reachedMaxSteps Whether max steps was reached
     * @param array $metadata Additional metadata
     */
    public static function final(
        int $stepNumber,
        string $answer,
        ?string $thought = null,
        bool $reachedMaxSteps = false,
        array $metadata = []
    ): self {
        $metadata['reached_max_steps'] = $reachedMaxSteps;

        return new self(
            $stepNumber,
            self::TYPE_FINAL,
            $thought,
            null,
            null,
            $answer,
            true,
            $metadata
        );
    }

    /**
     * Gets the step number.
     */
    public function getStepNumber(): int
    {
        return $this->stepNumber;
    }

    /**
     * Gets the step type.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Gets the thought content.
     */
    public function getThought(): ?string
    {
        return $this->thought;
    }

    /**
     * Gets the actions (tool calls).
     *
     * @return ToolCall[]|null
     */
    public function getActions(): ?array
    {
        return $this->actions;
    }

    /**
     * Gets the observations (tool results).
     *
     * @return ToolResult[]|null
     */
    public function getObservations(): ?array
    {
        return $this->observations;
    }

    /**
     * Gets the final answer.
     */
    public function getAnswer(): ?string
    {
        return $this->answer;
    }

    /**
     * Checks if this is the final step.
     */
    public function isFinal(): bool
    {
        return $this->isFinal;
    }

    /**
     * Gets the metadata.
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * Gets a specific metadata value.
     *
     * @param string $key The key
     * @param mixed $default Default value
     *
     * @return mixed
     */
    public function getMetadataValue(string $key, $default = null)
    {
        return $this->metadata[$key] ?? $default;
    }

    /**
     * Checks if this is a thought step.
     */
    public function isThought(): bool
    {
        return $this->type === self::TYPE_THOUGHT;
    }

    /**
     * Checks if this is an action step.
     */
    public function isAction(): bool
    {
        return $this->type === self::TYPE_ACTION;
    }

    /**
     * Checks if this is an observation step.
     */
    public function isObservation(): bool
    {
        return $this->type === self::TYPE_OBSERVATION;
    }

    /**
     * Checks if max steps was reached.
     */
    public function reachedMaxSteps(): bool
    {
        return $this->metadata['reached_max_steps'] ?? false;
    }

    /**
     * Gets the start timestamp.
     */
    public function getStartTime(): ?float
    {
        return $this->startTime;
    }

    /**
     * Gets the end timestamp.
     */
    public function getEndTime(): ?float
    {
        return $this->endTime;
    }

    /**
     * Gets the duration in seconds.
     */
    public function getDuration(): ?float
    {
        if ($this->startTime === null || $this->endTime === null) {
            return null;
        }
        return $this->endTime - $this->startTime;
    }

    /**
     * Gets the duration in milliseconds.
     */
    public function getDurationMs(): ?float
    {
        $duration = $this->getDuration();
        return $duration !== null ? $duration * 1000 : null;
    }

    /**
     * Gets the input tokens used.
     */
    public function getInputTokens(): ?int
    {
        return $this->inputTokens;
    }

    /**
     * Gets the output tokens used.
     */
    public function getOutputTokens(): ?int
    {
        return $this->outputTokens;
    }

    /**
     * Gets the total tokens used.
     */
    public function getTotalTokens(): ?int
    {
        if ($this->inputTokens === null && $this->outputTokens === null) {
            return null;
        }
        return ($this->inputTokens ?? 0) + ($this->outputTokens ?? 0);
    }

    /**
     * Sets the start timestamp.
     *
     * @param float $time The start time
     */
    public function setStartTime(float $time): self
    {
        $this->startTime = $time;
        return $this;
    }

    /**
     * Sets the end timestamp.
     *
     * @param float $time The end time
     */
    public function setEndTime(float $time): self
    {
        $this->endTime = $time;
        return $this;
    }

    /**
     * Sets token usage.
     *
     * @param int $input Input tokens
     * @param int $output Output tokens
     */
    public function setTokenUsage(int $input, int $output): self
    {
        $this->inputTokens = $input;
        $this->outputTokens = $output;
        return $this;
    }

    /**
     * Creates a copy with timing information.
     *
     * @param float $startTime Start timestamp
     * @param float $endTime End timestamp
     */
    public function withTiming(float $startTime, float $endTime): self
    {
        $step = clone $this;
        $step->startTime = $startTime;
        $step->endTime = $endTime;
        return $step;
    }

    /**
     * Creates a copy with token usage.
     *
     * @param int $inputTokens Input tokens
     * @param int $outputTokens Output tokens
     */
    public function withTokens(int $inputTokens, int $outputTokens): self
    {
        $step = clone $this;
        $step->inputTokens = $inputTokens;
        $step->outputTokens = $outputTokens;
        return $step;
    }

    /**
     * Converts to array.
     */
    public function toArray(): array
    {
        $data = [
            'step_number' => $this->stepNumber,
            'type' => $this->type,
            'is_final' => $this->isFinal,
        ];

        if ($this->thought !== null) {
            $data['thought'] = $this->thought;
        }

        if ($this->actions !== null) {
            $data['actions'] = array_map(
                fn(ToolCall $call) => $call->toArray(),
                $this->actions
            );
        }

        if ($this->observations !== null) {
            $data['observations'] = array_map(
                fn(ToolResult $result) => $result->toArray(),
                $this->observations
            );
        }

        if ($this->answer !== null) {
            $data['answer'] = $this->answer;
        }

        if (!empty($this->metadata)) {
            $data['metadata'] = $this->metadata;
        }

        // Add timing information
        if ($this->startTime !== null) {
            $data['start_time'] = $this->startTime;
        }

        if ($this->endTime !== null) {
            $data['end_time'] = $this->endTime;
        }

        $duration = $this->getDuration();
        if ($duration !== null) {
            $data['duration_ms'] = round($duration * 1000, 2);
        }

        // Add token usage
        if ($this->inputTokens !== null) {
            $data['input_tokens'] = $this->inputTokens;
        }

        if ($this->outputTokens !== null) {
            $data['output_tokens'] = $this->outputTokens;
        }

        return $data;
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Returns a string representation for debugging.
     */
    public function __toString(): string
    {
        $duration = $this->getDurationMs();
        $timing = $duration !== null ? sprintf(' (%.1fms)', $duration) : '';

        switch ($this->type) {
            case self::TYPE_THOUGHT:
                return sprintf('[Step %d] Thought%s: %s', $this->stepNumber, $timing, $this->thought);
            case self::TYPE_ACTION:
                $tools = array_map(fn(ToolCall $c) => $c->getName(), $this->actions ?? []);
                return sprintf('[Step %d] Action%s: %s', $this->stepNumber, $timing, implode(', ', $tools));
            case self::TYPE_OBSERVATION:
                return sprintf('[Step %d] Observation%s: %d results', $this->stepNumber, $timing, count($this->observations ?? []));
            case self::TYPE_FINAL:
                return sprintf('[Step %d] Final%s: %s', $this->stepNumber, $timing, substr($this->answer ?? '', 0, 50));
            default:
                return sprintf('[Step %d] %s%s', $this->stepNumber, $this->type, $timing);
        }
    }

    /**
     * Returns detailed string representation.
     *
     * @param bool $includeContent Whether to include full content
     * @param int $maxContentLength Maximum content length to show
     */
    public function toDetailedString(bool $includeContent = true, int $maxContentLength = 200): string
    {
        $lines = [];
        $duration = $this->getDurationMs();
        $tokens = $this->getTotalTokens();

        // Header
        $header = sprintf('[Step %d - %s]', $this->stepNumber, strtoupper($this->type));
        if ($duration !== null) {
            $header .= sprintf(' %.1fms', $duration);
        }
        if ($tokens !== null) {
            $header .= sprintf(' (%d tokens)', $tokens);
        }
        $lines[] = $header;

        // Content based on type
        if ($includeContent) {
            switch ($this->type) {
                case self::TYPE_THOUGHT:
                case self::TYPE_ACTION:
                    if ($this->thought) {
                        $thought = strlen($this->thought) > $maxContentLength
                            ? substr($this->thought, 0, $maxContentLength) . '...'
                            : $this->thought;
                        $lines[] = '  Thought: ' . $thought;
                    }
                    if ($this->actions) {
                        foreach ($this->actions as $action) {
                            $args = json_encode($action->getArguments());
                            $args = strlen($args) > 80 ? substr($args, 0, 77) . '...' : $args;
                            $lines[] = sprintf('  Tool: %s(%s)', $action->getName(), $args);
                        }
                    }
                    break;

                case self::TYPE_OBSERVATION:
                    if ($this->observations) {
                        foreach ($this->observations as $obs) {
                            $status = $obs->isSuccess() ? 'OK' : 'FAIL';
                            $result = $obs->getResultAsString();
                            $result = strlen($result) > 100 ? substr($result, 0, 97) . '...' : $result;
                            $lines[] = sprintf('  [%s] %s: %s', $status, $obs->getToolName(), $result);
                        }
                    }
                    break;

                case self::TYPE_FINAL:
                    if ($this->answer) {
                        $answer = strlen($this->answer) > $maxContentLength
                            ? substr($this->answer, 0, $maxContentLength) . '...'
                            : $this->answer;
                        $lines[] = '  Answer: ' . $answer;
                    }
                    if ($this->reachedMaxSteps()) {
                        $lines[] = '  (Max steps reached)';
                    }
                    break;
            }
        }

        return implode("\n", $lines);
    }
}

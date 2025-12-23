<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Exceptions\AgentException;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolExecutor;
use AgentPHP\Tools\ToolRegistry;
use AgentPHP\Tools\ToolResult;

/**
 * ReAct (Reasoning + Acting) Loop implementation.
 *
 * This class implements the ReAct pattern where the agent:
 * 1. THINKS about what it needs to do (optionally using a different model)
 * 2. ACTS by calling appropriate tools
 * 3. OBSERVES the results
 * 4. Repeats until it has enough information to answer
 *
 * Supports using a separate provider/model for the thought phase,
 * allowing cost optimization (cheaper model for thinking) or
 * specialized models for different purposes.
 */
class ReActLoop
{
    /** @var ProviderInterface The main LLM provider (for actions) */
    private ProviderInterface $provider;

    /** @var ProviderInterface|null Dedicated provider for thought phase */
    private ?ProviderInterface $thoughtProvider = null;

    /** @var ToolRegistry The tool registry */
    private ToolRegistry $tools;

    /** @var ToolExecutor The tool executor */
    private ToolExecutor $toolExecutor;

    /** @var MemoryInterface The conversation memory */
    private MemoryInterface $memory;

    /** @var Pipeline The middleware pipeline */
    private Pipeline $pipeline;

    /** @var AgentConfig The agent configuration */
    private AgentConfig $config;

    /** @var array<string, callable[]> Event callbacks */
    private array $callbacks = [];

    /** @var ReActStep[] The steps taken in this loop */
    private array $steps = [];

    /** @var string|null The original system prompt (before ReAct injection) */
    private ?string $originalSystemPrompt = null;

    /** @var float|null Loop start time */
    private ?float $loopStartTime = null;

    /** @var float|null Current step start time */
    private ?float $stepStartTime = null;

    /** @var Response|null Last response (for token usage) */
    private ?Response $lastResponse = null;

    /** Default ReAct system prompt template */
    private const REACT_PROMPT = <<<'PROMPT'
You are an AI agent that follows the ReAct (Reasoning + Acting) pattern.

For each step, you should:
1. THINK: Reason about the current situation and what information you need
2. ACT: Decide which tool to use (if any) to gather information
3. OBSERVE: Analyze the results from the tool

When you have enough information to answer the user's question, respond with your final answer WITHOUT calling any tools.

Important guidelines:
- Always explain your reasoning before taking action
- Use tools strategically - only when you need specific information
- If a tool returns an error, think about alternative approaches
- When you have sufficient information, provide a comprehensive final answer
- Do not ask the user for confirmation before using tools - use them directly
PROMPT;

    /**
     * Creates a new ReActLoop instance.
     *
     * @param ProviderInterface $provider The LLM provider
     * @param ToolRegistry $tools The tool registry
     * @param ToolExecutor $toolExecutor The tool executor
     * @param MemoryInterface $memory The memory backend
     * @param Pipeline $pipeline The middleware pipeline
     * @param AgentConfig $config The configuration
     */
    public function __construct(
        ProviderInterface $provider,
        ToolRegistry $tools,
        ToolExecutor $toolExecutor,
        MemoryInterface $memory,
        Pipeline $pipeline,
        AgentConfig $config
    ) {
        $this->provider = $provider;
        $this->tools = $tools;
        $this->toolExecutor = $toolExecutor;
        $this->memory = $memory;
        $this->pipeline = $pipeline;
        $this->config = $config;

        // Set up thought provider if configured
        $this->thoughtProvider = $config->getThoughtProvider();
    }

    /**
     * Sets a dedicated provider for the thought/reasoning phase.
     *
     * @param ProviderInterface $provider The thought provider
     */
    public function setThoughtProvider(ProviderInterface $provider): self
    {
        $this->thoughtProvider = $provider;

        return $this;
    }

    /**
     * Gets the thought provider (or main provider if not set).
     */
    public function getThoughtProvider(): ProviderInterface
    {
        return $this->thoughtProvider ?? $this->provider;
    }

    /**
     * Checks if a separate thought provider is configured.
     */
    public function hasThoughtProvider(): bool
    {
        return $this->thoughtProvider !== null ||
               $this->config->getThoughtModel() !== null;
    }

    /**
     * Executes the ReAct loop.
     *
     * @param string $input The user input
     * @param array $options Additional options
     *
     * @throws AgentException If the loop fails
     *
     * @return Response The final response
     */
    public function execute(string $input, array $options = []): Response
    {
        $this->steps = [];
        $this->loopStartTime = microtime(true);
        $this->lastResponse = null;
        $step = 0;
        $maxSteps = $this->config->getMaxReasoningSteps();

        // Fire loop start callback
        $this->fireCallback('on_loop_start', $input, $maxSteps);

        // Inject ReAct system prompt
        $this->injectReActSystemPrompt();

        // Add user message
        $userMessage = Message::user($input);
        $this->memory->add($userMessage);

        try {
            while ($step < $maxSteps) {
                $step++;
                $this->stepStartTime = microtime(true);

                // Fire step start callback
                $this->fireCallback('on_step_start', $step);

                // Execute provider call
                $response = $this->executeProviderCall($options);
                $this->lastResponse = $response;

                // Check if agent decided to stop (no tool calls)
                if (!$response->hasToolCalls()) {
                    // This is the final answer
                    $finalStep = ReActStep::final(
                        $step,
                        $response->getContent() ?? '',
                        null,
                        false
                    );

                    // Add timing and token info
                    $finalStep = $this->enrichStepWithMetrics($finalStep, $response);

                    $this->steps[] = $finalStep;
                    $this->fireCallback('on_final', $finalStep, $response);
                    $this->fireCallback('on_step_complete', $finalStep, $response);
                    $this->fireCallback('on_loop_end', $this->steps, $response);

                    return $response;
                }

                // Create action step with thought (the content before tool calls)
                $thought = $response->getContent();
                $actionStep = ReActStep::action($step, $response->getToolCalls(), $thought);

                // Add timing and token info
                $actionStep = $this->enrichStepWithMetrics($actionStep, $response);

                $this->steps[] = $actionStep;
                $this->fireCallback('on_thought', $step, $thought, $response);
                $this->fireCallback('on_action', $step, $response);
                $this->fireCallback('on_step_complete', $actionStep, $response);

                // Add assistant message with tool calls to memory
                $assistantMessage = Message::assistantWithToolCalls(
                    $response->getContent(),
                    $response->getToolCalls()
                );
                $this->memory->add($assistantMessage);

                // Execute tools (OBSERVE)
                $toolStartTime = microtime(true);
                $toolResults = $this->executeTools($response->getToolCalls());
                $toolEndTime = microtime(true);

                // Create observation step
                $observationStep = ReActStep::observation($step, $toolResults);
                $observationStep->setStartTime($toolStartTime);
                $observationStep->setEndTime($toolEndTime);

                $this->steps[] = $observationStep;
                $this->fireCallback('on_observation', $step, $toolResults);
                $this->fireCallback('on_step_complete', $observationStep, null);

                // Add tool results to memory
                foreach ($toolResults as $result) {
                    $this->memory->add($result->toMessage());
                }
            }

            // Max steps reached - get final answer
            $this->stepStartTime = microtime(true);
            $response = $this->executeProviderCall(array_merge($options, [
                'force_final' => true,
            ]));
            $this->lastResponse = $response;

            $finalStep = ReActStep::final(
                $step,
                $response->getContent() ?? '',
                null,
                true
            );

            // Add timing and token info
            $finalStep = $this->enrichStepWithMetrics($finalStep, $response);

            $this->steps[] = $finalStep;
            $this->fireCallback('on_final', $finalStep, $response);
            $this->fireCallback('on_step_complete', $finalStep, $response);
            $this->fireCallback('on_loop_end', $this->steps, $response);

            return $response;
        } finally {
            // Restore original system prompt
            $this->restoreSystemPrompt();
        }
    }

    /**
     * Enriches a step with timing and token metrics.
     *
     * @param ReActStep $step The step to enrich
     * @param Response|null $response The response with usage info
     *
     * @return ReActStep The enriched step
     */
    private function enrichStepWithMetrics(ReActStep $step, ?Response $response): ReActStep
    {
        // Add timing
        if ($this->stepStartTime !== null) {
            $step->setStartTime($this->stepStartTime);
            $step->setEndTime(microtime(true));
        }

        // Add token usage from response
        if ($response !== null && $response->getUsage() !== null) {
            $usage = $response->getUsage();
            $step->setTokenUsage(
                $usage->getPromptTokens(),
                $usage->getCompletionTokens()
            );
        }

        return $step;
    }

    /**
     * Gets the steps taken in the loop.
     *
     * @return ReActStep[]
     */
    public function getSteps(): array
    {
        return $this->steps;
    }

    /**
     * Gets the last step.
     */
    public function getLastStep(): ?ReActStep
    {
        return $this->steps[count($this->steps) - 1] ?? null;
    }

    /**
     * Gets the number of steps taken.
     */
    public function getStepCount(): int
    {
        return count($this->steps);
    }

    /**
     * Gets the total duration of the loop in seconds.
     */
    public function getTotalDuration(): ?float
    {
        if ($this->loopStartTime === null) {
            return null;
        }

        $lastStep = $this->getLastStep();
        if ($lastStep !== null && $lastStep->getEndTime() !== null) {
            return $lastStep->getEndTime() - $this->loopStartTime;
        }

        return microtime(true) - $this->loopStartTime;
    }

    /**
     * Gets the total tokens used in the loop.
     *
     * @return array{input: int, output: int, total: int}
     */
    public function getTotalTokens(): array
    {
        $input = 0;
        $output = 0;

        foreach ($this->steps as $step) {
            $input += $step->getInputTokens() ?? 0;
            $output += $step->getOutputTokens() ?? 0;
        }

        return [
            'input' => $input,
            'output' => $output,
            'total' => $input + $output,
        ];
    }

    /**
     * Gets the loop start time.
     */
    public function getLoopStartTime(): ?float
    {
        return $this->loopStartTime;
    }

    /**
     * Gets loop statistics.
     *
     * @return array Statistics about the loop execution
     */
    public function getStatistics(): array
    {
        $tokens = $this->getTotalTokens();
        $duration = $this->getTotalDuration();

        $stepsByType = [
            'thought' => 0,
            'action' => 0,
            'observation' => 0,
            'final' => 0,
        ];

        $toolCalls = 0;

        foreach ($this->steps as $step) {
            $type = $step->getType();
            if (isset($stepsByType[$type])) {
                $stepsByType[$type]++;
            }

            if ($step->getActions() !== null) {
                $toolCalls += count($step->getActions());
            }
        }

        return [
            'total_steps' => count($this->steps),
            'steps_by_type' => $stepsByType,
            'total_tool_calls' => $toolCalls,
            'total_duration_ms' => $duration !== null ? round($duration * 1000, 2) : null,
            'tokens' => $tokens,
            'reached_max_steps' => $this->getLastStep()?->reachedMaxSteps() ?? false,
        ];
    }

    /**
     * Registers an event callback.
     *
     * Supported events:
     * - on_loop_start: (string $input, int $maxSteps) - Called when loop starts
     * - on_loop_end: (ReActStep[] $steps, Response $response) - Called when loop ends
     * - on_step_start: (int $step) - Called at the start of each step
     * - on_step_complete: (ReActStep $step, ?Response $response) - Called when a step completes
     * - on_thought: (int $step, ?string $thought, ?Response $response) - When agent generates thought
     * - on_action: (int $step, Response $response) - When agent decides to use tools
     * - on_observation: (int $step, ToolResult[] $results) - When tool results are received
     * - on_final: (ReActStep $finalStep, ?Response $response) - When final answer is produced
     * - on_provider_used: (string $phase, ProviderInterface $provider) - When a provider is used (for tracing)
     *
     * @param string $event The event name
     * @param callable $callback The callback
     */
    public function on(string $event, callable $callback): self
    {
        if (!isset($this->callbacks[$event])) {
            $this->callbacks[$event] = [];
        }

        $this->callbacks[$event][] = $callback;

        return $this;
    }

    /**
     * Injects the ReAct system prompt.
     */
    private function injectReActSystemPrompt(): void
    {
        if (!($this->memory instanceof ConversationMemory)) {
            return;
        }

        // Store original prompt
        $this->originalSystemPrompt = $this->config->getSystemPrompt();

        // Get custom thought prompt or use default
        $reactPrompt = $this->config->getThoughtPrompt() ?? self::REACT_PROMPT;

        // Combine with existing system prompt
        $existingPrompt = $this->originalSystemPrompt ?? '';
        $combinedPrompt = trim($existingPrompt . "\n\n" . $reactPrompt);

        // Set combined prompt
        $this->memory->setSystemMessage($combinedPrompt);
    }

    /**
     * Restores the original system prompt.
     */
    private function restoreSystemPrompt(): void
    {
        if (!($this->memory instanceof ConversationMemory)) {
            return;
        }

        if ($this->originalSystemPrompt !== null) {
            $this->memory->setSystemMessage($this->originalSystemPrompt);
        }
    }

    /**
     * Executes the provider call.
     *
     * This method now supports using a different provider/model for the
     * thought phase vs the action phase. When a thought provider or model
     * is configured, it will be used for reasoning steps.
     *
     * @param array $options Additional options
     * @param bool $isThoughtPhase Whether this is a thought/reasoning call
     */
    private function executeProviderCall(array $options, bool $isThoughtPhase = false): Response
    {
        // Determine which provider to use
        $provider = $this->provider;
        $chatOptions = $this->config->toChatOptions();

        // Use thought-specific configuration if available and in thought phase
        if ($isThoughtPhase && $this->hasThoughtProvider()) {
            // Use dedicated thought provider if set
            if ($this->thoughtProvider !== null) {
                $provider = $this->thoughtProvider;
            }

            // Use thought-specific chat options
            $chatOptions = $this->config->toThoughtChatOptions();
        }

        // Merge with additional options
        $chatOptions = array_merge($chatOptions, $options);

        // Add tool definitions if tools are registered (only for action provider)
        if (!$isThoughtPhase && !$this->tools->isEmpty() && $provider->supportsTools()) {
            $chatOptions['tools'] = $this->getToolDefinitions($provider);
        }

        // Create request
        $request = Request::chat($this->memory->getMessages(), $chatOptions);

        // If pipeline has middlewares, process through pipeline
        if (!$this->pipeline->isEmpty()) {
            return $this->pipeline->handle($request, function (Request $req) use ($provider) {
                return $provider->chat(
                    $req->getMessages(),
                    $req->getOptions()
                );
            });
        }

        // Direct provider call
        return $provider->chat(
            $request->getMessages(),
            $request->getOptions()
        );
    }

    /**
     * Executes a thought-only call (no tools).
     *
     * Uses the thought provider/model if configured, otherwise falls back
     * to the main provider.
     *
     * @param array $options Additional options
     */
    private function executeThoughtCall(array $options = []): Response
    {
        return $this->executeProviderCall($options, true);
    }

    /**
     * Executes an action call (with tools).
     *
     * Always uses the main provider.
     *
     * @param array $options Additional options
     */
    private function executeActionCall(array $options = []): Response
    {
        return $this->executeProviderCall($options, false);
    }

    /**
     * Executes tool calls.
     *
     * @param ToolCall[] $toolCalls The tool calls to execute
     *
     * @return ToolResult[]
     */
    private function executeTools(array $toolCalls): array
    {
        $results = [];

        foreach ($toolCalls as $toolCall) {
            $result = $this->toolExecutor->execute($toolCall);
            $results[] = $result;
        }

        return $results;
    }

    /**
     * Gets tool definitions for the provider.
     *
     * @param ProviderInterface|null $provider The provider to get definitions for
     */
    private function getToolDefinitions(?ProviderInterface $provider = null): array
    {
        $provider = $provider ?? $this->provider;

        $format = match ($provider->getName()) {
            'anthropic' => 'anthropic',
            'google' => 'google',
            default => 'openai',
        };

        return $this->tools->toDefinitions($format);
    }

    /**
     * Fires event callbacks.
     *
     * @param string $event The event name
     * @param mixed ...$args The arguments
     */
    private function fireCallback(string $event, ...$args): void
    {
        if (!isset($this->callbacks[$event])) {
            return;
        }

        foreach ($this->callbacks[$event] as $callback) {
            $callback(...$args);
        }
    }
}

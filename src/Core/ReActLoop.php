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
 * 1. THINKS about what it needs to do
 * 2. ACTS by calling appropriate tools
 * 3. OBSERVES the results
 * 4. Repeats until it has enough information to answer
 */
class ReActLoop
{
    /** @var ProviderInterface The LLM provider */
    private ProviderInterface $provider;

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
        $step = 0;
        $maxSteps = $this->config->getMaxReasoningSteps();

        // Inject ReAct system prompt
        $this->injectReActSystemPrompt();

        // Add user message
        $userMessage = Message::user($input);
        $this->memory->add($userMessage);

        try {
            while ($step < $maxSteps) {
                $step++;

                // Execute provider call
                $response = $this->executeProviderCall($options);

                // Check if agent decided to stop (no tool calls)
                if (!$response->hasToolCalls()) {
                    // This is the final answer
                    $finalStep = ReActStep::final(
                        $step,
                        $response->getContent() ?? '',
                        null,
                        false
                    );
                    $this->steps[] = $finalStep;
                    $this->fireCallback('on_final', $finalStep);

                    return $response;
                }

                // Create action step with thought (the content before tool calls)
                $thought = $response->getContent();
                $actionStep = ReActStep::action($step, $response->getToolCalls(), $thought);
                $this->steps[] = $actionStep;
                $this->fireCallback('on_thought', $step, $thought);
                $this->fireCallback('on_action', $step, $response);

                // Add assistant message with tool calls to memory
                $assistantMessage = Message::assistantWithToolCalls(
                    $response->getContent(),
                    $response->getToolCalls()
                );
                $this->memory->add($assistantMessage);

                // Execute tools (OBSERVE)
                $toolResults = $this->executeTools($response->getToolCalls());

                // Create observation step
                $observationStep = ReActStep::observation($step, $toolResults);
                $this->steps[] = $observationStep;
                $this->fireCallback('on_observation', $step, $toolResults);

                // Add tool results to memory
                foreach ($toolResults as $result) {
                    $this->memory->add($result->toMessage());
                }
            }

            // Max steps reached - get final answer
            $response = $this->executeProviderCall(array_merge($options, [
                'force_final' => true,
            ]));

            $finalStep = ReActStep::final(
                $step,
                $response->getContent() ?? '',
                null,
                true
            );
            $this->steps[] = $finalStep;
            $this->fireCallback('on_final', $finalStep);

            return $response;
        } finally {
            // Restore original system prompt
            $this->restoreSystemPrompt();
        }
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
     * Registers an event callback.
     *
     * Supported events:
     * - on_thought: (int $step, ?string $thought)
     * - on_action: (int $step, Response $response)
     * - on_observation: (int $step, ToolResult[] $results)
     * - on_final: (ReActStep $finalStep)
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
     * @param array $options Additional options
     */
    private function executeProviderCall(array $options): Response
    {
        // Merge options
        $chatOptions = array_merge(
            $this->config->toChatOptions(),
            $options
        );

        // Add tool definitions if tools are registered
        if (!$this->tools->isEmpty() && $this->provider->supportsTools()) {
            $chatOptions['tools'] = $this->getToolDefinitions();
        }

        // Create request
        $request = Request::chat($this->memory->getMessages(), $chatOptions);

        // If pipeline has middlewares, process through pipeline
        if (!$this->pipeline->isEmpty()) {
            return $this->pipeline->handle($request, function (Request $req) {
                return $this->provider->chat(
                    $req->getMessages(),
                    $req->getOptions()
                );
            });
        }

        // Direct provider call
        return $this->provider->chat(
            $request->getMessages(),
            $request->getOptions()
        );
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
     */
    private function getToolDefinitions(): array
    {
        $format = match ($this->provider->getName()) {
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

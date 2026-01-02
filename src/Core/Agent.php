<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Debug\VerboseLogger;
use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolExecutor;
use AgentPHP\Tools\ToolRegistry;
use AgentPHP\Tools\ToolResult;
use AgentPHP\Tracing\AgentTracer;
use Throwable;

/**
 * Main agent orchestrator.
 *
 * The Agent class is the central coordinator that brings together all
 * components: provider, tools, memory, middleware, and human-in-the-loop.
 */
class Agent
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

    /** @var Conversation The current conversation */
    private Conversation $conversation;

    /** @var AgentConfig The agent configuration */
    private AgentConfig $config;

    /** @var HumanLoopInterface|null Human approval handler */
    private ?HumanLoopInterface $humanLoop = null;

    /** @var ReActLoop|null The ReAct loop handler */
    private ?ReActLoop $reactLoop = null;

    /** @var VerboseLogger|null The verbose logger */
    private ?VerboseLogger $verboseLogger = null;

    /** @var AgentTracer|null The agent tracer for distributed tracing */
    private ?AgentTracer $agentTracer = null;

    /** @var array Event callbacks */
    private array $callbacks = [
        'before_chat' => [],
        'after_chat' => [],
        'before_tool' => [],
        'after_tool' => [],
        'on_error' => [],
        'on_iteration' => [],
        // ReAct mode callbacks
        'on_thought' => [],
        'on_action' => [],
        'on_observation' => [],
        'on_final' => [],
        'on_loop_start' => [],
        'on_loop_end' => [],
        'on_step_start' => [],
        'on_step_complete' => [],
    ];

    /**
     * Creates a new Agent instance.
     *
     * @param ProviderInterface $provider The LLM provider
     * @param ToolRegistry|null $tools The tool registry
     * @param MemoryInterface|null $memory The memory backend
     * @param Pipeline|null $pipeline The middleware pipeline
     * @param AgentConfig|null $config The configuration
     * @param HumanLoopInterface|null $humanLoop The approval handler
     */
    public function __construct(
        ProviderInterface $provider,
        ?ToolRegistry $tools = null,
        ?MemoryInterface $memory = null,
        ?Pipeline $pipeline = null,
        ?AgentConfig $config = null,
        ?HumanLoopInterface $humanLoop = null
    ) {
        $this->provider = $provider;
        $this->tools = $tools ?? new ToolRegistry();
        $this->memory = $memory ?? new ConversationMemory();
        $this->pipeline = $pipeline ?? new Pipeline();
        $this->config = $config ?? new AgentConfig();
        $this->humanLoop = $humanLoop;

        // Initialize tool executor
        $this->toolExecutor = new ToolExecutor($this->tools, null, $this->humanLoop);
        $this->toolExecutor->setValidateArguments($this->config->shouldValidateToolArguments());
        $this->toolExecutor->setSkipApproval($this->config->shouldSkipApproval());

        // Initialize conversation
        $this->conversation = new Conversation($this->memory);
        $this->conversation->setAgentName($this->config->getName());

        // Set system prompt if configured
        if ($this->config->getSystemPrompt() !== null && $this->memory instanceof ConversationMemory) {
            $this->memory->setSystemMessage($this->config->getSystemPrompt());
        }

        // Initialize ReAct loop if enabled
        if ($this->config->isReActEnabled()) {
            $this->initReActLoop();
        }

        // Initialize verbose logger if enabled
        if ($this->config->isVerbose()) {
            $this->initVerboseLogger();
        }

        // Initialize tracing if enabled
        if ($this->config->isTracingEnabled()) {
            $this->initTracing();
        }
    }

    /**
     * Initializes the verbose logger and hooks.
     */
    private function initVerboseLogger(): void
    {
        $this->verboseLogger = new VerboseLogger($this->config->getVerboseLevel());

        // Hook verbose logging into callbacks
        $this->on('before_chat', function (string $input, array $options) {
            $this->verboseLogger->logChatStart($input, $options);
        });

        $this->on('after_chat', function (string $input, Response $response) {
            $this->verboseLogger->logChatEnd($response);
        });

        $this->on('before_tool', function (ToolCall $toolCall) {
            $this->verboseLogger->logToolCall($toolCall);
        });

        $this->on('after_tool', function (ToolCall $toolCall, ToolResult $result) {
            $this->verboseLogger->logToolResult($result);
        });

        $this->on('on_error', function (Throwable $error) {
            $this->verboseLogger->logError($error);
        });

        $this->on('on_iteration', function (int $iteration) {
            $this->verboseLogger->logIteration($iteration);
        });

        // ReAct mode callbacks
        $this->on('on_thought', function (int $step, ?string $thought) {
            $this->verboseLogger->logThought($step, $thought);
        });

        $this->on('on_action', function (int $step, Response $response) {
            $this->verboseLogger->logAction($step, $response);
        });

        $this->on('on_observation', function (int $step, array $results) {
            $this->verboseLogger->logObservation($step, $results);
        });

        $this->on('on_final', function (ReActStep $finalStep) {
            $this->verboseLogger->logFinalAnswer($finalStep);
        });
    }

    /**
     * Initializes the distributed tracing system.
     *
     * Automatically attaches an AgentTracer to capture all agent operations
     * including chat messages, LLM calls, tool executions, and ReAct steps.
     */
    private function initTracing(): void
    {
        $this->agentTracer = AgentTracer::attach($this);
    }

    /**
     * Initializes the ReAct loop.
     */
    private function initReActLoop(): void
    {
        $this->reactLoop = new ReActLoop(
            $this->provider,
            $this->tools,
            $this->toolExecutor,
            $this->memory,
            $this->pipeline,
            $this->config
        );

        // Forward ReAct callbacks to agent callbacks
        $this->reactLoop->on('on_loop_start', function (string $input, int $maxSteps) {
            $this->fireCallback('on_loop_start', $input, $maxSteps);
        });

        $this->reactLoop->on('on_loop_end', function (array $steps, Response $response) {
            $this->fireCallback('on_loop_end', $steps, $response);
        });

        $this->reactLoop->on('on_step_start', function (int $step) {
            $this->fireCallback('on_step_start', $step);
        });

        $this->reactLoop->on('on_step_complete', function (ReActStep $step, ?Response $response) {
            $this->fireCallback('on_step_complete', $step, $response);
        });

        $this->reactLoop->on('on_thought', function (int $step, ?string $thought, ?Response $response = null) {
            $this->fireCallback('on_thought', $step, $thought, $response);
        });

        $this->reactLoop->on('on_action', function (int $step, Response $response) {
            $this->fireCallback('on_action', $step, $response);
        });

        $this->reactLoop->on('on_observation', function (int $step, array $results) {
            $this->fireCallback('on_observation', $step, $results);
        });

        $this->reactLoop->on('on_final', function (ReActStep $finalStep, ?Response $response = null) {
            $this->fireCallback('on_final', $finalStep, $response);
        });
    }

    /**
     * Sends a message and gets a response.
     *
     * @param string $input The user input
     * @param array $options Additional options
     *
     * @throws AgentException If chat fails
     *
     * @return Response The final response
     */
    public function chat(string $input, array $options = []): Response
    {
        $this->fireCallback('before_chat', $input, $options);

        try {
            // Use ReAct loop if enabled
            if ($this->config->isReActEnabled() && $this->reactLoop !== null) {
                $response = $this->reactLoop->execute($input, $options);

                // Add final response to memory
                $this->memory->add($response->getMessage());

                $this->fireCallback('after_chat', $input, $response);

                return $response;
            }

            // Standard flow: Add user message
            $userMessage = Message::user($input);
            $this->memory->add($userMessage);

            // Get response from provider (with tool loop)
            $response = $this->executeWithToolLoop($options);

            // Add final response to memory
            $this->memory->add($response->getMessage());

            $this->fireCallback('after_chat', $input, $response);

            return $response;
        } catch (Throwable $e) {
            $this->fireCallback('on_error', $e);

            if ($this->config->shouldThrowOnError()) {
                throw $e instanceof AgentException
                    ? $e
                    : new AgentException('Chat failed: ' . $e->getMessage(), 0, $e);
            }

            return Response::text('An error occurred: ' . $e->getMessage());
        }
    }

    /**
     * Sends a message and gets a streaming response.
     *
     * @param string $input The user input
     * @param array $options Additional options
     *
     * @throws ProviderException If streaming is not supported
     *
     * @return StreamInterface The stream handler
     */
    public function chatStream(string $input, array $options = []): StreamInterface
    {
        // Add user message
        $userMessage = Message::user($input);
        $this->memory->add($userMessage);
        $this->conversation->addMessage($userMessage);

        // Merge options
        $chatOptions = array_merge(
            $this->config->toChatOptions(),
            $options,
            ['tools' => $this->getToolDefinitions()]
        );

        return $this->provider->chatStream(
            $this->memory->getMessages(),
            $chatOptions
        );
    }

    /**
     * Resets the conversation.
     *
     * @param bool $clearMemory Whether to clear memory
     */
    public function reset(bool $clearMemory = true): self
    {
        if ($clearMemory) {
            $this->memory->clear();

            // Restore system prompt if configured
            if ($this->config->getSystemPrompt() !== null && $this->memory instanceof ConversationMemory) {
                $this->memory->setSystemMessage($this->config->getSystemPrompt());
            }
        }

        $this->conversation = new Conversation($this->memory);
        $this->conversation->setAgentName($this->config->getName());

        return $this;
    }

    /**
     * Gets the provider.
     */
    public function getProvider(): ProviderInterface
    {
        return $this->provider;
    }

    /**
     * Gets the tool registry.
     */
    public function getTools(): ToolRegistry
    {
        return $this->tools;
    }

    /**
     * Gets the tool executor.
     */
    public function getToolExecutor(): ToolExecutor
    {
        return $this->toolExecutor;
    }

    /**
     * Gets the memory.
     */
    public function getMemory(): MemoryInterface
    {
        return $this->memory;
    }

    /**
     * Gets the pipeline.
     */
    public function getPipeline(): Pipeline
    {
        return $this->pipeline;
    }

    /**
     * Gets the conversation.
     */
    public function getConversation(): Conversation
    {
        return $this->conversation;
    }

    /**
     * Gets the configuration.
     */
    public function getConfig(): AgentConfig
    {
        return $this->config;
    }

    /**
     * Gets the human loop handler.
     */
    public function getHumanLoop(): ?HumanLoopInterface
    {
        return $this->humanLoop;
    }

    /**
     * Gets the ReAct loop handler.
     */
    public function getReActLoop(): ?ReActLoop
    {
        return $this->reactLoop;
    }

    /**
     * Gets the ReAct steps from the last execution.
     *
     * @return ReActStep[]
     */
    public function getReActSteps(): array
    {
        return $this->reactLoop !== null ? $this->reactLoop->getSteps() : [];
    }

    /**
     * Checks if ReAct mode is enabled.
     */
    public function isReActEnabled(): bool
    {
        return $this->config->isReActEnabled();
    }

    /**
     * Checks if verbose mode is enabled.
     */
    public function isVerbose(): bool
    {
        return $this->config->isVerbose();
    }

    /**
     * Gets the verbose logger.
     */
    public function getVerboseLogger(): ?VerboseLogger
    {
        return $this->verboseLogger;
    }

    /**
     * Checks if tracing is enabled.
     */
    public function isTracingEnabled(): bool
    {
        return $this->config->isTracingEnabled();
    }

    /**
     * Gets the agent tracer.
     */
    public function getAgentTracer(): ?AgentTracer
    {
        return $this->agentTracer;
    }

    /**
     * Sets a custom verbose logger.
     *
     * @param VerboseLogger|null $logger The verbose logger
     */
    public function setVerboseLogger(?VerboseLogger $logger): self
    {
        $this->verboseLogger = $logger;

        return $this;
    }

    /**
     * Sets the human loop handler.
     *
     * @param HumanLoopInterface|null $handler The handler
     */
    public function setHumanLoop(?HumanLoopInterface $handler): self
    {
        $this->humanLoop = $handler;
        $this->toolExecutor->setHumanLoop($handler);

        return $this;
    }

    /**
     * Adds a middleware to the pipeline.
     *
     * @param MiddlewareInterface $middleware The middleware
     */
    public function addMiddleware(MiddlewareInterface $middleware): self
    {
        $this->pipeline->pipe($middleware);

        return $this;
    }

    /**
     * Adds a tool to the registry.
     *
     * @param \AgentPHP\Contracts\ToolInterface $tool The tool
     */
    public function addTool(\AgentPHP\Contracts\ToolInterface $tool): self
    {
        $this->tools->register($tool);

        return $this;
    }

    /**
     * Adds multiple tools to the registry.
     *
     * @param \AgentPHP\Contracts\ToolInterface[] $tools The tools
     */
    public function addTools(array $tools): self
    {
        foreach ($tools as $tool) {
            $this->tools->register($tool);
        }

        return $this;
    }

    /**
     * Sets the system prompt.
     *
     * @param string $prompt The system prompt
     */
    public function setSystemPrompt(string $prompt): self
    {
        $this->config->setSystemPrompt($prompt);

        if ($this->memory instanceof ConversationMemory) {
            $this->memory->setSystemMessage($prompt);
        }

        return $this;
    }

    /**
     * Gets the system prompt.
     */
    public function getSystemPrompt(): ?string
    {
        return $this->config->getSystemPrompt();
    }

    /**
     * Registers an event callback.
     *
     * @param string $event The event name
     * @param callable $callback The callback
     */
    public function on(string $event, callable $callback): self
    {
        if (isset($this->callbacks[$event])) {
            $this->callbacks[$event][] = $callback;
        }

        return $this;
    }

    /**
     * Registers a before_chat callback.
     *
     * @param callable $callback The callback
     */
    public function beforeChat(callable $callback): self
    {
        return $this->on('before_chat', $callback);
    }

    /**
     * Registers an after_chat callback.
     *
     * @param callable $callback The callback
     */
    public function afterChat(callable $callback): self
    {
        return $this->on('after_chat', $callback);
    }

    /**
     * Registers a before_tool callback.
     *
     * @param callable $callback The callback
     */
    public function beforeTool(callable $callback): self
    {
        return $this->on('before_tool', $callback);
    }

    /**
     * Registers an after_tool callback.
     *
     * @param callable $callback The callback
     */
    public function afterTool(callable $callback): self
    {
        return $this->on('after_tool', $callback);
    }

    /**
     * Registers an on_error callback.
     *
     * @param callable $callback The callback
     */
    public function onError(callable $callback): self
    {
        return $this->on('on_error', $callback);
    }

    /**
     * Registers an on_thought callback (ReAct mode).
     *
     * Called when the agent generates a thought/reasoning step.
     *
     * @param callable $callback The callback (int $step, ?string $thought)
     */
    public function onThought(callable $callback): self
    {
        return $this->on('on_thought', $callback);
    }

    /**
     * Registers an on_action callback (ReAct mode).
     *
     * Called when the agent decides to take an action (call tools).
     *
     * @param callable $callback The callback (int $step, Response $response)
     */
    public function onAction(callable $callback): self
    {
        return $this->on('on_action', $callback);
    }

    /**
     * Registers an on_observation callback (ReAct mode).
     *
     * Called when the agent receives results from tool executions.
     *
     * @param callable $callback The callback (int $step, ToolResult[] $results)
     */
    public function onObservation(callable $callback): self
    {
        return $this->on('on_observation', $callback);
    }

    /**
     * Registers an on_final callback (ReAct mode).
     *
     * Called when the agent produces its final answer.
     *
     * @param callable $callback The callback (ReActStep $finalStep, ?Response $response)
     */
    public function onFinal(callable $callback): self
    {
        return $this->on('on_final', $callback);
    }

    /**
     * Registers an on_loop_start callback (ReAct mode).
     *
     * Called when the ReAct loop starts.
     *
     * @param callable $callback The callback (string $input, int $maxSteps)
     */
    public function onLoopStart(callable $callback): self
    {
        return $this->on('on_loop_start', $callback);
    }

    /**
     * Registers an on_loop_end callback (ReAct mode).
     *
     * Called when the ReAct loop ends.
     *
     * @param callable $callback The callback (ReActStep[] $steps, Response $response)
     */
    public function onLoopEnd(callable $callback): self
    {
        return $this->on('on_loop_end', $callback);
    }

    /**
     * Registers an on_step_start callback (ReAct mode).
     *
     * Called at the beginning of each reasoning step.
     *
     * @param callable $callback The callback (int $step)
     */
    public function onStepStart(callable $callback): self
    {
        return $this->on('on_step_start', $callback);
    }

    /**
     * Registers an on_step_complete callback (ReAct mode).
     *
     * Called when each step completes with full step details.
     *
     * @param callable $callback The callback (ReActStep $step, ?Response $response)
     */
    public function onStepComplete(callable $callback): self
    {
        return $this->on('on_step_complete', $callback);
    }

    /**
     * Gets ReAct loop statistics from the last execution.
     *
     * @return array|null Statistics or null if ReAct mode is not enabled
     */
    public function getReActStatistics(): ?array
    {
        return $this->reactLoop?->getStatistics();
    }

    /**
     * Executes a single tool by name.
     *
     * @param string $toolName The tool name
     * @param array $arguments The arguments
     */
    public function executeTool(string $toolName, array $arguments = []): ToolResult
    {
        return $this->toolExecutor->executeByName($toolName, $arguments);
    }

    /**
     * Gets conversation history.
     *
     * @return Message[]
     */
    public function getHistory(): array
    {
        return $this->memory->getMessages();
    }

    /**
     * Gets the last response.
     */
    public function getLastResponse(): ?Message
    {
        return $this->conversation->getLastAssistantMessage();
    }

    /**
     * Exports the agent configuration for dashboard visualization and code generation.
     *
     * Returns a complete representation of the agent that can be used to:
     * - Visualize agent configuration in a dashboard
     * - Generate code to recreate the agent
     * - Compare agent configurations
     *
     * @return array Complete exportable configuration
     */
    public function toExportableConfig(): array
    {
        return [
            'name' => $this->config->getName(),
            'provider' => [
                'type' => $this->provider->getName(),
                'model' => $this->provider->getModel(),
            ],
            'config' => $this->config->toArray(),
            'tools' => array_map(function ($tool) {
                return [
                    'name' => $tool->getName(),
                    'description' => $tool->getDescription(),
                    'parameters' => $tool->getParameters(),
                    'requires_approval' => $tool->requiresApproval(),
                ];
            }, $this->tools->all()),
            'middlewares' => array_map(function (object $middleware) {
                $config = [];
                if (method_exists($middleware, 'toArray')) {
                    $config = $middleware->toArray();
                }

                return [
                    'class' => get_class($middleware),
                    'type' => $this->getMiddlewareType($middleware),
                    'config' => $config,
                ];
            }, $this->pipeline->getMiddlewares()),
            'memory' => [
                'type' => get_class($this->memory),
                'short_type' => $this->getMemoryType(),
                'max_tokens' => $this->config->getMaxContextTokens(),
            ],
            'react' => [
                'enabled' => $this->config->isReActEnabled(),
                'max_steps' => $this->config->getMaxReasoningSteps(),
                'require_thought' => $this->config->shouldRequireThought(),
                'thought_prompt' => $this->config->getThoughtPrompt(),
                'has_thought_provider' => $this->config->hasThoughtConfiguration(),
            ],
            'tracing' => [
                'enabled' => $this->config->isTracingEnabled(),
            ],
            'verbose' => [
                'enabled' => $this->config->isVerbose(),
                'level' => $this->config->getVerboseLevel(),
            ],
        ];
    }

    /**
     * Gets the middleware type name.
     */
    private function getMiddlewareType(object $middleware): string
    {
        $class = get_class($middleware);
        $parts = explode('\\', $class);
        $name = end($parts);

        // Remove 'Middleware' suffix if present
        if (str_ends_with($name, 'Middleware')) {
            $name = substr($name, 0, -10);
        }

        return strtolower($name);
    }

    /**
     * Gets the memory type name.
     */
    private function getMemoryType(): string
    {
        $class = get_class($this->memory);
        $parts = explode('\\', $class);
        $name = end($parts);

        // Remove 'Memory' suffix if present
        if (str_ends_with($name, 'Memory')) {
            $name = substr($name, 0, -6);
        }

        return strtolower($name);
    }

    /**
     * Creates a fork of this agent with a new conversation.
     */
    public function fork(): self
    {
        $fork = new self(
            $this->provider,
            $this->tools,
            new ConversationMemory(),
            $this->pipeline->copy(),
            clone $this->config,
            $this->humanLoop
        );

        // Copy callbacks
        $fork->callbacks = $this->callbacks;

        return $fork;
    }

    /**
     * Checks if the agent has tools.
     */
    public function hasTools(): bool
    {
        return !$this->tools->isEmpty();
    }

    /**
     * Gets the agent name.
     */
    public function getName(): ?string
    {
        return $this->config->getName();
    }

    /**
     * Executes the chat with tool loop.
     *
     * @param array $options Additional options
     *
     * @return Response The final response
     */
    private function executeWithToolLoop(array $options): Response
    {
        $iterations = 0;
        $maxIterations = $this->config->getMaxIterations();

        while ($iterations < $maxIterations) {
            ++$iterations;
            $this->fireCallback('on_iteration', $iterations);

            // Execute provider call through pipeline
            $response = $this->executeProviderCall($options);

            // If no tool calls or auto-execute disabled, return response
            if (!$response->hasToolCalls() || !$this->config->shouldAutoExecuteTools()) {
                return $response;
            }

            // Execute tools
            $toolCalls = $response->getToolCalls();
            $toolResults = $this->executeTools($toolCalls);

            // Add assistant message with tool calls (required by OpenAI)
            $assistantMessage = Message::assistantWithToolCalls(
                $response->getContent(),
                $toolCalls
            );
            $this->memory->add($assistantMessage);

            // Add tool results as messages
            foreach ($toolResults as $result) {
                $toolMessage = $result->toMessage();
                $this->memory->add($toolMessage);
            }
        }

        // Max iterations reached
        throw new AgentException(
            sprintf('Maximum iterations (%d) reached without completion', $maxIterations)
        );
    }

    /**
     * Executes the provider call through the pipeline.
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
        $messages = $request->getMessages();

        // Log API call if verbose mode is enabled
        if ($this->verboseLogger !== null) {
            $this->verboseLogger->logApiCall(
                $this->provider->getName(),
                $this->provider->getModel(),
                $messages
            );
        }

        $startTime = microtime(true);
        $success = true;

        try {
            // If pipeline has middlewares, process through pipeline
            if (!$this->pipeline->isEmpty()) {
                $response = $this->pipeline->handle($request, function (Request $req) {
                    return $this->provider->chat(
                        $req->getMessages(),
                        $req->getOptions()
                    );
                });
            } else {
                // Direct provider call
                $response = $this->provider->chat(
                    $request->getMessages(),
                    $request->getOptions()
                );
            }

            return $response;
        } catch (Throwable $e) {
            $success = false;

            throw $e;
        } finally {
            // Log API result if verbose mode is enabled
            if ($this->verboseLogger !== null) {
                $duration = microtime(true) - $startTime;
                $this->verboseLogger->logApiResult($success, $duration);
            }
        }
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
            $this->fireCallback('before_tool', $toolCall);

            $result = $this->toolExecutor->execute($toolCall);

            $this->fireCallback('after_tool', $toolCall, $result);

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

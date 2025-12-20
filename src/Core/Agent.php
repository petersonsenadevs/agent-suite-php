<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolExecutor;
use AgentPHP\Tools\ToolRegistry;
use AgentPHP\Tools\ToolResult;

/**
 * Main agent orchestrator.
 *
 * The Agent class is the central coordinator that brings together all
 * components: provider, tools, memory, middleware, and human-in-the-loop.
 *
 * @package AgentPHP\Core
 */
class Agent
{
    /**
     * @var ProviderInterface The LLM provider
     */
    private ProviderInterface $provider;

    /**
     * @var ToolRegistry The tool registry
     */
    private ToolRegistry $tools;

    /**
     * @var ToolExecutor The tool executor
     */
    private ToolExecutor $toolExecutor;

    /**
     * @var MemoryInterface The conversation memory
     */
    private MemoryInterface $memory;

    /**
     * @var Pipeline The middleware pipeline
     */
    private Pipeline $pipeline;

    /**
     * @var Conversation The current conversation
     */
    private Conversation $conversation;

    /**
     * @var AgentConfig The agent configuration
     */
    private AgentConfig $config;

    /**
     * @var HumanLoopInterface|null Human approval handler
     */
    private ?HumanLoopInterface $humanLoop = null;

    /**
     * @var array Event callbacks
     */
    private array $callbacks = [
        'before_chat' => [],
        'after_chat' => [],
        'before_tool' => [],
        'after_tool' => [],
        'on_error' => [],
        'on_iteration' => [],
    ];

    /**
     * Creates a new Agent instance.
     *
     * @param ProviderInterface     $provider   The LLM provider
     * @param ToolRegistry|null     $tools      The tool registry
     * @param MemoryInterface|null  $memory     The memory backend
     * @param Pipeline|null         $pipeline   The middleware pipeline
     * @param AgentConfig|null      $config     The configuration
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
    }

    /**
     * Sends a message and gets a response.
     *
     * @param string $input   The user input
     * @param array  $options Additional options
     *
     * @return Response The final response
     *
     * @throws AgentException If chat fails
     */
    public function chat(string $input, array $options = []): Response
    {
        $this->fireCallback('before_chat', $input, $options);

        try {
            // Add user message (conversation.addMessage adds to memory internally)
            $userMessage = Message::user($input);
            $this->memory->add($userMessage);

            // Get response from provider (with tool loop)
            $response = $this->executeWithToolLoop($options);

            // Add final response to memory
            $this->memory->add($response->getMessage());

            $this->fireCallback('after_chat', $input, $response);

            return $response;
        } catch (\Throwable $e) {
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
     * @param string $input   The user input
     * @param array  $options Additional options
     *
     * @return StreamInterface The stream handler
     *
     * @throws ProviderException If streaming is not supported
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
            $iterations++;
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
     *
     * @return Response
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
            $this->fireCallback('before_tool', $toolCall);

            $result = $this->toolExecutor->execute($toolCall);

            $this->fireCallback('after_tool', $toolCall, $result);

            $results[] = $result;
        }

        return $results;
    }

    /**
     * Gets tool definitions for the provider.
     *
     * @return array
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
     * Resets the conversation.
     *
     * @param bool $clearMemory Whether to clear memory
     *
     * @return self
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
     *
     * @return ProviderInterface
     */
    public function getProvider(): ProviderInterface
    {
        return $this->provider;
    }

    /**
     * Gets the tool registry.
     *
     * @return ToolRegistry
     */
    public function getTools(): ToolRegistry
    {
        return $this->tools;
    }

    /**
     * Gets the tool executor.
     *
     * @return ToolExecutor
     */
    public function getToolExecutor(): ToolExecutor
    {
        return $this->toolExecutor;
    }

    /**
     * Gets the memory.
     *
     * @return MemoryInterface
     */
    public function getMemory(): MemoryInterface
    {
        return $this->memory;
    }

    /**
     * Gets the pipeline.
     *
     * @return Pipeline
     */
    public function getPipeline(): Pipeline
    {
        return $this->pipeline;
    }

    /**
     * Gets the conversation.
     *
     * @return Conversation
     */
    public function getConversation(): Conversation
    {
        return $this->conversation;
    }

    /**
     * Gets the configuration.
     *
     * @return AgentConfig
     */
    public function getConfig(): AgentConfig
    {
        return $this->config;
    }

    /**
     * Gets the human loop handler.
     *
     * @return HumanLoopInterface|null
     */
    public function getHumanLoop(): ?HumanLoopInterface
    {
        return $this->humanLoop;
    }

    /**
     * Sets the human loop handler.
     *
     * @param HumanLoopInterface|null $handler The handler
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return string|null
     */
    public function getSystemPrompt(): ?string
    {
        return $this->config->getSystemPrompt();
    }

    /**
     * Registers an event callback.
     *
     * @param string   $event    The event name
     * @param callable $callback The callback
     *
     * @return self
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
     *
     * @return self
     */
    public function beforeChat(callable $callback): self
    {
        return $this->on('before_chat', $callback);
    }

    /**
     * Registers an after_chat callback.
     *
     * @param callable $callback The callback
     *
     * @return self
     */
    public function afterChat(callable $callback): self
    {
        return $this->on('after_chat', $callback);
    }

    /**
     * Registers a before_tool callback.
     *
     * @param callable $callback The callback
     *
     * @return self
     */
    public function beforeTool(callable $callback): self
    {
        return $this->on('before_tool', $callback);
    }

    /**
     * Registers an after_tool callback.
     *
     * @param callable $callback The callback
     *
     * @return self
     */
    public function afterTool(callable $callback): self
    {
        return $this->on('after_tool', $callback);
    }

    /**
     * Registers an on_error callback.
     *
     * @param callable $callback The callback
     *
     * @return self
     */
    public function onError(callable $callback): self
    {
        return $this->on('on_error', $callback);
    }

    /**
     * Fires event callbacks.
     *
     * @param string $event The event name
     * @param mixed  ...$args The arguments
     *
     * @return void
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

    /**
     * Executes a single tool by name.
     *
     * @param string $toolName  The tool name
     * @param array  $arguments The arguments
     *
     * @return ToolResult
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
     *
     * @return Message|null
     */
    public function getLastResponse(): ?Message
    {
        return $this->conversation->getLastAssistantMessage();
    }

    /**
     * Creates a fork of this agent with a new conversation.
     *
     * @return self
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
     *
     * @return bool
     */
    public function hasTools(): bool
    {
        return !$this->tools->isEmpty();
    }

    /**
     * Gets the agent name.
     *
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->config->getName();
    }
}

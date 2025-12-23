<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Exceptions\AgentException;
use InvalidArgumentException;
use JsonSerializable;
use Throwable;

/**
 * Orchestrates multiple agents for complex workflows.
 *
 * Supports different routing strategies for distributing requests
 * across multiple agents and coordinating their responses.
 */
class MultiAgentOrchestrator implements JsonSerializable
{
    /** Routing strategies. */
    public const STRATEGY_ROUND_ROBIN = 'round_robin';

    public const STRATEGY_RANDOM = 'random';

    public const STRATEGY_CLASSIFIER = 'classifier';

    public const STRATEGY_SEQUENTIAL = 'sequential';

    public const STRATEGY_PARALLEL = 'parallel';

    public const STRATEGY_CUSTOM = 'custom';

    public const STRATEGY_REACT_ROUTER = 'react_router';

    /** @var string The orchestrator name */
    private string $name;

    /** @var Agent[] Registered agents */
    private array $agents = [];

    /** @var string Current routing strategy */
    private string $strategy = self::STRATEGY_ROUND_ROBIN;

    /** @var int Current index for round-robin */
    private int $currentIndex = 0;

    /** @var callable|null Custom router function */
    private $customRouter;

    /** @var callable|null Classifier function */
    private $classifier;

    /** @var array Agent classifications */
    private array $classifications = [];

    /** @var Agent|null Default agent for fallback */
    private ?Agent $defaultAgent = null;

    /** @var Agent|null Router agent for ReAct-based routing */
    private ?Agent $reactRouter = null;

    /** @var array Shared context between agents */
    private array $sharedContext = [];

    /** @var array Execution history */
    private array $history = [];

    /** @var bool Whether to enable history tracking */
    private bool $trackHistory = true;

    /** @var int Maximum history entries */
    private int $maxHistorySize = 100;

    /** @var array Event callbacks */
    private array $callbacks = [
        'before_route' => [],
        'after_route' => [],
        'on_handoff' => [],
        'on_error' => [],
    ];

    /**
     * Creates a new MultiAgentOrchestrator instance.
     *
     * @param string $name The orchestrator name
     */
    public function __construct(string $name = 'orchestrator')
    {
        $this->name = $name;
    }

    /**
     * Creates a new orchestrator.
     *
     * @param string $name The orchestrator name
     */
    public static function create(string $name = 'orchestrator'): self
    {
        return new self($name);
    }

    /**
     * Registers an agent.
     *
     * @param Agent $agent The agent to register
     * @param string|null $name Optional name override
     * @param array $classifications Agent classifications
     */
    public function register(Agent $agent, ?string $name = null, array $classifications = []): self
    {
        $agentName = $name ?? $agent->getName() ?? 'agent_' . count($this->agents);
        $this->agents[$agentName] = $agent;

        if (!empty($classifications)) {
            $this->classifications[$agentName] = $classifications;
        }

        return $this;
    }

    /**
     * Registers multiple agents.
     *
     * @param Agent[] $agents The agents to register
     */
    public function registerMany(array $agents): self
    {
        foreach ($agents as $name => $agent) {
            $agentName = is_string($name) ? $name : null;
            $this->register($agent, $agentName);
        }

        return $this;
    }

    /**
     * Removes an agent.
     *
     * @param string $name The agent name
     */
    public function unregister(string $name): self
    {
        unset($this->agents[$name], $this->classifications[$name]);

        return $this;
    }

    /**
     * Gets an agent by name.
     *
     * @param string $name The agent name
     */
    public function get(string $name): ?Agent
    {
        return $this->agents[$name] ?? null;
    }

    /**
     * Checks if an agent exists.
     *
     * @param string $name The agent name
     */
    public function has(string $name): bool
    {
        return isset($this->agents[$name]);
    }

    /**
     * Gets all agents.
     *
     * @return Agent[]
     */
    public function getAgents(): array
    {
        return $this->agents;
    }

    /**
     * Gets agent names.
     *
     * @return string[]
     */
    public function getAgentNames(): array
    {
        return array_keys($this->agents);
    }

    /**
     * Sets the routing strategy.
     *
     * @param string $strategy The strategy
     */
    public function setStrategy(string $strategy): self
    {
        $validStrategies = [
            self::STRATEGY_ROUND_ROBIN,
            self::STRATEGY_RANDOM,
            self::STRATEGY_CLASSIFIER,
            self::STRATEGY_SEQUENTIAL,
            self::STRATEGY_PARALLEL,
            self::STRATEGY_CUSTOM,
            self::STRATEGY_REACT_ROUTER,
        ];

        if (!in_array($strategy, $validStrategies, true)) {
            throw new InvalidArgumentException(
                sprintf('Invalid strategy: %s', $strategy)
            );
        }

        $this->strategy = $strategy;

        return $this;
    }

    /**
     * Gets the current strategy.
     */
    public function getStrategy(): string
    {
        return $this->strategy;
    }

    /**
     * Sets a custom router function.
     *
     * @param callable $router Function(string $input, array $agents): Agent|string
     */
    public function setCustomRouter(callable $router): self
    {
        $this->customRouter = $router;
        $this->strategy = self::STRATEGY_CUSTOM;

        return $this;
    }

    /**
     * Sets a classifier function for intent-based routing.
     *
     * @param callable $classifier Function(string $input): string
     */
    public function setClassifier(callable $classifier): self
    {
        $this->classifier = $classifier;
        $this->strategy = self::STRATEGY_CLASSIFIER;

        return $this;
    }

    /**
     * Sets the default agent.
     *
     * @param Agent|string $agent The agent or agent name
     */
    public function setDefaultAgent($agent): self
    {
        if (is_string($agent)) {
            if (!isset($this->agents[$agent])) {
                throw new InvalidArgumentException(
                    sprintf('Agent not found: %s', $agent)
                );
            }
            $agent = $this->agents[$agent];
        }

        $this->defaultAgent = $agent;

        return $this;
    }

    /**
     * Sets a ReAct-based router agent for intelligent routing.
     *
     * The router agent uses ReAct mode to reason about which agent
     * should handle the request based on the input and agent descriptions.
     *
     * @param Agent $router The router agent (should have ReAct mode enabled)
     */
    public function withReActRouter(Agent $router): self
    {
        $this->reactRouter = $router;
        $this->strategy = self::STRATEGY_REACT_ROUTER;

        return $this;
    }

    /**
     * Gets the ReAct router agent.
     */
    public function getReActRouter(): ?Agent
    {
        return $this->reactRouter;
    }

    /**
     * Sets shared context available to all agents.
     *
     * @param array $context The context data
     */
    public function setSharedContext(array $context): self
    {
        $this->sharedContext = $context;

        return $this;
    }

    /**
     * Adds to shared context.
     *
     * @param string $key The context key
     * @param mixed $value The context value
     */
    public function addSharedContext(string $key, $value): self
    {
        $this->sharedContext[$key] = $value;

        return $this;
    }

    /**
     * Gets shared context.
     */
    public function getSharedContext(): array
    {
        return $this->sharedContext;
    }

    /**
     * Clears shared context.
     */
    public function clearSharedContext(): self
    {
        $this->sharedContext = [];

        return $this;
    }

    /**
     * Routes a request to the appropriate agent and gets a response.
     *
     * @param string $input The user input
     * @param array $options Additional options
     *
     * @throws AgentException If routing fails
     *
     * @return Response The response
     */
    public function chat(string $input, array $options = []): Response
    {
        if (empty($this->agents)) {
            throw new AgentException('No agents registered');
        }

        $this->fireCallback('before_route', $input, $options);

        try {
            $agent = $this->routeRequest($input, $options);
            $agentName = $this->getAgentName($agent);

            $response = $agent->chat($input, $options);

            $this->fireCallback('after_route', $input, $response, $agentName);

            // Track history
            if ($this->trackHistory) {
                $this->addHistoryEntry($input, $response, $agentName);
            }

            return $response;
        } catch (Throwable $e) {
            $this->fireCallback('on_error', $e);

            throw $e;
        }
    }

    /**
     * Executes all agents in sequence.
     *
     * @param string $input The user input
     * @param array $options Additional options
     *
     * @return Response[] Responses from all agents
     */
    public function chatSequential(string $input, array $options = []): array
    {
        $responses = [];
        $currentInput = $input;

        foreach ($this->agents as $name => $agent) {
            $response = $agent->chat($currentInput, $options);
            $responses[$name] = $response;

            // Use previous response as input for next agent
            $currentInput = $response->getContent() ?? '';
        }

        return $responses;
    }

    /**
     * Executes all agents in parallel (simulated).
     *
     * Note: True parallelism requires async support.
     *
     * @param string $input The user input
     * @param array $options Additional options
     *
     * @return Response[] Responses from all agents
     */
    public function chatParallel(string $input, array $options = []): array
    {
        $responses = [];

        foreach ($this->agents as $name => $agent) {
            $responses[$name] = $agent->chat($input, $options);
        }

        return $responses;
    }

    /**
     * Hands off from one agent to another.
     *
     * @param string $fromAgent The source agent name
     * @param string $toAgent The target agent name
     * @param string $input The input to hand off
     * @param array $context Additional context
     *
     * @return Response The response from the target agent
     */
    public function handoff(
        string $fromAgent,
        string $toAgent,
        string $input,
        array $context = []
    ): Response {
        if (!isset($this->agents[$toAgent])) {
            throw new AgentException(sprintf('Target agent not found: %s', $toAgent));
        }

        $this->fireCallback('on_handoff', $fromAgent, $toAgent, $input, $context);

        $agent = $this->agents[$toAgent];

        // Merge shared context with provided context
        $mergedContext = array_merge($this->sharedContext, $context);

        return $agent->chat($input, $mergedContext);
    }

    /**
     * Hands off from one agent to another with conversation history.
     *
     * This method transfers relevant conversation history from the source
     * agent to the target agent for context continuity.
     *
     * @param string $fromAgent The source agent name
     * @param string $toAgent The target agent name
     * @param string $input The input to hand off
     * @param bool $includeHistory Whether to include conversation history
     * @param int $maxHistoryMessages Maximum number of history messages to transfer
     *
     * @return Response The response from the target agent
     */
    public function handoffWithHistory(
        string $fromAgent,
        string $toAgent,
        string $input,
        bool $includeHistory = true,
        int $maxHistoryMessages = 10
    ): Response {
        if (!isset($this->agents[$fromAgent])) {
            throw new AgentException(sprintf('Source agent not found: %s', $fromAgent));
        }

        if (!isset($this->agents[$toAgent])) {
            throw new AgentException(sprintf('Target agent not found: %s', $toAgent));
        }

        $sourceAgent = $this->agents[$fromAgent];
        $targetAgent = $this->agents[$toAgent];

        // Build context with history summary
        $context = $this->sharedContext;

        if ($includeHistory) {
            $history = $sourceAgent->getHistory();
            $relevantHistory = array_slice($history, -$maxHistoryMessages);

            // Create a summary of the conversation for context
            $historySummary = $this->buildHistorySummary($relevantHistory);
            if (!empty($historySummary)) {
                $context['previous_conversation'] = $historySummary;
            }
        }

        $this->fireCallback('on_handoff', $fromAgent, $toAgent, $input, $context);

        // Build enhanced input with context
        $enhancedInput = $input;
        if (isset($context['previous_conversation'])) {
            $enhancedInput = sprintf(
                "Context from previous conversation with %s:\n%s\n\nCurrent request: %s",
                $fromAgent,
                $context['previous_conversation'],
                $input
            );
        }

        return $targetAgent->chat($enhancedInput, $context);
    }

    /**
     * Routes a request with shared context.
     *
     * @param string $input The user input
     * @param array $additionalContext Additional context to merge
     *
     * @return Response The response
     */
    public function chatWithContext(string $input, array $additionalContext = []): Response
    {
        $mergedContext = array_merge($this->sharedContext, $additionalContext);

        return $this->chat($input, $mergedContext);
    }

    /**
     * Broadcasts a message to all agents and collects responses.
     *
     * @param string $input The message to broadcast
     * @param array $options Additional options
     *
     * @return Response[] Responses from all agents
     */
    public function broadcast(string $input, array $options = []): array
    {
        $responses = [];
        $mergedOptions = array_merge($this->sharedContext, $options);

        foreach ($this->agents as $name => $agent) {
            try {
                $responses[$name] = $agent->chat($input, $mergedOptions);
            } catch (Throwable $e) {
                $this->fireCallback('on_error', $e);
                // Store error as a special response
                $responses[$name] = Response::text(
                    sprintf('Error from %s: %s', $name, $e->getMessage())
                );
            }
        }

        return $responses;
    }

    /**
     * Executes a chain of agents where each agent's output becomes the next agent's input.
     *
     * @param string $input The initial input
     * @param array $agentOrder Optional specific order of agents
     * @param array $options Additional options
     *
     * @return array{responses: Response[], final: Response}
     */
    public function chain(string $input, array $agentOrder = [], array $options = []): array
    {
        $order = !empty($agentOrder) ? $agentOrder : array_keys($this->agents);
        $responses = [];
        $currentInput = $input;

        foreach ($order as $agentName) {
            if (!isset($this->agents[$agentName])) {
                throw new AgentException(sprintf('Agent not found in chain: %s', $agentName));
            }

            $agent = $this->agents[$agentName];
            $mergedOptions = array_merge($this->sharedContext, $options);

            $response = $agent->chat($currentInput, $mergedOptions);
            $responses[$agentName] = $response;

            // Use this response as input for next agent
            $currentInput = $response->getContent() ?? '';

            // Track in history
            if ($this->trackHistory) {
                $this->addHistoryEntry($currentInput, $response, $agentName);
            }
        }

        return [
            'responses' => $responses,
            'final' => end($responses) ?: Response::text(''),
        ];
    }

    /**
     * Executes agents with a supervisor that aggregates results.
     *
     * @param string $input The user input
     * @param Agent $supervisor The supervisor agent that aggregates results
     * @param array $options Additional options
     *
     * @return Response The supervisor's aggregated response
     */
    public function withSupervisor(string $input, Agent $supervisor, array $options = []): Response
    {
        // Get responses from all agents
        $responses = $this->chatParallel($input, $options);

        // Build aggregation prompt for supervisor
        $aggregationPrompt = $this->buildAggregationPrompt($input, $responses);

        // Let supervisor aggregate the results
        return $supervisor->chat($aggregationPrompt, $options);
    }

    /**
     * Gets execution history.
     */
    public function getHistory(): array
    {
        return $this->history;
    }

    /**
     * Clears execution history.
     */
    public function clearHistory(): self
    {
        $this->history = [];

        return $this;
    }

    /**
     * Sets history tracking.
     *
     * @param bool $track Whether to track
     */
    public function setTrackHistory(bool $track): self
    {
        $this->trackHistory = $track;

        return $this;
    }

    /**
     * Sets max history size.
     *
     * @param int $size Maximum entries
     */
    public function setMaxHistorySize(int $size): self
    {
        $this->maxHistorySize = max(1, $size);

        return $this;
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
     * Resets all agents.
     */
    public function resetAll(): self
    {
        foreach ($this->agents as $agent) {
            $agent->reset();
        }

        $this->clearHistory();
        $this->currentIndex = 0;

        return $this;
    }

    /**
     * Gets the orchestrator name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the agent count.
     */
    public function count(): int
    {
        return count($this->agents);
    }

    /**
     * Checks if empty.
     */
    public function isEmpty(): bool
    {
        return empty($this->agents);
    }

    /**
     * Gets agent statistics.
     */
    public function getStatistics(): array
    {
        $stats = [
            'total_agents' => count($this->agents),
            'total_requests' => count($this->history),
            'agents' => [],
        ];

        // Count requests per agent
        $agentCounts = array_count_values(array_column($this->history, 'agent'));

        foreach ($this->agents as $name => $agent) {
            $stats['agents'][$name] = [
                'requests' => $agentCounts[$name] ?? 0,
                'tools' => $agent->hasTools() ? count($agent->getTools()->all()) : 0,
            ];
        }

        return $stats;
    }

    /**
     * Converts to array format.
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'strategy' => $this->strategy,
            'agents' => $this->getAgentNames(),
            'classifications' => $this->classifications,
            'history_size' => count($this->history),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Routes a request to the appropriate agent.
     *
     * @param string $input The user input
     * @param array $options Additional options
     *
     * @return Agent The selected agent
     */
    private function routeRequest(string $input, array $options): Agent
    {
        switch ($this->strategy) {
            case self::STRATEGY_ROUND_ROBIN:
                return $this->routeRoundRobin();

            case self::STRATEGY_RANDOM:
                return $this->routeRandom();

            case self::STRATEGY_CLASSIFIER:
                return $this->routeByClassification($input);

            case self::STRATEGY_CUSTOM:
                return $this->routeCustom($input);

            case self::STRATEGY_REACT_ROUTER:
                return $this->routeWithReAct($input);

            case self::STRATEGY_SEQUENTIAL:
            case self::STRATEGY_PARALLEL:
            default:
                // Default to first agent
                return reset($this->agents);
        }
    }

    /**
     * Routes using ReAct-based intelligent routing.
     *
     * @param string $input The input to route
     */
    private function routeWithReAct(string $input): Agent
    {
        if ($this->reactRouter === null) {
            return $this->defaultAgent ?? reset($this->agents);
        }

        // Build routing prompt with agent descriptions
        $agentDescriptions = $this->buildAgentDescriptions();

        $routingPrompt = sprintf(
            "You are a routing agent. Based on the user's request, determine which agent should handle it.\n\n" .
            "Available agents:\n%s\n\n" .
            "User request: %s\n\n" .
            "Respond with ONLY the agent name that should handle this request. " .
            "If unsure, respond with 'default'.",
            $agentDescriptions,
            $input
        );

        try {
            $response = $this->reactRouter->chat($routingPrompt);
            $selectedAgent = trim($response->getContent() ?? '');

            // Clean up response and find matching agent
            $selectedAgent = strtolower($selectedAgent);

            foreach ($this->agents as $name => $agent) {
                if (strtolower($name) === $selectedAgent ||
                    stripos($selectedAgent, $name) !== false) {
                    return $agent;
                }
            }
        } catch (Throwable $e) {
            $this->fireCallback('on_error', $e);
        }

        return $this->defaultAgent ?? reset($this->agents);
    }

    /**
     * Builds agent descriptions for routing.
     */
    private function buildAgentDescriptions(): string
    {
        $descriptions = [];

        foreach ($this->agents as $name => $agent) {
            $systemPrompt = $agent->getSystemPrompt() ?? 'No description available';
            $classifications = $this->classifications[$name] ?? [];

            $desc = sprintf("- %s: %s", $name, substr($systemPrompt, 0, 200));
            if (!empty($classifications)) {
                $desc .= sprintf(" [Categories: %s]", implode(', ', $classifications));
            }
            $descriptions[] = $desc;
        }

        return implode("\n", $descriptions);
    }

    /**
     * Builds a history summary from messages.
     *
     * @param Message[] $messages The messages to summarize
     */
    private function buildHistorySummary(array $messages): string
    {
        $summary = [];

        foreach ($messages as $message) {
            $role = $message->getRole();
            $content = $message->getContent() ?? '';

            // Truncate long messages
            if (strlen($content) > 200) {
                $content = substr($content, 0, 200) . '...';
            }

            $summary[] = sprintf("[%s]: %s", ucfirst($role), $content);
        }

        return implode("\n", $summary);
    }

    /**
     * Builds an aggregation prompt for the supervisor.
     *
     * @param string $originalInput The original user input
     * @param Response[] $responses The agent responses
     */
    private function buildAggregationPrompt(string $originalInput, array $responses): string
    {
        $prompt = sprintf(
            "You are a supervisor agent. Multiple agents have responded to the following request:\n\n" .
            "Original request: %s\n\n" .
            "Agent responses:\n",
            $originalInput
        );

        foreach ($responses as $agentName => $response) {
            $content = $response->getContent() ?? 'No response';
            $prompt .= sprintf("\n--- %s ---\n%s\n", $agentName, $content);
        }

        $prompt .= "\nPlease synthesize these responses into a comprehensive answer. " .
                   "Identify key insights from each agent and provide a unified response.";

        return $prompt;
    }

    /**
     * Routes using round-robin.
     */
    private function routeRoundRobin(): Agent
    {
        $agents = array_values($this->agents);
        $agent = $agents[$this->currentIndex % count($agents)];
        ++$this->currentIndex;

        return $agent;
    }

    /**
     * Routes using random selection.
     */
    private function routeRandom(): Agent
    {
        $agents = array_values($this->agents);

        return $agents[array_rand($agents)];
    }

    /**
     * Routes by classification.
     *
     * @param string $input The input to classify
     */
    private function routeByClassification(string $input): Agent
    {
        if ($this->classifier === null) {
            return $this->defaultAgent ?? reset($this->agents);
        }

        $classification = ($this->classifier)($input);

        // Find agent matching classification
        foreach ($this->classifications as $agentName => $classes) {
            if (in_array($classification, $classes, true)) {
                return $this->agents[$agentName];
            }
        }

        return $this->defaultAgent ?? reset($this->agents);
    }

    /**
     * Routes using custom router.
     *
     * @param string $input The input
     */
    private function routeCustom(string $input): Agent
    {
        if ($this->customRouter === null) {
            return $this->defaultAgent ?? reset($this->agents);
        }

        $result = ($this->customRouter)($input, $this->agents);

        if ($result instanceof Agent) {
            return $result;
        }

        if (is_string($result) && isset($this->agents[$result])) {
            return $this->agents[$result];
        }

        return $this->defaultAgent ?? reset($this->agents);
    }

    /**
     * Gets the name of an agent.
     *
     * @param Agent $agent The agent
     */
    private function getAgentName(Agent $agent): string
    {
        foreach ($this->agents as $name => $registered) {
            if ($registered === $agent) {
                return (string)$name;
            }
        }

        return $agent->getName() ?? 'unknown';
    }

    /**
     * Adds a history entry.
     *
     * @param string $input The input
     * @param Response $response The response
     * @param string $agentName The agent name
     */
    private function addHistoryEntry(string $input, Response $response, string $agentName): void
    {
        $this->history[] = [
            'timestamp' => time(),
            'agent' => $agentName,
            'input' => $input,
            'response' => $response->getContent(),
            'usage' => $response->getUsage()?->toArray(),
        ];

        // Trim history if needed
        if (count($this->history) > $this->maxHistorySize) {
            $this->history = array_slice($this->history, -$this->maxHistorySize);
        }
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

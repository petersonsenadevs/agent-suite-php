<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Exceptions\AgentException;
use JsonSerializable;

/**
 * Orchestrates multiple agents for complex workflows.
 *
 * Supports different routing strategies for distributing requests
 * across multiple agents and coordinating their responses.
 *
 * @package AgentPHP\Core
 */
class MultiAgentOrchestrator implements JsonSerializable
{
    /**
     * Routing strategies.
     */
    public const STRATEGY_ROUND_ROBIN = 'round_robin';
    public const STRATEGY_RANDOM = 'random';
    public const STRATEGY_CLASSIFIER = 'classifier';
    public const STRATEGY_SEQUENTIAL = 'sequential';
    public const STRATEGY_PARALLEL = 'parallel';
    public const STRATEGY_CUSTOM = 'custom';

    /**
     * @var string The orchestrator name
     */
    private string $name;

    /**
     * @var Agent[] Registered agents
     */
    private array $agents = [];

    /**
     * @var string Current routing strategy
     */
    private string $strategy = self::STRATEGY_ROUND_ROBIN;

    /**
     * @var int Current index for round-robin
     */
    private int $currentIndex = 0;

    /**
     * @var callable|null Custom router function
     */
    private $customRouter = null;

    /**
     * @var callable|null Classifier function
     */
    private $classifier = null;

    /**
     * @var array Agent classifications
     */
    private array $classifications = [];

    /**
     * @var Agent|null Default agent for fallback
     */
    private ?Agent $defaultAgent = null;

    /**
     * @var array Execution history
     */
    private array $history = [];

    /**
     * @var bool Whether to enable history tracking
     */
    private bool $trackHistory = true;

    /**
     * @var int Maximum history entries
     */
    private int $maxHistorySize = 100;

    /**
     * @var array Event callbacks
     */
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
     *
     * @return self
     */
    public static function create(string $name = 'orchestrator'): self
    {
        return new self($name);
    }

    /**
     * Registers an agent.
     *
     * @param Agent       $agent          The agent to register
     * @param string|null $name           Optional name override
     * @param array       $classifications Agent classifications
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
     */
    public function unregister(string $name): self
    {
        unset($this->agents[$name]);
        unset($this->classifications[$name]);

        return $this;
    }

    /**
     * Gets an agent by name.
     *
     * @param string $name The agent name
     *
     * @return Agent|null
     */
    public function get(string $name): ?Agent
    {
        return $this->agents[$name] ?? null;
    }

    /**
     * Checks if an agent exists.
     *
     * @param string $name The agent name
     *
     * @return bool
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
     *
     * @return self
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
        ];

        if (!in_array($strategy, $validStrategies, true)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid strategy: %s', $strategy)
            );
        }

        $this->strategy = $strategy;

        return $this;
    }

    /**
     * Gets the current strategy.
     *
     * @return string
     */
    public function getStrategy(): string
    {
        return $this->strategy;
    }

    /**
     * Sets a custom router function.
     *
     * @param callable $router Function(string $input, array $agents): Agent|string
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
     */
    public function setDefaultAgent($agent): self
    {
        if (is_string($agent)) {
            if (!isset($this->agents[$agent])) {
                throw new \InvalidArgumentException(
                    sprintf('Agent not found: %s', $agent)
                );
            }
            $agent = $this->agents[$agent];
        }

        $this->defaultAgent = $agent;

        return $this;
    }

    /**
     * Routes a request to the appropriate agent and gets a response.
     *
     * @param string $input   The user input
     * @param array  $options Additional options
     *
     * @return Response The response
     *
     * @throws AgentException If routing fails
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
        } catch (\Throwable $e) {
            $this->fireCallback('on_error', $e);
            throw $e;
        }
    }

    /**
     * Executes all agents in sequence.
     *
     * @param string $input   The user input
     * @param array  $options Additional options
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
     * @param string $input   The user input
     * @param array  $options Additional options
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
     * Routes a request to the appropriate agent.
     *
     * @param string $input   The user input
     * @param array  $options Additional options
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

            case self::STRATEGY_SEQUENTIAL:
            case self::STRATEGY_PARALLEL:
            default:
                // Default to first agent
                return reset($this->agents);
        }
    }

    /**
     * Routes using round-robin.
     *
     * @return Agent
     */
    private function routeRoundRobin(): Agent
    {
        $agents = array_values($this->agents);
        $agent = $agents[$this->currentIndex % count($agents)];
        $this->currentIndex++;

        return $agent;
    }

    /**
     * Routes using random selection.
     *
     * @return Agent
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
     *
     * @return Agent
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
     *
     * @return Agent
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
     * Hands off from one agent to another.
     *
     * @param string $fromAgent The source agent name
     * @param string $toAgent   The target agent name
     * @param string $input     The input to hand off
     * @param array  $context   Additional context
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

        return $agent->chat($input, $context);
    }

    /**
     * Gets the name of an agent.
     *
     * @param Agent $agent The agent
     *
     * @return string
     */
    private function getAgentName(Agent $agent): string
    {
        foreach ($this->agents as $name => $registered) {
            if ($registered === $agent) {
                return $name;
            }
        }

        return $agent->getName() ?? 'unknown';
    }

    /**
     * Adds a history entry.
     *
     * @param string   $input     The input
     * @param Response $response  The response
     * @param string   $agentName The agent name
     *
     * @return void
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
     * Gets execution history.
     *
     * @return array
     */
    public function getHistory(): array
    {
        return $this->history;
    }

    /**
     * Clears execution history.
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
     */
    public function setMaxHistorySize(int $size): self
    {
        $this->maxHistorySize = max(1, $size);

        return $this;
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
     * Resets all agents.
     *
     * @return self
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
     *
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the agent count.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->agents);
    }

    /**
     * Checks if empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return empty($this->agents);
    }

    /**
     * Gets agent statistics.
     *
     * @return array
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
     *
     * @return array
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
     * @inheritDoc
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}

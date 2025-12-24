<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Tools\ToolRegistry;
use JsonSerializable;

/**
 * Agent Schema - Node-based representation of an Agent.
 *
 * Generates a graph-like representation of an agent's structure
 * including nodes for components (LLM, tools, memory, middleware)
 * and edges showing data flow between them.
 *
 * This is used by the dashboard to visualize the agent architecture
 * similar to LangSmith's graph visualization.
 */
class AgentSchema implements JsonSerializable
{
    /** Node type constants */
    public const NODE_AGENT = 'agent';
    public const NODE_LLM = 'llm';
    public const NODE_TOOL = 'tool';
    public const NODE_MEMORY = 'memory';
    public const NODE_MIDDLEWARE = 'middleware';
    public const NODE_REACT = 'react';
    public const NODE_INPUT = 'input';
    public const NODE_OUTPUT = 'output';

    /** Edge type constants */
    public const EDGE_FLOW = 'flow';
    public const EDGE_TOOL_CALL = 'tool_call';
    public const EDGE_CONTEXT = 'context';
    public const EDGE_MIDDLEWARE = 'middleware';

    /** @var string Unique agent identifier */
    private string $agentId;

    /** @var string|null Agent name */
    private ?string $name;

    /** @var string Schema version for compatibility */
    private string $schemaVersion = '1.0.0';

    /** @var int Schema generation timestamp */
    private int $generatedAt;

    /** @var array Schema nodes */
    private array $nodes = [];

    /** @var array Schema edges (connections) */
    private array $edges = [];

    /** @var array Agent configuration snapshot */
    private array $config = [];

    /** @var array Additional metadata */
    private array $metadata = [];

    /**
     * Creates a new AgentSchema.
     *
     * @param string $agentId Unique agent identifier
     * @param string|null $name Optional agent name
     */
    public function __construct(string $agentId, ?string $name = null)
    {
        $this->agentId = $agentId;
        $this->name = $name;
        $this->generatedAt = time();
    }

    /**
     * Creates a schema from an Agent instance.
     *
     * @param Agent $agent The agent to create schema from
     * @param string|null $agentId Optional override for agent ID
     */
    public static function fromAgent(Agent $agent, ?string $agentId = null): self
    {
        $id = $agentId ?? self::generateAgentId($agent);
        $schema = new self($id, $agent->getName());

        $schema->buildFromAgent($agent);

        return $schema;
    }

    /**
     * Generates a unique agent ID based on configuration hash.
     */
    private static function generateAgentId(Agent $agent): string
    {
        $config = $agent->getConfig();
        $provider = $agent->getProvider();
        $tools = $agent->getTools();

        $hashData = json_encode([
            'name' => $config->getName(),
            'provider' => $provider->getName(),
            'model' => $provider->getModel(),
            'tool_names' => array_map(fn(ToolInterface $t) => $t->getName(), iterator_to_array($tools->getIterator())),
            'react_mode' => $config->isReActEnabled(),
        ]);

        return 'agent_' . substr(hash('sha256', $hashData), 0, 16);
    }

    /**
     * Builds the schema from an Agent instance.
     */
    private function buildFromAgent(Agent $agent): void
    {
        $config = $agent->getConfig();
        $provider = $agent->getProvider();
        $tools = $agent->getTools();
        $pipeline = $agent->getPipeline();

        // Store configuration
        $this->config = $config->toArray();

        // Add input node
        $this->addNode(self::NODE_INPUT, 'input', 'User Input', [
            'description' => 'Entry point for user messages',
        ]);

        // Add middleware nodes
        $this->addMiddlewareNodes($pipeline);

        // Add memory node
        $this->addNode(self::NODE_MEMORY, 'memory', 'Conversation Memory', [
            'type' => get_class($agent->getMemory()),
            'max_tokens' => $config->getMaxContextTokens(),
        ]);

        // Add main agent node
        $this->addNode(self::NODE_AGENT, 'agent', $this->name ?? 'Agent', [
            'description' => 'Main agent orchestrator',
            'react_mode' => $config->isReActEnabled(),
            'auto_execute_tools' => $config->shouldAutoExecuteTools(),
            'max_iterations' => $config->getMaxIterations(),
        ]);

        // Add LLM node
        $this->addNode(self::NODE_LLM, 'llm', $provider->getName(), [
            'provider' => $provider->getName(),
            'model' => $provider->getModel(),
            'supports_tools' => $provider->supportsTools(),
            'supports_function_calling' => $provider->supportsFunctionCalling(),
            'temperature' => $config->getTemperature(),
            'max_tokens' => $config->getMaxTokens(),
        ]);

        // Add ReAct node if enabled
        if ($config->isReActEnabled()) {
            $this->addNode(self::NODE_REACT, 'react', 'ReAct Loop', [
                'max_steps' => $config->getMaxReasoningSteps(),
                'require_thought' => $config->shouldRequireThought(),
                'thought_prompt' => $config->getThoughtPrompt() !== null,
            ]);

            // Add thought provider node if different
            if ($config->hasThoughtConfiguration()) {
                $this->addNode(self::NODE_LLM, 'thought_llm', 'Thought LLM', [
                    'model' => $config->getThoughtModel() ?? 'same as main',
                    'temperature' => $config->getThoughtTemperature(),
                    'purpose' => 'reasoning',
                ]);
            }
        }

        // Add tool nodes
        $this->addToolNodes($tools);

        // Add output node
        $this->addNode(self::NODE_OUTPUT, 'output', 'Response', [
            'description' => 'Final response to user',
        ]);

        // Build edges (connections)
        $this->buildEdges($config, $tools, $pipeline);
    }

    /**
     * Adds middleware nodes to the schema.
     */
    private function addMiddlewareNodes(Pipeline $pipeline): void
    {
        $middlewares = $pipeline->getMiddlewares();

        foreach ($middlewares as $index => $middleware) {
            $className = get_class($middleware);
            $shortName = substr($className, strrpos($className, '\\') + 1);

            $this->addNode(self::NODE_MIDDLEWARE, "middleware_{$index}", $shortName, [
                'class' => $className,
                'order' => $index,
            ]);
        }
    }

    /**
     * Adds tool nodes to the schema.
     */
    private function addToolNodes(ToolRegistry $tools): void
    {
        foreach ($tools->getIterator() as $tool) {
            $this->addNode(self::NODE_TOOL, "tool_{$tool->getName()}", $tool->getName(), [
                'description' => $tool->getDescription(),
                'parameters' => $this->getToolParameters($tool),
                'requires_approval' => $tool->requiresApproval(),
            ]);
        }
    }

    /**
     * Extracts tool parameters for schema.
     */
    private function getToolParameters(ToolInterface $tool): array
    {
        $parameters = $tool->getParameters();
        $properties = $parameters['properties'] ?? [];
        $required = $parameters['required'] ?? [];

        $params = [];
        foreach ($properties as $name => $prop) {
            $params[] = [
                'name' => $name,
                'type' => $prop['type'] ?? 'string',
                'description' => $prop['description'] ?? '',
                'required' => in_array($name, $required, true),
            ];
        }

        return $params;
    }

    /**
     * Builds edges between nodes.
     */
    private function buildEdges(AgentConfig $config, ToolRegistry $tools, Pipeline $pipeline): void
    {
        $middlewares = $pipeline->getMiddlewares();

        // Input -> First middleware or Agent
        if (count($middlewares) > 0) {
            $this->addEdge('input', 'middleware_0', self::EDGE_FLOW, 'User message');

            // Chain middlewares
            for ($i = 0; $i < count($middlewares) - 1; $i++) {
                $this->addEdge("middleware_{$i}", "middleware_" . ($i + 1), self::EDGE_MIDDLEWARE, 'Process');
            }

            // Last middleware -> Agent
            $lastIdx = count($middlewares) - 1;
            $this->addEdge("middleware_{$lastIdx}", 'agent', self::EDGE_FLOW, 'Processed request');
        } else {
            $this->addEdge('input', 'agent', self::EDGE_FLOW, 'User message');
        }

        // Agent <-> Memory
        $this->addEdge('agent', 'memory', self::EDGE_CONTEXT, 'Store/Retrieve');
        $this->addEdge('memory', 'agent', self::EDGE_CONTEXT, 'Conversation context');

        // Agent <-> LLM
        if ($config->isReActEnabled()) {
            // Agent -> ReAct -> LLM
            $this->addEdge('agent', 'react', self::EDGE_FLOW, 'Start reasoning');
            $this->addEdge('react', 'llm', self::EDGE_FLOW, 'Generate thought/action');
            $this->addEdge('llm', 'react', self::EDGE_FLOW, 'LLM response');

            // Thought LLM if configured
            if ($config->hasThoughtConfiguration()) {
                $this->addEdge('react', 'thought_llm', self::EDGE_FLOW, 'Reasoning step');
                $this->addEdge('thought_llm', 'react', self::EDGE_FLOW, 'Thought');
            }

            // ReAct -> Tools
            foreach ($tools->getIterator() as $tool) {
                $this->addEdge('react', "tool_{$tool->getName()}", self::EDGE_TOOL_CALL, 'Execute');
                $this->addEdge("tool_{$tool->getName()}", 'react', self::EDGE_TOOL_CALL, 'Observation');
            }

            $this->addEdge('react', 'agent', self::EDGE_FLOW, 'Final answer');
        } else {
            // Standard flow: Agent -> LLM
            $this->addEdge('agent', 'llm', self::EDGE_FLOW, 'Generate response');
            $this->addEdge('llm', 'agent', self::EDGE_FLOW, 'LLM response');

            // Agent -> Tools (when LLM requests)
            foreach ($tools->getIterator() as $tool) {
                $this->addEdge('agent', "tool_{$tool->getName()}", self::EDGE_TOOL_CALL, 'Execute');
                $this->addEdge("tool_{$tool->getName()}", 'agent', self::EDGE_TOOL_CALL, 'Result');
            }
        }

        // Agent -> Output
        $this->addEdge('agent', 'output', self::EDGE_FLOW, 'Final response');
    }

    /**
     * Adds a node to the schema.
     *
     * @param string $type Node type (agent, llm, tool, etc.)
     * @param string $id Unique node identifier
     * @param string $label Display label
     * @param array $data Additional node data
     */
    public function addNode(string $type, string $id, string $label, array $data = []): self
    {
        $this->nodes[$id] = [
            'id' => $id,
            'type' => $type,
            'label' => $label,
            'data' => $data,
        ];

        return $this;
    }

    /**
     * Adds an edge (connection) between nodes.
     *
     * @param string $source Source node ID
     * @param string $target Target node ID
     * @param string $type Edge type
     * @param string|null $label Optional edge label
     */
    public function addEdge(string $source, string $target, string $type = self::EDGE_FLOW, ?string $label = null): self
    {
        $this->edges[] = [
            'source' => $source,
            'target' => $target,
            'type' => $type,
            'label' => $label,
        ];

        return $this;
    }

    /**
     * Sets additional metadata.
     *
     * @param array $metadata Metadata to merge
     */
    public function setMetadata(array $metadata): self
    {
        $this->metadata = array_merge($this->metadata, $metadata);

        return $this;
    }

    /**
     * Gets the agent ID.
     */
    public function getAgentId(): string
    {
        return $this->agentId;
    }

    /**
     * Gets the agent name.
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Gets all nodes.
     */
    public function getNodes(): array
    {
        return array_values($this->nodes);
    }

    /**
     * Gets all edges.
     */
    public function getEdges(): array
    {
        return $this->edges;
    }

    /**
     * Gets the stored configuration.
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * Converts to array representation.
     */
    public function toArray(): array
    {
        return [
            'agent_id' => $this->agentId,
            'name' => $this->name,
            'schema_version' => $this->schemaVersion,
            'generated_at' => $this->generatedAt,
            'generated_at_iso' => date('c', $this->generatedAt),
            'nodes' => $this->getNodes(),
            'edges' => $this->edges,
            'config' => $this->config,
            'metadata' => $this->metadata,
            'summary' => $this->getSummary(),
        ];
    }

    /**
     * Gets a summary of the agent structure.
     */
    public function getSummary(): array
    {
        $nodesByType = [];
        foreach ($this->nodes as $node) {
            $type = $node['type'];
            $nodesByType[$type] = ($nodesByType[$type] ?? 0) + 1;
        }

        return [
            'total_nodes' => count($this->nodes),
            'total_edges' => count($this->edges),
            'nodes_by_type' => $nodesByType,
            'has_react' => isset($this->nodes['react']),
            'has_tools' => ($nodesByType[self::NODE_TOOL] ?? 0) > 0,
            'has_middleware' => ($nodesByType[self::NODE_MIDDLEWARE] ?? 0) > 0,
            'tool_count' => $nodesByType[self::NODE_TOOL] ?? 0,
            'middleware_count' => $nodesByType[self::NODE_MIDDLEWARE] ?? 0,
        ];
    }

    /**
     * Generates JSON for dashboard visualization.
     *
     * Compatible with common graph visualization libraries
     * like React Flow, Cytoscape, or D3.
     */
    public function toVisualizationFormat(): array
    {
        // Position calculation for a top-down layout
        $positions = $this->calculateNodePositions();

        $visualNodes = [];
        foreach ($this->nodes as $node) {
            $position = $positions[$node['id']] ?? ['x' => 0, 'y' => 0];
            $visualNodes[] = [
                'id' => $node['id'],
                'type' => $node['type'],
                'data' => [
                    'label' => $node['label'],
                    ...$node['data'],
                ],
                'position' => $position,
                'style' => $this->getNodeStyle($node['type']),
            ];
        }

        $visualEdges = [];
        foreach ($this->edges as $index => $edge) {
            $visualEdges[] = [
                'id' => "e_{$index}",
                'source' => $edge['source'],
                'target' => $edge['target'],
                'type' => $edge['type'],
                'label' => $edge['label'],
                'animated' => $edge['type'] === self::EDGE_TOOL_CALL,
                'style' => $this->getEdgeStyle($edge['type']),
            ];
        }

        return [
            'nodes' => $visualNodes,
            'edges' => $visualEdges,
        ];
    }

    /**
     * Calculates node positions for visualization.
     *
     * Layout: Top-down flow with clear hierarchy
     *
     *                [Input]
     *                   |
     *        [Middleware] [Middleware]
     *                   |
     *    [Memory] -- [Agent] -- [LLM]
     *                   |
     *               [ReAct]
     *                   |
     *     [Tool] [Tool] [Tool] [Tool]
     *                   |
     *               [Output]
     */
    private function calculateNodePositions(): array
    {
        $positions = [];
        $yOffset = 50;
        $xCenter = 400;
        $ySpacing = 120;
        $xSpacing = 180;

        // Layer 1: Input at top center
        $positions['input'] = ['x' => $xCenter, 'y' => $yOffset];
        $yOffset += $ySpacing;

        // Layer 2: Middlewares in a horizontal row
        $middlewares = array_filter($this->nodes, fn($n) => $n['type'] === self::NODE_MIDDLEWARE);
        if (count($middlewares) > 0) {
            $count = count($middlewares);
            $totalWidth = ($count - 1) * $xSpacing;
            $startX = $xCenter - ($totalWidth / 2);
            $i = 0;
            foreach ($middlewares as $node) {
                $positions[$node['id']] = ['x' => $startX + ($i * $xSpacing), 'y' => $yOffset];
                $i++;
            }
            $yOffset += $ySpacing;
        }

        // Layer 3: Agent in center, Memory to left, LLM to right
        $positions['memory'] = ['x' => $xCenter - $xSpacing * 1.5, 'y' => $yOffset];
        $positions['agent'] = ['x' => $xCenter, 'y' => $yOffset];
        $positions['llm'] = ['x' => $xCenter + $xSpacing * 1.5, 'y' => $yOffset];

        if (isset($this->nodes['thought_llm'])) {
            $positions['thought_llm'] = ['x' => $xCenter + $xSpacing * 2.5, 'y' => $yOffset];
        }
        $yOffset += $ySpacing;

        // Layer 4: ReAct (if enabled)
        if (isset($this->nodes['react'])) {
            $positions['react'] = ['x' => $xCenter, 'y' => $yOffset];
            $yOffset += $ySpacing;
        }

        // Layer 5: Tools in a horizontal row
        $tools = array_filter($this->nodes, fn($n) => $n['type'] === self::NODE_TOOL);
        if (count($tools) > 0) {
            $count = count($tools);
            // Calcular espaciado basado en cantidad de tools
            $toolSpacing = min($xSpacing, 800 / max($count, 1));
            $totalWidth = ($count - 1) * $toolSpacing;
            $startX = $xCenter - ($totalWidth / 2);
            $i = 0;
            foreach ($tools as $node) {
                $positions[$node['id']] = ['x' => $startX + ($i * $toolSpacing), 'y' => $yOffset];
                $i++;
            }
            $yOffset += $ySpacing;
        }

        // Layer 6: Output at bottom center
        $positions['output'] = ['x' => $xCenter, 'y' => $yOffset];

        return $positions;
    }

    /**
     * Gets style configuration for a node type.
     */
    private function getNodeStyle(string $type): array
    {
        return match ($type) {
            self::NODE_INPUT => [
                'background' => '#10b981',
                'color' => '#ffffff',
                'borderRadius' => '50%',
            ],
            self::NODE_OUTPUT => [
                'background' => '#3b82f6',
                'color' => '#ffffff',
                'borderRadius' => '50%',
            ],
            self::NODE_AGENT => [
                'background' => '#8b5cf6',
                'color' => '#ffffff',
                'borderRadius' => '8px',
                'fontWeight' => 'bold',
            ],
            self::NODE_LLM => [
                'background' => '#f59e0b',
                'color' => '#ffffff',
                'borderRadius' => '8px',
            ],
            self::NODE_TOOL => [
                'background' => '#06b6d4',
                'color' => '#ffffff',
                'borderRadius' => '4px',
            ],
            self::NODE_MEMORY => [
                'background' => '#ec4899',
                'color' => '#ffffff',
                'borderRadius' => '8px',
            ],
            self::NODE_MIDDLEWARE => [
                'background' => '#6366f1',
                'color' => '#ffffff',
                'borderRadius' => '4px',
            ],
            self::NODE_REACT => [
                'background' => '#14b8a6',
                'color' => '#ffffff',
                'borderRadius' => '8px',
            ],
            default => [
                'background' => '#9ca3af',
                'color' => '#ffffff',
            ],
        };
    }

    /**
     * Gets style configuration for an edge type.
     */
    private function getEdgeStyle(string $type): array
    {
        return match ($type) {
            self::EDGE_TOOL_CALL => [
                'stroke' => '#06b6d4',
                'strokeWidth' => 2,
                'strokeDasharray' => '5,5',
            ],
            self::EDGE_CONTEXT => [
                'stroke' => '#ec4899',
                'strokeWidth' => 1,
            ],
            self::EDGE_MIDDLEWARE => [
                'stroke' => '#6366f1',
                'strokeWidth' => 2,
            ],
            default => [
                'stroke' => '#9ca3af',
                'strokeWidth' => 2,
            ],
        };
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Converts to JSON string.
     */
    public function toJson(int $flags = JSON_PRETTY_PRINT): string
    {
        return json_encode($this->toArray(), $flags);
    }
}

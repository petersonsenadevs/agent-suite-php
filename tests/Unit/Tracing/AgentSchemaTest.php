<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tracing;

use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Providers\ProviderConfig;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tracing\AgentSchema;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tracing\AgentSchema
 */
class AgentSchemaTest extends TestCase
{
    public function testConstructorCreatesSchema(): void
    {
        $schema = new AgentSchema('agent_123', 'Test Agent');

        $this->assertSame('agent_123', $schema->getAgentId());
        $this->assertSame('Test Agent', $schema->getName());
    }

    public function testFromAgentCreatesSchema(): void
    {
        $agent = $this->createTestAgent();

        $schema = AgentSchema::fromAgent($agent);

        $this->assertNotEmpty($schema->getAgentId());
        $this->assertStringStartsWith('agent_', $schema->getAgentId());
    }

    public function testFromAgentWithCustomId(): void
    {
        $agent = $this->createTestAgent();

        $schema = AgentSchema::fromAgent($agent, 'custom_id_123');

        $this->assertSame('custom_id_123', $schema->getAgentId());
    }

    public function testSchemaContainsInputAndOutputNodes(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $nodes = $schema->getNodes();
        $nodeIds = array_column($nodes, 'id');

        $this->assertContains('input', $nodeIds);
        $this->assertContains('output', $nodeIds);
    }

    public function testSchemaContainsAgentNode(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $nodes = $schema->getNodes();
        $agentNode = $this->findNodeById($nodes, 'agent');

        $this->assertNotNull($agentNode);
        $this->assertSame(AgentSchema::NODE_AGENT, $agentNode['type']);
    }

    public function testSchemaContainsLLMNode(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $nodes = $schema->getNodes();
        $llmNode = $this->findNodeById($nodes, 'llm');

        $this->assertNotNull($llmNode);
        $this->assertSame(AgentSchema::NODE_LLM, $llmNode['type']);
        $this->assertArrayHasKey('provider', $llmNode['data']);
        $this->assertArrayHasKey('model', $llmNode['data']);
    }

    public function testSchemaContainsMemoryNode(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $nodes = $schema->getNodes();
        $memoryNode = $this->findNodeById($nodes, 'memory');

        $this->assertNotNull($memoryNode);
        $this->assertSame(AgentSchema::NODE_MEMORY, $memoryNode['type']);
    }

    public function testSchemaContainsToolNodes(): void
    {
        $agent = $this->createTestAgentWithTools();
        $schema = AgentSchema::fromAgent($agent);

        $nodes = $schema->getNodes();
        $toolNodes = array_filter($nodes, fn($n) => $n['type'] === AgentSchema::NODE_TOOL);

        $this->assertCount(2, $toolNodes);
    }

    public function testSchemaContainsReActNodeWhenEnabled(): void
    {
        $agent = $this->createTestAgentWithReAct();
        $schema = AgentSchema::fromAgent($agent);

        $nodes = $schema->getNodes();
        $reactNode = $this->findNodeById($nodes, 'react');

        $this->assertNotNull($reactNode);
        $this->assertSame(AgentSchema::NODE_REACT, $reactNode['type']);
    }

    public function testSchemaDoesNotContainReActNodeWhenDisabled(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $nodes = $schema->getNodes();
        $reactNode = $this->findNodeById($nodes, 'react');

        $this->assertNull($reactNode);
    }

    public function testSchemaHasEdges(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $edges = $schema->getEdges();

        $this->assertNotEmpty($edges);

        // Should have input -> agent edge
        $inputToAgent = $this->findEdge($edges, 'input', 'agent');
        $this->assertNotNull($inputToAgent);
    }

    public function testSchemaHasToolEdges(): void
    {
        $agent = $this->createTestAgentWithTools();
        $schema = AgentSchema::fromAgent($agent);

        $edges = $schema->getEdges();
        $toolEdges = array_filter($edges, fn($e) => $e['type'] === AgentSchema::EDGE_TOOL_CALL);

        $this->assertNotEmpty($toolEdges);
    }

    public function testToArrayContainsAllFields(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $array = $schema->toArray();

        $this->assertArrayHasKey('agent_id', $array);
        $this->assertArrayHasKey('name', $array);
        $this->assertArrayHasKey('schema_version', $array);
        $this->assertArrayHasKey('generated_at', $array);
        $this->assertArrayHasKey('nodes', $array);
        $this->assertArrayHasKey('edges', $array);
        $this->assertArrayHasKey('config', $array);
        $this->assertArrayHasKey('summary', $array);
    }

    public function testGetSummary(): void
    {
        $agent = $this->createTestAgentWithTools();
        $schema = AgentSchema::fromAgent($agent);

        $summary = $schema->getSummary();

        $this->assertArrayHasKey('total_nodes', $summary);
        $this->assertArrayHasKey('total_edges', $summary);
        $this->assertArrayHasKey('nodes_by_type', $summary);
        $this->assertArrayHasKey('has_tools', $summary);
        $this->assertArrayHasKey('tool_count', $summary);

        $this->assertTrue($summary['has_tools']);
        $this->assertSame(2, $summary['tool_count']);
    }

    public function testToVisualizationFormat(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $visual = $schema->toVisualizationFormat();

        $this->assertArrayHasKey('nodes', $visual);
        $this->assertArrayHasKey('edges', $visual);

        // Each node should have position and style
        foreach ($visual['nodes'] as $node) {
            $this->assertArrayHasKey('id', $node);
            $this->assertArrayHasKey('position', $node);
            $this->assertArrayHasKey('style', $node);
            $this->assertArrayHasKey('x', $node['position']);
            $this->assertArrayHasKey('y', $node['position']);
        }

        // Each edge should have id and style
        foreach ($visual['edges'] as $edge) {
            $this->assertArrayHasKey('id', $edge);
            $this->assertArrayHasKey('source', $edge);
            $this->assertArrayHasKey('target', $edge);
            $this->assertArrayHasKey('style', $edge);
        }
    }

    public function testToJson(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $json = $schema->toJson();

        $this->assertJson($json);

        $decoded = json_decode($json, true);
        $this->assertSame('agent_test', $decoded['agent_id']);
    }

    public function testJsonSerializable(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $json = json_encode($schema);

        $this->assertJson($json);
    }

    public function testAddNode(): void
    {
        $schema = new AgentSchema('test', 'Test');

        $schema->addNode(AgentSchema::NODE_TOOL, 'custom_tool', 'Custom Tool', [
            'description' => 'A custom tool',
        ]);

        $nodes = $schema->getNodes();
        $customTool = $this->findNodeById($nodes, 'custom_tool');

        $this->assertNotNull($customTool);
        $this->assertSame('Custom Tool', $customTool['label']);
    }

    public function testAddEdge(): void
    {
        $schema = new AgentSchema('test', 'Test');

        $schema->addEdge('node_a', 'node_b', AgentSchema::EDGE_FLOW, 'Test connection');

        $edges = $schema->getEdges();

        $this->assertCount(1, $edges);
        $this->assertSame('node_a', $edges[0]['source']);
        $this->assertSame('node_b', $edges[0]['target']);
        $this->assertSame('Test connection', $edges[0]['label']);
    }

    public function testSetMetadata(): void
    {
        $schema = new AgentSchema('test', 'Test');

        $schema->setMetadata([
            'version' => '1.0.0',
            'environment' => 'production',
        ]);

        $array = $schema->toArray();

        $this->assertSame('1.0.0', $array['metadata']['version']);
        $this->assertSame('production', $array['metadata']['environment']);
    }

    public function testGetConfig(): void
    {
        $agent = $this->createTestAgent();
        $schema = AgentSchema::fromAgent($agent);

        $config = $schema->getConfig();

        $this->assertIsArray($config);
        $this->assertArrayHasKey('temperature', $config);
    }

    private function findNodeById(array $nodes, string $id): ?array
    {
        foreach ($nodes as $node) {
            if ($node['id'] === $id) {
                return $node;
            }
        }
        return null;
    }

    private function findEdge(array $edges, string $source, string $target): ?array
    {
        foreach ($edges as $edge) {
            if ($edge['source'] === $source && $edge['target'] === $target) {
                return $edge;
            }
        }
        return null;
    }

    private function createTestAgent(): Agent
    {
        $mock = new MockHandler([
            new GuzzleResponse(200, [], json_encode([
                'id' => 'chatcmpl-' . uniqid(),
                'object' => 'chat.completion',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello']]],
            ])),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOpenAI('test-key', 'gpt-4');
        $provider = new \AgentPHP\Providers\OpenAIProvider($config, $client);

        $agentConfig = new AgentConfig();
        $agentConfig->setName('Test Agent');

        return new Agent($provider, null, null, null, $agentConfig);
    }

    private function createTestAgentWithTools(): Agent
    {
        $mock = new MockHandler([
            new GuzzleResponse(200, [], json_encode([
                'id' => 'chatcmpl-' . uniqid(),
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello']]],
            ])),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOpenAI('test-key', 'gpt-4');
        $provider = new \AgentPHP\Providers\OpenAIProvider($config, $client);

        $agent = new Agent($provider);
        $agent->addTool(new TestCalculatorTool());
        $agent->addTool(new TestWeatherTool());

        return $agent;
    }

    private function createTestAgentWithReAct(): Agent
    {
        $mock = new MockHandler([
            new GuzzleResponse(200, [], json_encode([
                'id' => 'chatcmpl-' . uniqid(),
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello']]],
            ])),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOpenAI('test-key', 'gpt-4');
        $provider = new \AgentPHP\Providers\OpenAIProvider($config, $client);

        $agentConfig = new AgentConfig();
        $agentConfig->setReActMode(true);
        $agentConfig->setMaxReasoningSteps(5);

        return new Agent($provider, null, null, null, $agentConfig);
    }
}

/**
 * Test tool for calculator.
 */
class TestCalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Performs basic calculations';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'The math expression to evaluate',
            ],
        ],
        'required' => ['expression'],
    ];

    public function handle(array $arguments): mixed
    {
        return ['result' => 42];
    }
}

/**
 * Test tool for weather.
 */
class TestWeatherTool extends AbstractTool
{
    protected string $name = 'weather';
    protected string $description = 'Gets weather information';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'city' => [
                'type' => 'string',
                'description' => 'The city name',
            ],
        ],
        'required' => ['city'],
    ];

    public function handle(array $arguments): mixed
    {
        return ['temperature' => 25, 'condition' => 'sunny'];
    }
}

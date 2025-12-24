<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tracing;

use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Providers\ProviderConfig;
use AgentPHP\Tracing\AgentRegistry;
use AgentPHP\Tracing\AgentRegistration;
use AgentPHP\Tracing\AgentSchema;
use AgentPHP\Tracing\Exporters\HttpExporter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tracing\AgentRegistry
 */
class AgentRegistryTest extends TestCase
{
    private string $dashboardUrl = 'https://dashboard.example.com';

    public function testConstructor(): void
    {
        $registry = new AgentRegistry(
            $this->dashboardUrl,
            'test-api-key',
            'tenant-123'
        );

        $this->assertSame($this->dashboardUrl, $registry->getDashboardUrl());
        $this->assertSame('test-api-key', $registry->getApiKey());
        $this->assertSame('tenant-123', $registry->getTenantId());
    }

    public function testConstructorWithTrailingSlash(): void
    {
        $registry = new AgentRegistry(
            $this->dashboardUrl . '/',
            'test-api-key'
        );

        // Should remove trailing slash
        $this->assertSame($this->dashboardUrl, $registry->getDashboardUrl());
    }

    public function testFromEnvironment(): void
    {
        // Set environment variables
        $originalUrl = getenv('AGENTPHP_DASHBOARD_URL');
        $originalKey = getenv('AGENTPHP_API_KEY');
        $originalTenant = getenv('AGENTPHP_TENANT_ID');

        putenv('AGENTPHP_DASHBOARD_URL=https://test.dashboard.com');
        putenv('AGENTPHP_API_KEY=env-api-key');
        putenv('AGENTPHP_TENANT_ID=env-tenant-123');

        try {
            $registry = AgentRegistry::fromEnvironment();

            $this->assertSame('https://test.dashboard.com', $registry->getDashboardUrl());
            $this->assertSame('env-api-key', $registry->getApiKey());
            $this->assertSame('env-tenant-123', $registry->getTenantId());
        } finally {
            // Restore original values
            if ($originalUrl !== false) {
                putenv('AGENTPHP_DASHBOARD_URL=' . $originalUrl);
            } else {
                putenv('AGENTPHP_DASHBOARD_URL');
            }
            if ($originalKey !== false) {
                putenv('AGENTPHP_API_KEY=' . $originalKey);
            } else {
                putenv('AGENTPHP_API_KEY');
            }
            if ($originalTenant !== false) {
                putenv('AGENTPHP_TENANT_ID=' . $originalTenant);
            } else {
                putenv('AGENTPHP_TENANT_ID');
            }
        }
    }

    public function testRegister(): void
    {
        $mockClient = $this->createMockClient([
            new GuzzleResponse(200, [], json_encode([
                'agent_id' => 'agent_abc123',
                'trace_key' => 'trace-key-xyz',
                'dashboard_url' => 'https://dashboard.example.com/agents/agent_abc123',
                'trace_endpoint' => 'https://dashboard.example.com/api/v1/traces',
            ])),
        ]);

        $registry = new AgentRegistry(
            $this->dashboardUrl,
            'test-api-key',
            null,
            ['client' => $mockClient]
        );

        $agent = $this->createTestAgent();
        $registration = $registry->register($agent, [
            'project' => 'my-project',
            'environment' => 'development',
        ]);

        $this->assertInstanceOf(AgentRegistration::class, $registration);
        $this->assertNotEmpty($registration->getAgentId());
        $this->assertNotEmpty($registration->getTraceKey());
        $this->assertNotEmpty($registration->getDashboardUrl());
        $this->assertNotEmpty($registration->getTraceEndpoint());
    }

    public function testRegisterCachesResult(): void
    {
        $mockClient = $this->createMockClient([
            new GuzzleResponse(200, [], json_encode([
                'agent_id' => 'agent_cached',
                'trace_key' => 'cached-key',
            ])),
        ]);

        $registry = new AgentRegistry(
            $this->dashboardUrl,
            'test-api-key',
            null,
            ['client' => $mockClient]
        );

        $agent = $this->createTestAgent();

        // First registration
        $registration1 = $registry->register($agent);

        // Second registration should return cached result
        $registration2 = $registry->register($agent);

        $this->assertSame($registration1->getAgentId(), $registration2->getAgentId());
    }

    public function testCreateExporter(): void
    {
        $mockClient = $this->createMockClient([
            new GuzzleResponse(200, [], json_encode([
                'agent_id' => 'agent_exp',
                'trace_key' => 'exporter-key',
                'trace_endpoint' => 'https://dashboard.example.com/api/v1/traces',
            ])),
        ]);

        $registry = new AgentRegistry(
            $this->dashboardUrl,
            'test-api-key',
            null,
            ['client' => $mockClient]
        );

        $agent = $this->createTestAgent();
        $registration = $registry->register($agent);

        $exporter = $registry->createExporter($registration);

        $this->assertInstanceOf(HttpExporter::class, $exporter);
        // Agent ID is generated from agent config hash, not from API response
        $this->assertNotNull($exporter->getAgentId());
        $this->assertStringStartsWith('agent_', $exporter->getAgentId());
    }

    public function testGetNonExistentAgent(): void
    {
        $mockClient = $this->createMockClient([
            new GuzzleResponse(404, [], json_encode([
                'error' => 'Agent not found',
            ])),
        ]);

        $registry = new AgentRegistry(
            $this->dashboardUrl,
            'test-api-key',
            null,
            ['client' => $mockClient]
        );

        $result = $registry->get('non_existent_agent');

        $this->assertNull($result);
    }

    public function testList(): void
    {
        $mockClient = $this->createMockClient([
            new GuzzleResponse(200, [], json_encode([
                'agents' => [
                    ['agent_id' => 'agent_1', 'name' => 'Agent 1'],
                    ['agent_id' => 'agent_2', 'name' => 'Agent 2'],
                ],
            ])),
        ]);

        $registry = new AgentRegistry(
            $this->dashboardUrl,
            'test-api-key',
            null,
            ['client' => $mockClient]
        );

        $agents = $registry->list(['project' => 'my-project']);

        $this->assertCount(2, $agents);
        $this->assertSame('agent_1', $agents[0]['agent_id']);
    }

    public function testUnregister(): void
    {
        $mockClient = $this->createMockClient([
            new GuzzleResponse(200, [], json_encode([
                'success' => true,
            ])),
        ]);

        $registry = new AgentRegistry(
            $this->dashboardUrl,
            'test-api-key',
            null,
            ['client' => $mockClient]
        );

        $result = $registry->unregister('agent_to_remove');

        $this->assertTrue($result);
    }

    private function createMockClient(array $responses): Client
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        return new Client(['handler' => $handlerStack]);
    }

    private function createTestAgent(): Agent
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
        $agentConfig->setName('Test Agent');

        return new Agent($provider, null, null, null, $agentConfig);
    }
}

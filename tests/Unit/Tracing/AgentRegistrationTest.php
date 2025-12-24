<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tracing;

use AgentPHP\Tracing\AgentRegistration;
use AgentPHP\Tracing\AgentSchema;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tracing\AgentRegistration
 */
class AgentRegistrationTest extends TestCase
{
    public function testConstructor(): void
    {
        $schema = new AgentSchema('agent_test', 'Test Agent');

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key-123',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema,
            [
                'project' => 'my-project',
                'environment' => 'production',
            ]
        );

        $this->assertSame('agent_test', $registration->getAgentId());
        $this->assertSame('trace-key-123', $registration->getTraceKey());
        $this->assertSame('https://dashboard.example.com/agents/agent_test', $registration->getDashboardUrl());
        $this->assertSame('https://dashboard.example.com/api/v1/traces', $registration->getTraceEndpoint());
        $this->assertSame($schema, $registration->getSchema());
    }

    public function testGetData(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema,
            [
                'project' => 'my-project',
                'environment' => 'production',
                'version' => '1.2.0',
                'tags' => ['ai', 'chatbot'],
                'custom_field' => 'custom_value',
            ]
        );

        $this->assertSame('my-project', $registration->getProject());
        $this->assertSame('production', $registration->getEnvironment());
        $this->assertSame('1.2.0', $registration->getVersion());
        $this->assertSame(['ai', 'chatbot'], $registration->getTags());
        $this->assertSame('custom_value', $registration->get('custom_field'));
        $this->assertSame('default', $registration->get('non_existent', 'default'));
    }

    public function testIsValid(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $validRegistration = new AgentRegistration(
            'agent_test',
            'trace-key',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema
        );

        $this->assertTrue($validRegistration->isValid());

        $invalidRegistration = new AgentRegistration(
            '',
            '',
            'https://dashboard.example.com/agents/',
            'https://dashboard.example.com/api/v1/traces',
            $schema
        );

        $this->assertFalse($invalidRegistration->isValid());
    }

    public function testToExporterConfig(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key-xyz',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema,
            [
                'project' => 'my-project',
                'environment' => 'production',
                'version' => '1.0.0',
            ]
        );

        $config = $registration->toExporterConfig();

        $this->assertSame('https://dashboard.example.com/api/v1/traces', $config['endpoint']);
        $this->assertSame('trace-key-xyz', $config['api_key']);
        $this->assertSame('agent_test', $config['global_tags']['agent_id']);
        $this->assertSame('my-project', $config['global_tags']['project']);
        $this->assertSame('production', $config['global_tags']['environment']);
    }

    public function testToExporterConfigWithOverrides(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema
        );

        $config = $registration->toExporterConfig([
            'batch_size' => 100,
            'timeout' => 60,
        ]);

        $this->assertSame(100, $config['batch_size']);
        $this->assertSame(60, $config['timeout']);
    }

    public function testToArray(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema,
            ['project' => 'test']
        );

        $array = $registration->toArray();

        $this->assertArrayHasKey('agent_id', $array);
        $this->assertArrayHasKey('trace_key', $array);
        $this->assertArrayHasKey('dashboard_url', $array);
        $this->assertArrayHasKey('trace_endpoint', $array);
        $this->assertArrayHasKey('schema', $array);
        $this->assertArrayHasKey('data', $array);
        $this->assertArrayHasKey('registered_at', $array);
        $this->assertArrayHasKey('registered_at_iso', $array);

        $this->assertSame('agent_test', $array['agent_id']);
    }

    public function testToJson(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema
        );

        $json = $registration->toJson();

        $this->assertJson($json);

        $decoded = json_decode($json, true);
        $this->assertSame('agent_test', $decoded['agent_id']);
    }

    public function testJsonSerializable(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema
        );

        $json = json_encode($registration);

        $this->assertJson($json);
    }

    public function testToString(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema
        );

        $string = (string) $registration;

        $this->assertStringContainsString('agent_test', $string);
        $this->assertStringContainsString('Dashboard:', $string);
        $this->assertStringContainsString('Trace Endpoint:', $string);
    }

    public function testGetRegisteredAt(): void
    {
        $schema = new AgentSchema('agent_test', 'Test');
        $beforeCreation = time();

        $registration = new AgentRegistration(
            'agent_test',
            'trace-key',
            'https://dashboard.example.com/agents/agent_test',
            'https://dashboard.example.com/api/v1/traces',
            $schema
        );

        $afterCreation = time();

        $this->assertGreaterThanOrEqual($beforeCreation, $registration->getRegisteredAt());
        $this->assertLessThanOrEqual($afterCreation, $registration->getRegisteredAt());
    }
}

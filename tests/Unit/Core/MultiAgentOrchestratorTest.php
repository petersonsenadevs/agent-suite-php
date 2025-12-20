<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Core\MultiAgentOrchestrator;
use AgentPHP\Core\Response;
use AgentPHP\Exceptions\AgentException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Core\MultiAgentOrchestrator
 */
class MultiAgentOrchestratorTest extends TestCase
{
    public function testCreate(): void
    {
        $orchestrator = MultiAgentOrchestrator::create('test-orchestrator');

        $this->assertSame('test-orchestrator', $orchestrator->getName());
        $this->assertTrue($orchestrator->isEmpty());
    }

    public function testRegister(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $result = $orchestrator->register($agent, 'agent1');

        $this->assertSame($orchestrator, $result);
        $this->assertTrue($orchestrator->has('agent1'));
        $this->assertSame(1, $orchestrator->count());
    }

    public function testRegisterMany(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Response2');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->registerMany([
            'agent1' => $agent1,
            'agent2' => $agent2,
        ]);

        $this->assertSame(2, $orchestrator->count());
    }

    public function testUnregister(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');

        $result = $orchestrator->unregister('agent1');

        $this->assertSame($orchestrator, $result);
        $this->assertFalse($orchestrator->has('agent1'));
    }

    public function testGet(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');

        $this->assertSame($agent, $orchestrator->get('agent1'));
        $this->assertNull($orchestrator->get('nonexistent'));
    }

    public function testGetAgents(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Response2');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');

        $agents = $orchestrator->getAgents();

        $this->assertCount(2, $agents);
        $this->assertArrayHasKey('agent1', $agents);
        $this->assertArrayHasKey('agent2', $agents);
    }

    public function testGetAgentNames(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Response2');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');

        $names = $orchestrator->getAgentNames();

        $this->assertSame(['agent1', 'agent2'], $names);
    }

    public function testSetStrategy(): void
    {
        $orchestrator = MultiAgentOrchestrator::create();

        $result = $orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_RANDOM);

        $this->assertSame($orchestrator, $result);
        $this->assertSame(MultiAgentOrchestrator::STRATEGY_RANDOM, $orchestrator->getStrategy());
    }

    public function testSetInvalidStrategyThrowsException(): void
    {
        $orchestrator = MultiAgentOrchestrator::create();

        $this->expectException(InvalidArgumentException::class);

        $orchestrator->setStrategy('invalid_strategy');
    }

    public function testChatWithNoAgentsThrowsException(): void
    {
        $orchestrator = MultiAgentOrchestrator::create();

        $this->expectException(AgentException::class);

        $orchestrator->chat('Hello');
    }

    public function testChatRoundRobin(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Response2');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');
        $orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_ROUND_ROBIN);

        $response1 = $orchestrator->chat('Hello');
        $response2 = $orchestrator->chat('Hi');

        // Round robin alternates between agents
        $this->assertSame('Response1', $response1->getContent());
        $this->assertSame('Response2', $response2->getContent());
    }

    public function testChatRandom(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');
        $orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_RANDOM);

        $response = $orchestrator->chat('Hello');

        $this->assertSame('Response', $response->getContent());
    }

    public function testChatWithClassifier(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Technical response');
        $agent2 = $this->createMockAgent('Agent2', 'General response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'technical', ['technical', 'code']);
        $orchestrator->register($agent2, 'general', ['general', 'chat']);
        $orchestrator->setClassifier(function ($input) {
            if (strpos($input, 'code') !== false) {
                return 'technical';
            }

            return 'general';
        });

        $response = $orchestrator->chat('Help me with code');

        $this->assertSame('Technical response', $response->getContent());
    }

    public function testChatWithCustomRouter(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Response2');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');
        $orchestrator->setCustomRouter(function ($input, $agents) {
            return 'agent2'; // Always route to agent2
        });

        $response = $orchestrator->chat('Hello');

        $this->assertSame('Response2', $response->getContent());
    }

    public function testSetDefaultAgent(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Default response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');
        $orchestrator->setDefaultAgent('agent2');
        $orchestrator->setClassifier(fn ($input) => 'unknown');

        $response = $orchestrator->chat('Hello');

        $this->assertSame('Default response', $response->getContent());
    }

    public function testSetDefaultAgentThrowsOnInvalidName(): void
    {
        $orchestrator = MultiAgentOrchestrator::create();

        $this->expectException(InvalidArgumentException::class);

        $orchestrator->setDefaultAgent('nonexistent');
    }

    public function testChatSequential(): void
    {
        $provider1 = $this->createMock(ProviderInterface::class);
        $provider1->method('getName')->willReturn('test');
        $provider1->method('supportsTools')->willReturn(false);
        $provider1->method('chat')->willReturn(Response::text('First'));

        $provider2 = $this->createMock(ProviderInterface::class);
        $provider2->method('getName')->willReturn('test');
        $provider2->method('supportsTools')->willReturn(false);
        $provider2->method('chat')->willReturn(Response::text('Second'));

        $agent1 = new Agent($provider1);
        $agent2 = new Agent($provider2);

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');

        $responses = $orchestrator->chatSequential('Hello');

        $this->assertCount(2, $responses);
        $this->assertSame('First', $responses['agent1']->getContent());
        $this->assertSame('Second', $responses['agent2']->getContent());
    }

    public function testChatParallel(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Response2');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');

        $responses = $orchestrator->chatParallel('Hello');

        $this->assertCount(2, $responses);
        $this->assertArrayHasKey('agent1', $responses);
        $this->assertArrayHasKey('agent2', $responses);
    }

    public function testHandoff(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Handoff response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');

        $response = $orchestrator->handoff('agent1', 'agent2', 'Continue conversation');

        $this->assertSame('Handoff response', $response->getContent());
    }

    public function testHandoffThrowsOnInvalidTarget(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');

        $this->expectException(AgentException::class);

        $orchestrator->handoff('agent1', 'nonexistent', 'Hello');
    }

    public function testHistory(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');

        $orchestrator->chat('Hello');
        $orchestrator->chat('Hi');

        $history = $orchestrator->getHistory();

        $this->assertCount(2, $history);
        $this->assertSame('Hello', $history[0]['input']);
        $this->assertSame('Hi', $history[1]['input']);
    }

    public function testClearHistory(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');
        $orchestrator->chat('Hello');

        $result = $orchestrator->clearHistory();

        $this->assertSame($orchestrator, $result);
        $this->assertEmpty($orchestrator->getHistory());
    }

    public function testSetTrackHistory(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');
        $orchestrator->setTrackHistory(false);
        $orchestrator->chat('Hello');

        $this->assertEmpty($orchestrator->getHistory());
    }

    public function testSetMaxHistorySize(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');
        $orchestrator->setMaxHistorySize(2);

        $orchestrator->chat('1');
        $orchestrator->chat('2');
        $orchestrator->chat('3');

        $this->assertCount(2, $orchestrator->getHistory());
    }

    public function testCallbacks(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');
        $beforeCalled = false;
        $afterCalled = false;

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');
        $orchestrator->on('before_route', function () use (&$beforeCalled) {
            $beforeCalled = true;
        });
        $orchestrator->on('after_route', function () use (&$afterCalled) {
            $afterCalled = true;
        });

        $orchestrator->chat('Hello');

        $this->assertTrue($beforeCalled);
        $this->assertTrue($afterCalled);
    }

    public function testResetAll(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent, 'agent1');
        $orchestrator->chat('Hello');

        $result = $orchestrator->resetAll();

        $this->assertSame($orchestrator, $result);
        $this->assertEmpty($orchestrator->getHistory());
    }

    public function testGetStatistics(): void
    {
        $agent1 = $this->createMockAgent('Agent1', 'Response1');
        $agent2 = $this->createMockAgent('Agent2', 'Response2');

        $orchestrator = MultiAgentOrchestrator::create();
        $orchestrator->register($agent1, 'agent1');
        $orchestrator->register($agent2, 'agent2');
        $orchestrator->chat('Hello');
        $orchestrator->chat('Hi');

        $stats = $orchestrator->getStatistics();

        $this->assertSame(2, $stats['total_agents']);
        $this->assertSame(2, $stats['total_requests']);
        $this->assertArrayHasKey('agents', $stats);
    }

    public function testToArray(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create('test');
        $orchestrator->register($agent, 'agent1');

        $array = $orchestrator->toArray();

        $this->assertSame('test', $array['name']);
        $this->assertSame(MultiAgentOrchestrator::STRATEGY_ROUND_ROBIN, $array['strategy']);
        $this->assertSame(['agent1'], $array['agents']);
    }

    public function testJsonSerialize(): void
    {
        $agent = $this->createMockAgent('Agent1', 'Response');

        $orchestrator = MultiAgentOrchestrator::create('test');
        $orchestrator->register($agent, 'agent1');

        $json = json_encode($orchestrator);
        $decoded = json_decode($json, true);

        $this->assertSame('test', $decoded['name']);
    }

    public function testIsEmpty(): void
    {
        $orchestrator = MultiAgentOrchestrator::create();

        $this->assertTrue($orchestrator->isEmpty());

        $agent = $this->createMockAgent('Agent1', 'Response');
        $orchestrator->register($agent, 'agent1');

        $this->assertFalse($orchestrator->isEmpty());
    }

    private function createMockAgent(string $name, string $responseText): Agent
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getName')->willReturn('test');
        $provider->method('supportsTools')->willReturn(false);
        $provider->method('chat')->willReturn(Response::text($responseText));

        $config = new AgentConfig();
        $config->setName($name);

        return new Agent($provider, null, null, null, $config);
    }
}

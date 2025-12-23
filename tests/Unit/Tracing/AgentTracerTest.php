<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tracing;

use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Providers\ProviderConfig;
use AgentPHP\Tracing\AgentTracer;
use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\CallbackExporter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tracing\AgentTracer
 */
class AgentTracerTest extends TestCase
{
    private Tracer $tracer;
    private array $exportedSpans = [];

    protected function setUp(): void
    {
        // Reset tracer singleton
        Tracer::resetInstance();

        $this->tracer = Tracer::getInstance('test-service');
        $this->exportedSpans = [];

        // Add callback exporter to capture spans
        $this->tracer->addExporter(new CallbackExporter(
            function (Span $span) {
                $this->exportedSpans[] = $span;
            }
        ));
    }

    protected function tearDown(): void
    {
        $this->tracer->shutdown();
        Tracer::resetInstance();
    }

    public function testAttachReturnsAgentTracer(): void
    {
        $agent = $this->createMockAgent();

        $agentTracer = AgentTracer::attach($agent, $this->tracer);

        $this->assertInstanceOf(AgentTracer::class, $agentTracer);
    }

    public function testGetTracer(): void
    {
        $agent = $this->createMockAgent();

        $agentTracer = new AgentTracer($agent, $this->tracer);

        $this->assertSame($this->tracer, $agentTracer->getTracer());
    }

    public function testConstructorWithDefaultTracer(): void
    {
        $agent = $this->createMockAgent();

        $agentTracer = new AgentTracer($agent);

        $this->assertNotNull($agentTracer->getTracer());
    }

    public function testConstructorWithOptions(): void
    {
        $agent = $this->createMockAgent();

        $agentTracer = new AgentTracer($agent, $this->tracer, [
            'include_message_content' => false,
            'include_tool_arguments' => false,
            'include_tool_results' => false,
            'max_content_length' => 500,
        ]);

        $this->assertInstanceOf(AgentTracer::class, $agentTracer);
    }

    public function testGetCurrentChatSpanInitiallyNull(): void
    {
        $agent = $this->createMockAgent();

        $agentTracer = new AgentTracer($agent, $this->tracer);

        $this->assertNull($agentTracer->getCurrentChatSpan());
    }

    public function testChatCreatesSpan(): void
    {
        $agent = $this->createAgentWithMockProvider([
            $this->createChatResponse('Hello, how can I help?'),
        ]);

        // Attach tracer
        new AgentTracer($agent, $this->tracer);

        // Execute chat
        $response = $agent->chat('Hello');

        // Flush tracer
        $this->tracer->flush();

        // Verify span was created
        $this->assertNotEmpty($this->exportedSpans);

        $chatSpan = $this->findSpanByNamePattern('agent.chat');
        $this->assertNotNull($chatSpan);
        $this->assertSame(Span::KIND_AGENT, $chatSpan->getKind());
    }

    public function testChatSpanHasCorrectAttributes(): void
    {
        $agent = $this->createAgentWithMockProvider([
            $this->createChatResponse('Response content'),
        ]);

        new AgentTracer($agent, $this->tracer);

        $agent->chat('Test input');
        $this->tracer->flush();

        $chatSpan = $this->findSpanByNamePattern('agent.chat');
        $this->assertNotNull($chatSpan);

        $attributes = $chatSpan->getAttributes();
        $this->assertArrayHasKey('llm.provider', $attributes);
        $this->assertArrayHasKey('llm.model', $attributes);
        $this->assertArrayHasKey('agent.has_tools', $attributes);
    }

    public function testChatSpanIncludesEvents(): void
    {
        $agent = $this->createAgentWithMockProvider([
            $this->createChatResponse('Response'),
        ]);

        new AgentTracer($agent, $this->tracer);

        $agent->chat('Input message');
        $this->tracer->flush();

        $chatSpan = $this->findSpanByNamePattern('agent.chat');
        $this->assertNotNull($chatSpan);

        $events = $chatSpan->getEvents();
        $eventNames = array_column($events, 'name');

        $this->assertContains('chat.input', $eventNames);
        $this->assertContains('chat.output', $eventNames);
    }

    public function testChatSpanIncludesLLMTokens(): void
    {
        $agent = $this->createAgentWithMockProvider([
            $this->createChatResponseWithUsage('Response', 100, 50),
        ]);

        new AgentTracer($agent, $this->tracer);

        $agent->chat('Input');
        $this->tracer->flush();

        $chatSpan = $this->findSpanByNamePattern('agent.chat');
        $this->assertNotNull($chatSpan);

        // Check LLM attributes were set
        $attributes = $chatSpan->getAttributes();
        $this->assertArrayHasKey('llm.input_tokens', $attributes);
        $this->assertArrayHasKey('llm.output_tokens', $attributes);
    }

    public function testContentTruncation(): void
    {
        $agent = $this->createAgentWithMockProvider([
            $this->createChatResponse('Short response'),
        ]);

        new AgentTracer($agent, $this->tracer, [
            'max_content_length' => 10,
        ]);

        $longInput = str_repeat('a', 100);
        $agent->chat($longInput);
        $this->tracer->flush();

        $chatSpan = $this->findSpanByNamePattern('agent.chat');
        $events = $chatSpan->getEvents();

        $inputEvent = $this->findEventByName($events, 'chat.input');
        $this->assertNotNull($inputEvent);

        // Content should be truncated
        $content = $inputEvent['attributes']['input.content'] ?? '';
        $this->assertStringContainsString('[truncated]', $content);
    }

    public function testHideMessageContent(): void
    {
        $agent = $this->createAgentWithMockProvider([
            $this->createChatResponse('Response'),
        ]);

        new AgentTracer($agent, $this->tracer, [
            'include_message_content' => false,
        ]);

        $agent->chat('Secret input');
        $this->tracer->flush();

        $chatSpan = $this->findSpanByNamePattern('agent.chat');
        $events = $chatSpan->getEvents();

        $inputEvent = $this->findEventByName($events, 'chat.input');
        $this->assertNotNull($inputEvent);

        $content = $inputEvent['attributes']['input.content'] ?? '';
        $this->assertSame('[content hidden]', $content);
    }

    public function testErrorHandling(): void
    {
        // Create agent that will throw
        $mock = new MockHandler([
            new \RuntimeException('API Error'),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOpenAI('test-key', 'gpt-4');
        $provider = new \AgentPHP\Providers\OpenAIProvider($config, $client);

        $agentConfig = new AgentConfig();
        $agentConfig->setThrowOnError(false);

        $agent = new Agent($provider, null, null, null, $agentConfig);

        new AgentTracer($agent, $this->tracer);

        // Should not throw, error is handled
        $agent->chat('Test');
        $this->tracer->flush();

        // Verify error was recorded - might have error span or chat span with error
        $this->assertNotEmpty($this->exportedSpans);
    }

    public function testSpanStatusOnSuccess(): void
    {
        $agent = $this->createAgentWithMockProvider([
            $this->createChatResponse('Success response'),
        ]);

        new AgentTracer($agent, $this->tracer);

        $agent->chat('Test');
        $this->tracer->flush();

        $chatSpan = $this->findSpanByNamePattern('agent.chat');
        $this->assertNotNull($chatSpan);
        $this->assertSame(Span::STATUS_OK, $chatSpan->getStatus());
    }

    public function testMultipleChatCalls(): void
    {
        $agent = $this->createAgentWithMockProvider([
            $this->createChatResponse('First response'),
            $this->createChatResponse('Second response'),
        ]);

        new AgentTracer($agent, $this->tracer);

        $agent->chat('First input');
        $agent->chat('Second input');
        $this->tracer->flush();

        // Should have two chat spans
        $chatSpans = array_filter(
            $this->exportedSpans,
            fn(Span $s) => str_contains($s->getName(), 'agent.chat')
        );

        $this->assertCount(2, $chatSpans);
    }

    private function createMockAgent(): Agent
    {
        return $this->createAgentWithMockProvider([
            $this->createChatResponse('Mock response'),
        ]);
    }

    private function createAgentWithMockProvider(array $responses): Agent
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOpenAI('test-key', 'gpt-4');
        $provider = new \AgentPHP\Providers\OpenAIProvider($config, $client);

        return new Agent($provider);
    }

    private function createChatResponse(string $content): GuzzleResponse
    {
        return new GuzzleResponse(200, [], json_encode([
            'id' => 'chatcmpl-' . uniqid(),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'gpt-4',
            'choices' => [
                [
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => $content,
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 20,
                'total_tokens' => 30,
            ],
        ]));
    }

    private function createChatResponseWithUsage(
        string $content,
        int $promptTokens,
        int $completionTokens
    ): GuzzleResponse {
        return new GuzzleResponse(200, [], json_encode([
            'id' => 'chatcmpl-' . uniqid(),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'gpt-4',
            'choices' => [
                [
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => $content,
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
            'usage' => [
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $promptTokens + $completionTokens,
            ],
        ]));
    }

    private function findSpanByNamePattern(string $pattern): ?Span
    {
        foreach ($this->exportedSpans as $span) {
            if (str_contains($span->getName(), $pattern)) {
                return $span;
            }
        }
        return null;
    }

    private function findEventByName(array $events, string $name): ?array
    {
        foreach ($events as $event) {
            if ($event['name'] === $name) {
                return $event;
            }
        }
        return null;
    }
}

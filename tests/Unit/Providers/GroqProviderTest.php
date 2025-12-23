<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Providers\GroqProvider;
use AgentPHP\Providers\ProviderConfig;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\GroqProvider
 */
class GroqProviderTest extends TestCase
{
    public function testGetName(): void
    {
        $provider = $this->createProvider();

        $this->assertSame('groq', $provider->getName());
    }

    public function testCreate(): void
    {
        $provider = GroqProvider::create('gsk_test_key', 'llama-3.1-70b-versatile');

        $this->assertInstanceOf(GroqProvider::class, $provider);
        $this->assertSame('llama-3.1-70b-versatile', $provider->getModel());
    }

    public function testCreateWithDefaults(): void
    {
        $provider = GroqProvider::create('gsk_test_key');

        $this->assertInstanceOf(GroqProvider::class, $provider);
        $this->assertSame('llama-3.1-70b-versatile', $provider->getModel());
    }

    public function testChat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Hello from Groq!'),
        ]);

        $response = $provider->chat([
            Message::user('Hi'),
        ]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('Hello from Groq!', $response->getContent());
    }

    public function testChatWithArrayMessages(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response from Groq'),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => 'Hello'],
        ]);

        $this->assertSame('Response from Groq', $response->getContent());
    }

    public function testChatWithUsage(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response'),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => 'Hi'],
        ]);

        $usage = $response->getUsage();
        $this->assertNotNull($usage);
        $this->assertSame(10, $usage->getPromptTokens());
        $this->assertSame(20, $usage->getCompletionTokens());
        $this->assertSame(30, $usage->getTotalTokens());
    }

    public function testChatWithToolCalls(): void
    {
        $toolCalls = [
            [
                'id' => 'call_abc123',
                'type' => 'function',
                'function' => [
                    'name' => 'get_weather',
                    'arguments' => '{"location": "San Francisco"}',
                ],
            ],
        ];

        $provider = $this->createProvider([
            $this->createChatResponseWithTools('', $toolCalls),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => "What's the weather in San Francisco?"],
        ]);

        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(1, $response->getToolCalls());

        $toolCall = $response->getFirstToolCall();
        $this->assertSame('call_abc123', $toolCall->getId());
        $this->assertSame('get_weather', $toolCall->getName());
        $this->assertSame('San Francisco', $toolCall->getArgument('location'));
    }

    public function testChatWithOptions(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Creative response'),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Be creative']],
            [
                'temperature' => 0.9,
                'max_tokens' => 500,
                'top_p' => 0.95,
                'seed' => 42,
            ]
        );

        $this->assertSame('Creative response', $response->getContent());
    }

    public function testChatWithSystemMessage(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Helpful response'),
        ]);

        $response = $provider->chat([
            Message::system('You are a helpful assistant'),
            Message::user('Hello'),
        ]);

        $this->assertSame('Helpful response', $response->getContent());
    }

    public function testFinishReasonStop(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Done', 'stop'),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $this->assertSame(Response::FINISH_STOP, $response->getFinishReason());
        $this->assertTrue($response->isComplete());
    }

    public function testFinishReasonLength(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Truncated...', 'length'),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $this->assertSame(Response::FINISH_LENGTH, $response->getFinishReason());
        $this->assertTrue($response->isTruncated());
    }

    public function testFinishReasonToolCalls(): void
    {
        $toolCalls = [
            [
                'id' => 'call_1',
                'type' => 'function',
                'function' => ['name' => 'test', 'arguments' => '{}'],
            ],
        ];

        $provider = $this->createProvider([
            $this->createChatResponseWithTools('', $toolCalls, 'tool_calls'),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Use tool']]);

        $this->assertSame(Response::FINISH_TOOL_CALLS, $response->getFinishReason());
        $this->assertTrue($response->requiresToolExecution());
    }

    public function testMetadataInResponse(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'id' => 'chatcmpl-groq-123',
                'created' => 1234567890,
                'model' => 'llama-3.1-70b-versatile',
                'system_fingerprint' => 'fp_groq_123',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Hi'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 10,
                    'completion_tokens' => 20,
                    'total_tokens' => 30,
                ],
            ])),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $metadata = $response->getMetadata();
        $this->assertSame('chatcmpl-groq-123', $metadata->get('id'));
        $this->assertSame(1234567890, $metadata->get('created'));
        $this->assertSame('fp_groq_123', $metadata->get('system_fingerprint'));
    }

    public function testSupportsToolsForLlama31_70b(): void
    {
        $config = ProviderConfig::forGroq('gsk_test', 'llama-3.1-70b-versatile');
        $provider = new GroqProvider($config);

        $this->assertTrue($provider->supportsTools());
    }

    public function testSupportsToolsForLlama31_8b(): void
    {
        $config = ProviderConfig::forGroq('gsk_test', 'llama-3.1-8b-instant');
        $provider = new GroqProvider($config);

        $this->assertTrue($provider->supportsTools());
    }

    public function testSupportsToolsForMixtral(): void
    {
        $config = ProviderConfig::forGroq('gsk_test', 'mixtral-8x7b-32768');
        $provider = new GroqProvider($config);

        $this->assertTrue($provider->supportsTools());
    }

    public function testSupportsToolsForToolUsePreview(): void
    {
        $config = ProviderConfig::forGroq('gsk_test', 'llama3-groq-70b-8192-tool-use-preview');
        $provider = new GroqProvider($config);

        $this->assertTrue($provider->supportsTools());
    }

    public function testDoesNotSupportToolsForGemma(): void
    {
        $config = ProviderConfig::forGroq('gsk_test', 'gemma2-9b-it');
        $provider = new GroqProvider($config);

        $this->assertFalse($provider->supportsTools());
    }

    public function testSupportsFunctionCalling(): void
    {
        $provider = $this->createProvider();

        $this->assertTrue($provider->supportsFunctionCalling());
    }

    public function testListModels(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'data' => [
                    ['id' => 'llama-3.1-70b-versatile', 'object' => 'model'],
                    ['id' => 'llama-3.1-8b-instant', 'object' => 'model'],
                    ['id' => 'mixtral-8x7b-32768', 'object' => 'model'],
                ],
            ])),
        ]);

        $models = $provider->listModels();

        $this->assertCount(3, $models);
        $this->assertSame('llama-3.1-70b-versatile', $models[0]['id']);
    }

    public function testGetRecommendedModels(): void
    {
        $models = GroqProvider::getRecommendedModels();

        $this->assertIsArray($models);
        $this->assertNotEmpty($models);

        // Check first model has required fields
        $this->assertArrayHasKey('id', $models[0]);
        $this->assertArrayHasKey('name', $models[0]);
        $this->assertArrayHasKey('context_window', $models[0]);
        $this->assertArrayHasKey('description', $models[0]);
    }

    public function testChatWithToolResultMessage(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('The weather is sunny'),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => 'What is the weather?'],
            [
                'role' => 'assistant',
                'content' => null,
                'tool_calls' => [
                    [
                        'id' => 'call_1',
                        'type' => 'function',
                        'function' => ['name' => 'weather', 'arguments' => '{}'],
                    ],
                ],
            ],
            [
                'role' => 'tool',
                'content' => '{"temperature": 25, "condition": "sunny"}',
                'tool_call_id' => 'call_1',
            ],
        ]);

        $this->assertSame('The weather is sunny', $response->getContent());
    }

    public function testChatWithJsonResponseFormat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('{"name": "test", "value": 123}'),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Return JSON']],
            ['response_format' => ['type' => 'json_object']]
        );

        $content = $response->getContent();
        $decoded = json_decode($content, true);
        $this->assertIsArray($decoded);
    }

    public function testChatWithFrequencyPenalty(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response'),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Hi']],
            [
                'frequency_penalty' => 0.5,
                'presence_penalty' => 0.5,
            ]
        );

        $this->assertSame('Response', $response->getContent());
    }

    public function testChatWithStopSequences(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response until stop'),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Hi']],
            ['stop' => ['END', 'STOP']]
        );

        $this->assertSame('Response until stop', $response->getContent());
    }

    private function createProvider(array $responses = []): GroqProvider
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forGroq('gsk_test_key', 'llama-3.1-70b-versatile');

        return new GroqProvider($config, $client);
    }

    private function createChatResponse(
        string $content = 'Hello',
        string $finishReason = 'stop'
    ): GuzzleResponse {
        return new GuzzleResponse(200, [], json_encode([
            'id' => 'chatcmpl-groq-' . uniqid(),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'llama-3.1-70b-versatile',
            'choices' => [
                [
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => $content,
                    ],
                    'finish_reason' => $finishReason,
                ],
            ],
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 20,
                'total_tokens' => 30,
            ],
        ]));
    }

    private function createChatResponseWithTools(
        string $content,
        array $toolCalls,
        string $finishReason = 'tool_calls'
    ): GuzzleResponse {
        return new GuzzleResponse(200, [], json_encode([
            'id' => 'chatcmpl-groq-' . uniqid(),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'llama-3.1-70b-versatile',
            'choices' => [
                [
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => $content ?: null,
                        'tool_calls' => $toolCalls,
                    ],
                    'finish_reason' => $finishReason,
                ],
            ],
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 20,
                'total_tokens' => 30,
            ],
        ]));
    }
}

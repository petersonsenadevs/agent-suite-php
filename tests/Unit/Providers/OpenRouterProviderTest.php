<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Providers\OpenRouterProvider;
use AgentPHP\Providers\ProviderConfig;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\OpenRouterProvider
 */
class OpenRouterProviderTest extends TestCase
{
    public function testGetName(): void
    {
        $provider = $this->createProvider();

        $this->assertSame('openrouter', $provider->getName());
    }

    public function testCreate(): void
    {
        $provider = OpenRouterProvider::create('sk_test_key', 'openai/gpt-4');

        $this->assertInstanceOf(OpenRouterProvider::class, $provider);
        $this->assertSame('openai/gpt-4', $provider->getModel());
    }

    public function testCreateWithDefaults(): void
    {
        $provider = OpenRouterProvider::create('sk_test_key');

        $this->assertInstanceOf(OpenRouterProvider::class, $provider);
        $this->assertSame('openai/gpt-4-turbo', $provider->getModel());
    }

    public function testChat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Hello from OpenRouter!'),
        ]);

        $response = $provider->chat([
            Message::user('Hi'),
        ]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('Hello from OpenRouter!', $response->getContent());
    }

    public function testChatWithArrayMessages(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response from OpenRouter'),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => 'Hello'],
        ]);

        $this->assertSame('Response from OpenRouter', $response->getContent());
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
                'id' => 'chatcmpl-openrouter-123',
                'created' => 1234567890,
                'model' => 'openai/gpt-4',
                'system_fingerprint' => 'fp_openrouter_123',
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
        $this->assertSame('chatcmpl-openrouter-123', $metadata->get('id'));
        $this->assertSame(1234567890, $metadata->get('created'));
        $this->assertSame('fp_openrouter_123', $metadata->get('system_fingerprint'));
    }

    public function testSupportsTools(): void
    {
        $provider = $this->createProvider();

        $this->assertTrue($provider->supportsTools());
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
                    ['id' => 'openai/gpt-4', 'object' => 'model'],
                    ['id' => 'anthropic/claude-3-opus', 'object' => 'model'],
                    ['id' => 'google/gemini-pro', 'object' => 'model'],
                ],
            ])),
        ]);

        $models = $provider->listModels();

        $this->assertCount(3, $models);
        $this->assertSame('openai/gpt-4', $models[0]['id']);
    }

    public function testGetRecommendedModels(): void
    {
        $models = OpenRouterProvider::getRecommendedModels();

        $this->assertIsArray($models);
        $this->assertNotEmpty($models);

        // Check first model has required fields
        $this->assertArrayHasKey('id', $models[0]);
        $this->assertArrayHasKey('name', $models[0]);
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

    public function testChatWithProviderRouting(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response via routing'),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Hi']],
            [
                'provider' => [
                    'allow_fallbacks' => true,
                    'data_collection' => 'deny',
                ],
            ]
        );

        $this->assertSame('Response via routing', $response->getContent());
    }

    public function testChatWithMultipleModels(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response with fallback'),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Hi']],
            [
                'models' => ['openai/gpt-4', 'anthropic/claude-3-opus'],
            ]
        );

        $this->assertSame('Response with fallback', $response->getContent());
    }

    private function createProvider(array $responses = []): OpenRouterProvider
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOpenRouter('sk_test_key', 'openai/gpt-4-turbo');

        return new OpenRouterProvider($config, $client);
    }

    private function createChatResponse(
        string $content = 'Hello',
        string $finishReason = 'stop'
    ): GuzzleResponse {
        return new GuzzleResponse(200, [], json_encode([
            'id' => 'chatcmpl-openrouter-' . uniqid(),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'openai/gpt-4-turbo',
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
            'id' => 'chatcmpl-openrouter-' . uniqid(),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'openai/gpt-4-turbo',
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

<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Providers\OpenAIProvider;
use AgentPHP\Providers\ProviderConfig;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\OpenAIProvider
 */
class OpenAIProviderTest extends TestCase
{
    public function testGetName(): void
    {
        $provider = $this->createProvider();

        $this->assertSame('openai', $provider->getName());
    }

    public function testCreate(): void
    {
        $provider = OpenAIProvider::create('sk-test', 'gpt-4-turbo', 'org-123');

        $this->assertInstanceOf(OpenAIProvider::class, $provider);
        $this->assertSame('gpt-4-turbo', $provider->getModel());
    }

    public function testChat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Hello from GPT-4'),
        ]);

        $response = $provider->chat([
            Message::user('Hi'),
        ]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('Hello from GPT-4', $response->getContent());
        $this->assertSame('gpt-4', $response->getModel());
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
                'id' => 'call_123',
                'type' => 'function',
                'function' => [
                    'name' => 'get_weather',
                    'arguments' => '{"location": "New York"}',
                ],
            ],
        ];

        $provider = $this->createProvider([
            $this->createChatResponse('', 'tool_calls', $toolCalls),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => "What's the weather in New York?"],
        ]);

        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(1, $response->getToolCalls());

        $toolCall = $response->getFirstToolCall();
        $this->assertSame('call_123', $toolCall->getId());
        $this->assertSame('get_weather', $toolCall->getName());
        $this->assertSame('New York', $toolCall->getArgument('location'));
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
            ]
        );

        $this->assertSame('Creative response', $response->getContent());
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
            $this->createChatResponse('', 'tool_calls', $toolCalls),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Use tool']]);

        $this->assertSame(Response::FINISH_TOOL_CALLS, $response->getFinishReason());
        $this->assertTrue($response->requiresToolExecution());
    }

    public function testMetadataInResponse(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'id' => 'chatcmpl-abc123',
                'created' => 1234567890,
                'model' => 'gpt-4',
                'system_fingerprint' => 'fp_123',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Hi'],
                        'finish_reason' => 'stop',
                    ],
                ],
            ])),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $metadata = $response->getMetadata();
        $this->assertSame('chatcmpl-abc123', $metadata->get('id'));
        $this->assertSame(1234567890, $metadata->get('created'));
        $this->assertSame('fp_123', $metadata->get('system_fingerprint'));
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

    public function testSetToolsAndChat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Using tool'),
        ]);

        $provider->setTools([
            [
                'name' => 'calculator',
                'description' => 'Calculate math',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'expression' => ['type' => 'string'],
                    ],
                ],
            ],
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Calculate 2+2']]);

        $this->assertSame('Using tool', $response->getContent());
    }

    public function testChatWithMessageObjects(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response to message'),
        ]);

        $response = $provider->chat([
            Message::system('You are helpful'),
            Message::user('Hello'),
        ]);

        $this->assertSame('Response to message', $response->getContent());
    }

    private function createProvider(array $responses = []): OpenAIProvider
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOpenAI('sk-test-key', 'gpt-4');

        return new OpenAIProvider($config, $client);
    }

    private function createChatResponse(
        string $content = 'Hello',
        string $finishReason = 'stop',
        array $toolCalls = []
    ): GuzzleResponse {
        $messageData = [
            'role' => 'assistant',
            'content' => $content,
        ];

        if (!empty($toolCalls)) {
            $messageData['tool_calls'] = $toolCalls;
        }

        return new GuzzleResponse(200, [], json_encode([
            'id' => 'chatcmpl-123',
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'gpt-4',
            'choices' => [
                [
                    'index' => 0,
                    'message' => $messageData,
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

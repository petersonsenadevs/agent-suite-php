<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Providers\AnthropicProvider;
use AgentPHP\Providers\ProviderConfig;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\AnthropicProvider
 */
class AnthropicProviderTest extends TestCase
{
    private function createProvider(array $responses = []): AnthropicProvider
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forAnthropic('sk-ant-test-key', 'claude-3-sonnet-20240229');

        return new AnthropicProvider($config, $client);
    }

    private function createChatResponse(
        string $content = 'Hello',
        string $stopReason = 'end_turn',
        array $toolUse = []
    ): GuzzleResponse {
        $contentBlocks = [];

        if (!empty($content)) {
            $contentBlocks[] = [
                'type' => 'text',
                'text' => $content,
            ];
        }

        foreach ($toolUse as $tool) {
            $contentBlocks[] = array_merge(['type' => 'tool_use'], $tool);
        }

        return new GuzzleResponse(200, [], json_encode([
            'id' => 'msg_123',
            'type' => 'message',
            'role' => 'assistant',
            'content' => $contentBlocks,
            'model' => 'claude-3-sonnet-20240229',
            'stop_reason' => $stopReason,
            'usage' => [
                'input_tokens' => 15,
                'output_tokens' => 25,
            ],
        ]));
    }

    public function testGetName(): void
    {
        $provider = $this->createProvider();

        $this->assertSame('anthropic', $provider->getName());
    }

    public function testCreate(): void
    {
        $provider = AnthropicProvider::create('sk-ant-test', 'claude-3-opus-20240229', '2024-01-01');

        $this->assertInstanceOf(AnthropicProvider::class, $provider);
        $this->assertSame('claude-3-opus-20240229', $provider->getModel());
    }

    public function testChat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Hello from Claude'),
        ]);

        $response = $provider->chat([
            Message::user('Hi'),
        ]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('Hello from Claude', $response->getContent());
        $this->assertSame('claude-3-sonnet-20240229', $response->getModel());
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
        $this->assertSame(15, $usage->getPromptTokens());
        $this->assertSame(25, $usage->getCompletionTokens());
    }

    public function testChatWithToolUse(): void
    {
        $toolUse = [
            [
                'id' => 'toolu_123',
                'name' => 'get_weather',
                'input' => ['location' => 'Paris'],
            ],
        ];

        $provider = $this->createProvider([
            $this->createChatResponse('', 'tool_use', $toolUse),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => "What's the weather in Paris?"],
        ]);

        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(1, $response->getToolCalls());

        $toolCall = $response->getFirstToolCall();
        $this->assertSame('toolu_123', $toolCall->getId());
        $this->assertSame('get_weather', $toolCall->getName());
        $this->assertSame('Paris', $toolCall->getArgument('location'));
    }

    public function testFinishReasonEndTurn(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Done', 'end_turn'),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $this->assertSame(Response::FINISH_STOP, $response->getFinishReason());
        $this->assertTrue($response->isComplete());
    }

    public function testFinishReasonMaxTokens(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Truncated...', 'max_tokens'),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $this->assertSame(Response::FINISH_LENGTH, $response->getFinishReason());
        $this->assertTrue($response->isTruncated());
    }

    public function testFinishReasonToolUse(): void
    {
        $toolUse = [
            ['id' => 'tool_1', 'name' => 'test', 'input' => []],
        ];

        $provider = $this->createProvider([
            $this->createChatResponse('', 'tool_use', $toolUse),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Use tool']]);

        $this->assertSame(Response::FINISH_TOOL_CALLS, $response->getFinishReason());
        $this->assertTrue($response->requiresToolExecution());
    }

    public function testMetadataInResponse(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'id' => 'msg_abc123',
                'type' => 'message',
                'role' => 'assistant',
                'content' => [['type' => 'text', 'text' => 'Hi']],
                'model' => 'claude-3-sonnet-20240229',
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ])),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $metadata = $response->getMetadata();
        $this->assertSame('msg_abc123', $metadata->get('id'));
        $this->assertSame('message', $metadata->get('type'));
    }

    public function testSupportsTools(): void
    {
        $provider = $this->createProvider();

        $this->assertTrue($provider->supportsTools());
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
                'input_schema' => [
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

    public function testChatWithMultipleContentBlocks(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'id' => 'msg_123',
                'type' => 'message',
                'role' => 'assistant',
                'content' => [
                    ['type' => 'text', 'text' => 'First part. '],
                    ['type' => 'text', 'text' => 'Second part.'],
                ],
                'model' => 'claude-3-sonnet-20240229',
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 15],
            ])),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $this->assertSame('First part. Second part.', $response->getContent());
    }

    public function testChatWithMixedContentBlocks(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'id' => 'msg_123',
                'type' => 'message',
                'role' => 'assistant',
                'content' => [
                    ['type' => 'text', 'text' => 'Let me check. '],
                    ['type' => 'tool_use', 'id' => 'tool_1', 'name' => 'search', 'input' => ['q' => 'test']],
                ],
                'model' => 'claude-3-sonnet-20240229',
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 15],
            ])),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Search for test']]);

        $this->assertSame('Let me check. ', $response->getContent());
        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(1, $response->getToolCalls());
    }
}

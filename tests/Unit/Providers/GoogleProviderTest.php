<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Providers\GoogleProvider;
use AgentPHP\Providers\ProviderConfig;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\GoogleProvider
 */
class GoogleProviderTest extends TestCase
{
    public function testGetName(): void
    {
        $provider = $this->createProvider();

        $this->assertSame('google', $provider->getName());
    }

    public function testCreate(): void
    {
        $provider = GoogleProvider::create('api-key', 'gemini-pro-vision');

        $this->assertInstanceOf(GoogleProvider::class, $provider);
        $this->assertSame('gemini-pro-vision', $provider->getModel());
    }

    public function testChat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Hello from Gemini'),
        ]);

        $response = $provider->chat([
            Message::user('Hi'),
        ]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('Hello from Gemini', $response->getContent());
        $this->assertSame('gemini-pro', $response->getModel());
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
        $this->assertSame(12, $usage->getPromptTokens());
        $this->assertSame(18, $usage->getCompletionTokens());
    }

    public function testChatWithFunctionCall(): void
    {
        $functionCalls = [
            [
                'name' => 'get_weather',
                'args' => ['location' => 'Tokyo'],
            ],
        ];

        $provider = $this->createProvider([
            $this->createChatResponse('', 'TOOL_CALL', $functionCalls),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => "What's the weather in Tokyo?"],
        ]);

        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(1, $response->getToolCalls());

        $toolCall = $response->getFirstToolCall();
        $this->assertSame('get_weather', $toolCall->getName());
        $this->assertSame('Tokyo', $toolCall->getArgument('location'));
    }

    public function testFinishReasonStop(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Done', 'STOP'),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $this->assertSame(Response::FINISH_STOP, $response->getFinishReason());
        $this->assertTrue($response->isComplete());
    }

    public function testFinishReasonMaxTokens(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Truncated...', 'MAX_TOKENS'),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $this->assertSame(Response::FINISH_LENGTH, $response->getFinishReason());
        $this->assertTrue($response->isTruncated());
    }

    public function testFinishReasonSafety(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('', 'SAFETY'),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Bad content']]);

        $this->assertSame(Response::FINISH_CONTENT_FILTER, $response->getFinishReason());
    }

    public function testFinishReasonToolCall(): void
    {
        $functionCalls = [
            ['name' => 'test', 'args' => []],
        ];

        $provider = $this->createProvider([
            $this->createChatResponse('', 'TOOL_CALL', $functionCalls),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Use tool']]);

        $this->assertSame(Response::FINISH_TOOL_CALLS, $response->getFinishReason());
        $this->assertTrue($response->requiresToolExecution());
    }

    public function testSupportsTools(): void
    {
        $provider = $this->createProvider();

        $this->assertTrue($provider->supportsTools());
    }

    public function testSetToolsAndChat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Using function'),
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

        $this->assertSame('Using function', $response->getContent());
    }

    public function testChatWithMultipleFunctionCalls(): void
    {
        $functionCalls = [
            ['name' => 'get_weather', 'args' => ['location' => 'Paris']],
            ['name' => 'get_time', 'args' => ['timezone' => 'Europe/Paris']],
        ];

        $provider = $this->createProvider([
            $this->createChatResponse('', 'TOOL_CALL', $functionCalls),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => 'Weather and time in Paris'],
        ]);

        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(2, $response->getToolCalls());
    }

    public function testChatWithMixedContent(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Let me search. '],
                                ['functionCall' => ['name' => 'search', 'args' => ['q' => 'test']]],
                            ],
                            'role' => 'model',
                        ],
                        'finishReason' => 'TOOL_CALL',
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 10,
                    'candidatesTokenCount' => 15,
                ],
            ])),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Search for test']]);

        $this->assertSame('Let me search. ', $response->getContent());
        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(1, $response->getToolCalls());
    }

    public function testMetadataInResponse(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [['text' => 'Hi']],
                            'role' => 'model',
                        ],
                        'finishReason' => 'STOP',
                        'safetyRatings' => [
                            ['category' => 'HARM_CATEGORY_HARASSMENT', 'probability' => 'LOW'],
                        ],
                        'citationMetadata' => ['citations' => []],
                    ],
                ],
                'usageMetadata' => ['promptTokenCount' => 5, 'candidatesTokenCount' => 3],
            ])),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $metadata = $response->getMetadata();
        $this->assertNotNull($metadata->get('safety_ratings'));
    }

    private function createProvider(array $responses = []): GoogleProvider
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forGoogle('google-api-key', 'gemini-pro');

        return new GoogleProvider($config, $client);
    }

    private function createChatResponse(
        string $content = 'Hello',
        string $finishReason = 'STOP',
        array $functionCalls = []
    ): GuzzleResponse {
        $parts = [];

        if (!empty($content)) {
            $parts[] = ['text' => $content];
        }

        foreach ($functionCalls as $fc) {
            $parts[] = ['functionCall' => $fc];
        }

        return new GuzzleResponse(200, [], json_encode([
            'candidates' => [
                [
                    'content' => [
                        'parts' => $parts,
                        'role' => 'model',
                    ],
                    'finishReason' => $finishReason,
                    'safetyRatings' => [],
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 12,
                'candidatesTokenCount' => 18,
                'totalTokenCount' => 30,
            ],
        ]));
    }
}

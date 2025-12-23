<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Providers\OllamaProvider;
use AgentPHP\Providers\ProviderConfig;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\OllamaProvider
 */
class OllamaProviderTest extends TestCase
{
    public function testGetName(): void
    {
        $provider = $this->createProvider();

        $this->assertSame('ollama', $provider->getName());
    }

    public function testCreate(): void
    {
        $provider = OllamaProvider::create('llama3.1', 'http://localhost:11434');

        $this->assertInstanceOf(OllamaProvider::class, $provider);
        $this->assertSame('llama3.1', $provider->getModel());
    }

    public function testCreateWithDefaults(): void
    {
        $provider = OllamaProvider::create();

        $this->assertInstanceOf(OllamaProvider::class, $provider);
        $this->assertSame('llama3.1', $provider->getModel());
    }

    public function testCreateWithCustomBaseUrl(): void
    {
        $provider = OllamaProvider::create('mistral', 'http://custom:8080');

        $this->assertInstanceOf(OllamaProvider::class, $provider);
        $this->assertSame('mistral', $provider->getModel());
    }

    public function testChat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Hello from Llama!'),
        ]);

        $response = $provider->chat([
            Message::user('Hi'),
        ]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('Hello from Llama!', $response->getContent());
    }

    public function testChatWithArrayMessages(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response from Ollama'),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => 'Hello'],
        ]);

        $this->assertSame('Response from Ollama', $response->getContent());
    }

    public function testChatWithUsage(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response', 100, 50),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => 'Hi'],
        ]);

        $usage = $response->getUsage();
        $this->assertNotNull($usage);
        $this->assertSame(100, $usage->getPromptTokens());
        $this->assertSame(50, $usage->getCompletionTokens());
        $this->assertSame(150, $usage->getTotalTokens());
    }

    public function testChatWithToolCalls(): void
    {
        $toolCalls = [
            [
                'id' => 'call_123',
                'function' => [
                    'name' => 'get_weather',
                    'arguments' => ['location' => 'Madrid'],
                ],
            ],
        ];

        $provider = $this->createProvider([
            $this->createChatResponseWithTools('', $toolCalls),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => "What's the weather in Madrid?"],
        ]);

        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(1, $response->getToolCalls());

        $toolCall = $response->getFirstToolCall();
        $this->assertSame('call_123', $toolCall->getId());
        $this->assertSame('get_weather', $toolCall->getName());
        $this->assertSame('Madrid', $toolCall->getArgument('location'));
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
                'top_k' => 40,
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

    public function testMetadataInResponse(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'model' => 'llama3.1',
                'created_at' => '2024-01-01T00:00:00Z',
                'done' => true,
                'done_reason' => 'stop',
                'total_duration' => 1000000000,
                'load_duration' => 100000000,
                'prompt_eval_duration' => 200000000,
                'eval_duration' => 700000000,
                'message' => [
                    'role' => 'assistant',
                    'content' => 'Hello!',
                ],
            ])),
        ]);

        $response = $provider->chat([['role' => 'user', 'content' => 'Hi']]);

        $metadata = $response->getMetadata();
        $this->assertSame('llama3.1', $metadata->get('model'));
        $this->assertTrue($metadata->get('done'));
        $this->assertSame('stop', $metadata->get('done_reason'));
    }

    public function testSupportsToolsForLlama31(): void
    {
        $config = ProviderConfig::forOllama('llama3.1');
        $provider = new OllamaProvider($config);

        $this->assertTrue($provider->supportsTools());
    }

    public function testSupportsToolsForMistral(): void
    {
        $config = ProviderConfig::forOllama('mistral');
        $provider = new OllamaProvider($config);

        $this->assertTrue($provider->supportsTools());
    }

    public function testSupportsToolsForMixtral(): void
    {
        $config = ProviderConfig::forOllama('mixtral-8x7b');
        $provider = new OllamaProvider($config);

        $this->assertTrue($provider->supportsTools());
    }

    public function testDoesNotSupportToolsForUnsupportedModel(): void
    {
        $config = ProviderConfig::forOllama('phi');
        $provider = new OllamaProvider($config);

        $this->assertFalse($provider->supportsTools());
    }

    public function testListModels(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'models' => [
                    ['name' => 'llama3.1', 'size' => 4000000000],
                    ['name' => 'mistral', 'size' => 4000000000],
                ],
            ])),
        ]);

        $models = $provider->listModels();

        $this->assertCount(2, $models);
        $this->assertSame('llama3.1', $models[0]['name']);
        $this->assertSame('mistral', $models[1]['name']);
    }

    public function testShowModel(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'modelfile' => 'FROM llama3.1',
                'parameters' => 'temperature 0.7',
                'template' => '{{ .Prompt }}',
            ])),
        ]);

        $info = $provider->showModel('llama3.1');

        $this->assertArrayHasKey('modelfile', $info);
        $this->assertArrayHasKey('parameters', $info);
    }

    public function testEmbeddings(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'embedding' => [0.1, 0.2, 0.3, 0.4, 0.5],
            ])),
        ]);

        $embedding = $provider->embeddings('Hello world');

        $this->assertCount(5, $embedding);
        $this->assertSame(0.1, $embedding[0]);
    }

    public function testIsAvailableReturnsTrueWhenServerResponds(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], 'Ollama is running'),
        ]);

        $this->assertTrue($provider->isAvailable());
    }

    public function testIsAvailableReturnsFalseOnError(): void
    {
        $mock = new MockHandler([
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('GET', 'http://localhost:11434')
            ),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOllama('llama3.1');
        $provider = new OllamaProvider($config, $client);

        $this->assertFalse($provider->isAvailable());
    }

    public function testPullModel(): void
    {
        $provider = $this->createProvider([
            new GuzzleResponse(200, [], json_encode([
                'status' => 'success',
            ])),
        ]);

        $result = $provider->pullModel('llama3.1');

        $this->assertArrayHasKey('status', $result);
        $this->assertSame('success', $result['status']);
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
                'content' => '',
                'tool_calls' => [
                    ['id' => 'call_1', 'function' => ['name' => 'weather', 'arguments' => '{}']],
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

    public function testChatWithJsonFormat(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('{"name": "John", "age": 30}'),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Return user as JSON']],
            ['format' => 'json']
        );

        $this->assertStringContainsString('John', $response->getContent());
    }

    public function testChatWithKeepAlive(): void
    {
        $provider = $this->createProvider([
            $this->createChatResponse('Response'),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Hi']],
            ['keep_alive' => '5m']
        );

        $this->assertSame('Response', $response->getContent());
    }

    private function createProvider(array $responses = []): OllamaProvider
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = ProviderConfig::forOllama('llama3.1', 'http://localhost:11434');

        return new OllamaProvider($config, $client);
    }

    private function createChatResponse(
        string $content = 'Hello',
        int $promptTokens = 10,
        int $completionTokens = 20
    ): GuzzleResponse {
        return new GuzzleResponse(200, [], json_encode([
            'model' => 'llama3.1',
            'created_at' => date('c'),
            'done' => true,
            'done_reason' => 'stop',
            'message' => [
                'role' => 'assistant',
                'content' => $content,
            ],
            'prompt_eval_count' => $promptTokens,
            'eval_count' => $completionTokens,
        ]));
    }

    private function createChatResponseWithTools(
        string $content,
        array $toolCalls
    ): GuzzleResponse {
        return new GuzzleResponse(200, [], json_encode([
            'model' => 'llama3.1',
            'created_at' => date('c'),
            'done' => true,
            'done_reason' => 'stop',
            'message' => [
                'role' => 'assistant',
                'content' => $content,
                'tool_calls' => $toolCalls,
            ],
        ]));
    }
}

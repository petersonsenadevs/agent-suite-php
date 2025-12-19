<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Core\Response;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Exceptions\RateLimitException;
use AgentPHP\Providers\AbstractProvider;
use AgentPHP\Providers\ProviderConfig;
use AgentPHP\Tools\ToolCall;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\AbstractProvider
 */
class AbstractProviderTest extends TestCase
{
    private function createMockProvider(array $responses = []): AbstractProvider
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $config = new ProviderConfig('test-key', 'test-model');

        return new class ($config, $client) extends AbstractProvider {
            public function getName(): string
            {
                return 'test';
            }

            protected function getEndpoint(): string
            {
                return 'https://api.test.com/chat';
            }

            protected function getHeaders(): array
            {
                return [
                    'Authorization' => 'Bearer ' . $this->config->getApiKey(),
                    'Content-Type' => 'application/json',
                ];
            }

            protected function formatRequest(array $messages, array $options): array
            {
                return [
                    'model' => $this->config->getModel(),
                    'messages' => $messages,
                ];
            }

            protected function parseResponse(array $response): Response
            {
                return Response::text($response['content'] ?? '', $response['model'] ?? null);
            }

            protected function parseToolCall(array $data): ToolCall
            {
                return new ToolCall($data['id'], $data['name'], $data['arguments'] ?? []);
            }

            protected function formatTools(array $tools): array
            {
                return $tools;
            }
        };
    }

    public function testImplementsInterface(): void
    {
        $provider = $this->createMockProvider([
            new GuzzleResponse(200, [], json_encode(['content' => 'Hello'])),
        ]);

        $this->assertInstanceOf(ProviderInterface::class, $provider);
    }

    public function testGetName(): void
    {
        $provider = $this->createMockProvider();

        $this->assertSame('test', $provider->getName());
    }

    public function testGetConfig(): void
    {
        $provider = $this->createMockProvider();

        $this->assertInstanceOf(ProviderConfig::class, $provider->getConfig());
        $this->assertSame('test-model', $provider->getModel());
    }

    public function testChat(): void
    {
        $provider = $this->createMockProvider([
            new GuzzleResponse(200, [], json_encode(['content' => 'Hello'])),
        ]);

        $response = $provider->chat([
            ['role' => 'user', 'content' => 'Hi'],
        ]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('Hello', $response->getContent());
    }

    public function testChatWithOptions(): void
    {
        $provider = $this->createMockProvider([
            new GuzzleResponse(200, [], json_encode(['content' => 'Response', 'model' => 'custom-model'])),
        ]);

        $response = $provider->chat(
            [['role' => 'user', 'content' => 'Hi']],
            ['temperature' => 0.5]
        );

        $this->assertSame('Response', $response->getContent());
    }

    public function testChatStreamNotSupported(): void
    {
        $provider = $this->createMockProvider();

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('streaming');

        $provider->chatStream([['role' => 'user', 'content' => 'Hi']]);
    }

    public function testSupportsTools(): void
    {
        $provider = $this->createMockProvider();

        $this->assertTrue($provider->supportsTools());
    }

    public function testSupportsFunctionCalling(): void
    {
        $provider = $this->createMockProvider();

        $this->assertTrue($provider->supportsFunctionCalling());
    }

    public function testSetAndGetTools(): void
    {
        $provider = $this->createMockProvider();

        $tools = [
            ['name' => 'search', 'description' => 'Search the web'],
        ];

        $result = $provider->setTools($tools);

        $this->assertSame($provider, $result);
        $this->assertSame($tools, $provider->getTools());
    }

    public function testHandleRateLimit(): void
    {
        $provider = $this->createMockProvider([
            new GuzzleResponse(429, ['Retry-After' => '30'], json_encode(['error' => 'Rate limit exceeded'])),
        ]);

        $this->expectException(RateLimitException::class);

        $provider->chat([['role' => 'user', 'content' => 'Hi']]);
    }

    public function testHandleAuthenticationError(): void
    {
        $provider = $this->createMockProvider([
            new GuzzleResponse(401, [], json_encode(['error' => 'Invalid API key'])),
        ]);

        $this->expectException(ProviderException::class);

        $provider->chat([['role' => 'user', 'content' => 'Hi']]);
    }

    public function testHandleServerError(): void
    {
        $provider = $this->createMockProvider([
            new GuzzleResponse(500, [], json_encode(['error' => ['message' => 'Internal server error']])),
        ]);

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Internal server error');

        $provider->chat([['role' => 'user', 'content' => 'Hi']]);
    }

    public function testHandleConnectionError(): void
    {
        $mock = new MockHandler([
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('POST', 'https://api.test.com')
            ),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);
        $config = new ProviderConfig('test-key', 'test-model');

        $provider = new class ($config, $client) extends AbstractProvider {
            public function getName(): string
            {
                return 'test';
            }

            protected function getEndpoint(): string
            {
                return 'https://api.test.com/chat';
            }

            protected function getHeaders(): array
            {
                return ['Authorization' => 'Bearer test'];
            }

            protected function formatRequest(array $messages, array $options): array
            {
                return ['messages' => $messages];
            }

            protected function parseResponse(array $response): Response
            {
                return Response::text('');
            }

            protected function parseToolCall(array $data): ToolCall
            {
                return new ToolCall($data['id'], $data['name']);
            }

            protected function formatTools(array $tools): array
            {
                return $tools;
            }
        };

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Connection refused');

        $provider->chat([['role' => 'user', 'content' => 'Hi']]);
    }
}

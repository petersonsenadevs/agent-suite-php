<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware;

use AgentPHP\Core\Message;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Middleware\LoggingMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;

/**
 * @covers \AgentPHP\Middleware\LoggingMiddleware
 */
class LoggingMiddlewareTest extends TestCase
{
    private array $logs = [];

    private LoggerInterface $logger;

    protected function setUp(): void
    {
        $this->logs = [];
        $this->logger = $this->createTestLogger();
    }

    public function testConstruction(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $this->assertInstanceOf(LoggingMiddleware::class, $middleware);
    }

    public function testLogsRequest(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::chat([Message::user('Hello')])
            ->withProvider('openai')
            ->withModel('gpt-4');

        $middleware->process($request, fn ($r) => Response::text('Response'));

        $requestLog = $this->findLog('LLM request started');
        $this->assertNotNull($requestLog);
        $this->assertSame(LogLevel::DEBUG, $requestLog['level']);
        $this->assertSame('openai', $requestLog['context']['provider']);
        $this->assertSame('gpt-4', $requestLog['context']['model']);
        $this->assertSame(1, $requestLog['context']['message_count']);
        $this->assertFalse($requestLog['context']['has_tools']);
    }

    public function testLogsResponse(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::fromString('Hello');
        $response = Response::fromArray([
            'content' => 'Test response',
            'model' => 'gpt-4',
            'finish_reason' => 'stop',
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 20,
                'total_tokens' => 30,
            ],
        ]);

        $middleware->process($request, fn ($r) => $response);

        $responseLog = $this->findLog('LLM request completed');
        $this->assertNotNull($responseLog);
        $this->assertSame(LogLevel::DEBUG, $responseLog['level']);
        $this->assertSame('gpt-4', $responseLog['context']['model']);
        $this->assertSame('stop', $responseLog['context']['finish_reason']);
        $this->assertArrayHasKey('duration_ms', $responseLog['context']);
        $this->assertArrayHasKey('usage', $responseLog['context']);
        $this->assertSame(10, $responseLog['context']['usage']['prompt_tokens']);
    }

    public function testLogsError(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::fromString('Hello');

        try {
            $middleware->process($request, function ($r) {
                throw new RuntimeException('Test error', 42);
            });
        } catch (RuntimeException $e) {
            // Expected
        }

        $errorLog = $this->findLog('LLM request failed');
        $this->assertNotNull($errorLog);
        $this->assertSame(LogLevel::ERROR, $errorLog['level']);
        $this->assertSame('RuntimeException', $errorLog['context']['error_class']);
        $this->assertSame('Test error', $errorLog['context']['error_message']);
        $this->assertSame(42, $errorLog['context']['error_code']);
    }

    public function testExceptionIsRethrown(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::fromString('Hello');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Test error');

        $middleware->process($request, function ($r) {
            throw new RuntimeException('Test error');
        });
    }

    public function testCustomLogLevels(): void
    {
        $middleware = new LoggingMiddleware(
            $this->logger,
            LogLevel::INFO,
            LogLevel::WARNING,
            LogLevel::CRITICAL
        );

        $request = Request::fromString('Hello');

        $middleware->process($request, fn ($r) => Response::text('Response'));

        $requestLog = $this->findLog('LLM request started');
        $responseLog = $this->findLog('LLM request completed');

        $this->assertSame(LogLevel::INFO, $requestLog['level']);
        $this->assertSame(LogLevel::WARNING, $responseLog['level']);
    }

    public function testSanitizesSensitiveData(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::chat(
            [Message::user('Hello')],
            [
                'api_key' => 'secret-key-123',
                'temperature' => 0.7,
                'nested' => [
                    'password' => 'my-password',
                    'safe' => 'value',
                ],
            ]
        );

        $middleware->process($request, fn ($r) => Response::text('Response'));

        $requestLog = $this->findLog('LLM request started');
        $options = $requestLog['context']['options'];

        $this->assertSame('***REDACTED***', $options['api_key']);
        $this->assertSame(0.7, $options['temperature']);
        $this->assertSame('***REDACTED***', $options['nested']['password']);
        $this->assertSame('value', $options['nested']['safe']);
    }

    public function testLogContentDisabled(): void
    {
        $middleware = new LoggingMiddleware(
            $this->logger,
            LogLevel::DEBUG,
            LogLevel::DEBUG,
            LogLevel::ERROR,
            false
        );

        $request = Request::chat(
            [Message::user('Hello')],
            ['temperature' => 0.7]
        );

        $middleware->process($request, fn ($r) => Response::text('Response'));

        $requestLog = $this->findLog('LLM request started');
        $responseLog = $this->findLog('LLM request completed');

        $this->assertArrayNotHasKey('options', $requestLog['context']);
        $this->assertArrayNotHasKey('content_length', $responseLog['context']);
    }

    public function testSetLogContent(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $result = $middleware->setLogContent(false);

        $this->assertSame($middleware, $result);

        $request = Request::chat([Message::user('Hello')], ['temp' => 0.5]);
        $middleware->process($request, fn ($r) => Response::text('Response'));

        $requestLog = $this->findLog('LLM request started');
        $this->assertArrayNotHasKey('options', $requestLog['context']);
    }

    public function testAddSensitiveKey(): void
    {
        $middleware = new LoggingMiddleware($this->logger);
        $middleware->addSensitiveKey('custom_secret');

        $request = Request::chat(
            [Message::user('Hello')],
            ['custom_secret' => 'sensitive-value']
        );

        $middleware->process($request, fn ($r) => Response::text('Response'));

        $requestLog = $this->findLog('LLM request started');
        $this->assertSame('***REDACTED***', $requestLog['context']['options']['custom_secret']);
    }

    public function testRequestIdIsGenerated(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::fromString('Hello');
        $middleware->process($request, fn ($r) => Response::text('Response'));

        $requestLog = $this->findLog('LLM request started');
        $responseLog = $this->findLog('LLM request completed');

        $this->assertArrayHasKey('request_id', $requestLog['context']);
        $this->assertArrayHasKey('request_id', $responseLog['context']);
        $this->assertSame(
            $requestLog['context']['request_id'],
            $responseLog['context']['request_id']
        );
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $requestLog['context']['request_id']);
    }

    public function testDurationIsLogged(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::fromString('Hello');
        $middleware->process($request, function ($r) {
            usleep(50000); // 50ms delay

            return Response::text('Response');
        });

        $responseLog = $this->findLog('LLM request completed');
        $this->assertArrayHasKey('duration_ms', $responseLog['context']);
        $this->assertGreaterThan(0, $responseLog['context']['duration_ms']);
    }

    public function testToolCallInfoIsLogged(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::fromString('Hello')->withTools([['name' => 'search']]);
        $response = Response::fromArray([
            'content' => '',
            'tool_calls' => [
                ['id' => 'call_1', 'name' => 'search', 'arguments' => ['query' => 'test']],
            ],
        ]);

        $middleware->process($request, fn ($r) => $response);

        $requestLog = $this->findLog('LLM request started');
        $responseLog = $this->findLog('LLM request completed');

        $this->assertTrue($requestLog['context']['has_tools']);
        $this->assertTrue($responseLog['context']['has_tool_calls']);
        $this->assertSame(1, $responseLog['context']['tool_call_count']);
    }

    public function testCaseInsensitiveSensitiveKeyMatching(): void
    {
        $middleware = new LoggingMiddleware($this->logger);

        $request = Request::chat(
            [Message::user('Hello')],
            [
                'API_KEY' => 'key1',
                'ApiKey' => 'key2',
                'AUTHORIZATION' => 'auth',
            ]
        );

        $middleware->process($request, fn ($r) => Response::text('Response'));

        $requestLog = $this->findLog('LLM request started');
        $options = $requestLog['context']['options'];

        $this->assertSame('***REDACTED***', $options['API_KEY']);
        $this->assertSame('***REDACTED***', $options['ApiKey']);
        $this->assertSame('***REDACTED***', $options['AUTHORIZATION']);
    }

    private function createTestLogger(): LoggerInterface
    {
        return new class($this->logs) implements LoggerInterface {
            private array $logs;

            public function __construct(array &$logs)
            {
                $this->logs = &$logs;
            }

            public function emergency($message, array $context = []): void
            {
                $this->log(LogLevel::EMERGENCY, $message, $context);
            }

            public function alert($message, array $context = []): void
            {
                $this->log(LogLevel::ALERT, $message, $context);
            }

            public function critical($message, array $context = []): void
            {
                $this->log(LogLevel::CRITICAL, $message, $context);
            }

            public function error($message, array $context = []): void
            {
                $this->log(LogLevel::ERROR, $message, $context);
            }

            public function warning($message, array $context = []): void
            {
                $this->log(LogLevel::WARNING, $message, $context);
            }

            public function notice($message, array $context = []): void
            {
                $this->log(LogLevel::NOTICE, $message, $context);
            }

            public function info($message, array $context = []): void
            {
                $this->log(LogLevel::INFO, $message, $context);
            }

            public function debug($message, array $context = []): void
            {
                $this->log(LogLevel::DEBUG, $message, $context);
            }

            public function log($level, $message, array $context = []): void
            {
                $this->logs[] = [
                    'level' => $level,
                    'message' => $message,
                    'context' => $context,
                ];
            }
        };
    }

    private function findLog(string $message): ?array
    {
        foreach ($this->logs as $log) {
            if ($log['message'] === $message) {
                return $log;
            }
        }

        return null;
    }
}

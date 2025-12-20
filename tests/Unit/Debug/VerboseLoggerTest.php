<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Debug;

use AgentPHP\Core\Message;
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Debug\VerboseLogger;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolResult;
use Exception;
use PHPUnit\Framework\TestCase;

/**
 * Tests for VerboseLogger.
 *
 * @covers \AgentPHP\Debug\VerboseLogger
 */
class VerboseLoggerTest extends TestCase
{
    /** @var resource */
    private $output;

    protected function setUp(): void
    {
        // Create a temporary stream for output capture
        $this->output = fopen('php://memory', 'r+');
    }

    protected function tearDown(): void
    {
        if (is_resource($this->output)) {
            fclose($this->output);
        }
    }

    private function getOutput(): string
    {
        rewind($this->output);

        return stream_get_contents($this->output);
    }

    private function createLogger(int $level = VerboseLogger::LEVEL_NORMAL): VerboseLogger
    {
        return new VerboseLogger($level, false, $this->output);
    }

    public function testMinimalFactory(): void
    {
        $logger = VerboseLogger::minimal();
        $this->assertInstanceOf(VerboseLogger::class, $logger);
    }

    public function testNormalFactory(): void
    {
        $logger = VerboseLogger::normal();
        $this->assertInstanceOf(VerboseLogger::class, $logger);
    }

    public function testDetailedFactory(): void
    {
        $logger = VerboseLogger::detailed();
        $this->assertInstanceOf(VerboseLogger::class, $logger);
    }

    public function testLogChatStart(): void
    {
        $logger = $this->createLogger();
        $logger->logChatStart('Hello, world!', ['temperature' => 0.7]);

        $output = $this->getOutput();
        $this->assertStringContainsString('CHAT REQUEST', $output);
        $this->assertStringContainsString('Hello, world!', $output);
    }

    public function testLogChatEnd(): void
    {
        $logger = $this->createLogger();
        $message = Message::assistant('This is a response.');
        $usage = new Usage(100, 50);
        $response = new Response($message, $usage, [], 'stop', 'gpt-4');

        $logger->logChatStart('Test input');
        $logger->logChatEnd($response);

        $output = $this->getOutput();
        $this->assertStringContainsString('CHAT RESPONSE', $output);
        $this->assertStringContainsString('This is a response.', $output);
        $this->assertStringContainsString('stop', $output);
    }

    public function testLogApiCall(): void
    {
        $logger = $this->createLogger(VerboseLogger::LEVEL_DETAILED);
        $messages = [
            ['role' => 'user', 'content' => 'Hello'],
        ];

        $logger->logApiCall('openai', 'https://api.openai.com/v1/chat/completions', $messages);

        $output = $this->getOutput();
        $this->assertStringContainsString('API CALL', $output);
        $this->assertStringContainsString('openai', $output);
    }

    public function testLogApiResult(): void
    {
        $logger = $this->createLogger();

        $logger->logApiResult(true, 0.5);
        $output = $this->getOutput();
        $this->assertStringContainsString('SUCCESS', $output);

        // Reset output
        rewind($this->output);
        ftruncate($this->output, 0);

        $logger->logApiResult(false, 0.3);
        $output = $this->getOutput();
        $this->assertStringContainsString('FAILED', $output);
    }

    public function testLogToolCall(): void
    {
        $logger = $this->createLogger();
        $toolCall = new ToolCall('call_123', 'calculator', ['a' => 1, 'b' => 2]);

        $logger->logToolCall($toolCall);

        $output = $this->getOutput();
        $this->assertStringContainsString('TOOL CALL', $output);
        $this->assertStringContainsString('calculator', $output);
    }

    public function testLogToolResult(): void
    {
        $logger = $this->createLogger();
        $toolCall = new ToolCall('call_123', 'calculator', []);
        $result = ToolResult::fromToolCall($toolCall, 42);

        $logger->logToolResult($result);

        $output = $this->getOutput();
        $this->assertStringContainsString('RESULT', $output);
    }

    public function testLogToolResultFailure(): void
    {
        $logger = $this->createLogger();
        $toolCall = new ToolCall('call_123', 'calculator', []);
        $result = ToolResult::failureFromToolCall($toolCall, 'Division by zero');

        $logger->logToolResult($result);

        $output = $this->getOutput();
        $this->assertStringContainsString('ERROR', $output);
        $this->assertStringContainsString('Division by zero', $output);
    }

    public function testLogThought(): void
    {
        $logger = $this->createLogger();

        $logger->logThought(1, 'I need to calculate the sum of 2 and 3.');

        $output = $this->getOutput();
        $this->assertStringContainsString('THINK', $output);
        $this->assertStringContainsString('calculate the sum', $output);
    }

    public function testLogAction(): void
    {
        $logger = $this->createLogger();
        $message = Message::assistant('Using calculator');
        $toolCall = new ToolCall('call_123', 'calculator', []);
        $response = new Response($message, null, [$toolCall], 'tool_calls', 'gpt-4');

        $logger->logAction(1, $response);

        $output = $this->getOutput();
        $this->assertStringContainsString('ACT', $output);
        $this->assertStringContainsString('calculator', $output);
    }

    public function testLogObservation(): void
    {
        $logger = $this->createLogger(VerboseLogger::LEVEL_DETAILED);
        $toolCall = new ToolCall('call_123', 'calculator', []);
        $results = [
            ToolResult::fromToolCall($toolCall, 42),
        ];

        $logger->logObservation(1, $results);

        $output = $this->getOutput();
        $this->assertStringContainsString('OBSERVE', $output);
        $this->assertStringContainsString('1 results', $output);
    }

    public function testLogFinalAnswer(): void
    {
        $logger = $this->createLogger();
        $step = ReActStep::final(3, 'The answer is 42.');

        $logger->logFinalAnswer($step);

        $output = $this->getOutput();
        $this->assertStringContainsString('FINAL ANSWER', $output);
        $this->assertStringContainsString('The answer is 42.', $output);
    }

    public function testLogIteration(): void
    {
        $logger = $this->createLogger();

        $logger->logIteration(3);

        $output = $this->getOutput();
        $this->assertStringContainsString('Iteration 3', $output);
    }

    public function testLogIterationMinimalLevel(): void
    {
        $logger = $this->createLogger(VerboseLogger::LEVEL_MINIMAL);

        $logger->logIteration(3);

        $output = $this->getOutput();
        // At minimal level, iteration logging is suppressed
        $this->assertStringNotContainsString('Iteration', $output);
    }

    public function testLogMessageFormatting(): void
    {
        $logger = $this->createLogger(VerboseLogger::LEVEL_DETAILED);
        $messages = [['role' => 'user', 'content' => 'Hello']];

        $logger->logMessageFormatting($messages, 'openai');

        $output = $this->getOutput();
        $this->assertStringContainsString('Formatting messages', $output);
        $this->assertStringContainsString('openai', $output);
    }

    public function testLogError(): void
    {
        $logger = $this->createLogger();
        $error = new Exception('Something went wrong', 500);

        $logger->logError($error, 'API Call');

        $output = $this->getOutput();
        $this->assertStringContainsString('ERROR', $output);
        $this->assertStringContainsString('Something went wrong', $output);
    }

    public function testLogDebug(): void
    {
        $logger = $this->createLogger(VerboseLogger::LEVEL_DETAILED);

        $logger->logDebug('Custom Data', ['key' => 'value']);

        $output = $this->getOutput();
        $this->assertStringContainsString('Custom Data', $output);
    }

    public function testLogDebugMinimalLevel(): void
    {
        $logger = $this->createLogger(VerboseLogger::LEVEL_MINIMAL);

        $logger->logDebug('Custom Data', ['key' => 'value']);

        $output = $this->getOutput();
        // At minimal level, debug logging is suppressed
        $this->assertStringNotContainsString('Custom Data', $output);
    }

    public function testGetElapsedTime(): void
    {
        $logger = $this->createLogger();

        $logger->logChatStart('Test');
        usleep(50000); // 50ms
        $elapsed = $logger->getElapsedTime();

        $this->assertGreaterThan(0.04, $elapsed);
        $this->assertLessThan(0.2, $elapsed);
    }

    public function testGetElapsedTimeBeforeStart(): void
    {
        $logger = $this->createLogger();

        $elapsed = $logger->getElapsedTime();
        $this->assertEquals(0.0, $elapsed);
    }

    public function testCheckpoint(): void
    {
        $logger = $this->createLogger();

        $logger->checkpoint('test_start');
        usleep(10000); // 10ms
        $logger->checkpoint('test_end');

        // Checkpoints are internal, we just verify no errors occur
        $this->assertTrue(true);
    }

    public function testTruncatesLongContent(): void
    {
        $logger = $this->createLogger();
        $longInput = str_repeat('a', 500);

        $logger->logChatStart($longInput);

        $output = $this->getOutput();
        // The input should be truncated (max 200 chars)
        $this->assertStringContainsString('...', $output);
    }

    public function testNoColorsWhenDisabled(): void
    {
        $logger = new VerboseLogger(VerboseLogger::LEVEL_NORMAL, false, $this->output);
        $logger->logChatStart('Test');

        $output = $this->getOutput();
        // ANSI escape codes start with \033[
        $this->assertStringNotContainsString("\033[", $output);
    }
}

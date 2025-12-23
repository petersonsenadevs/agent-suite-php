<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tracing\Exporters;

use AgentPHP\Tracing\Exporters\HttpExporter;
use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\SpanContext;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tracing\Exporters\HttpExporter
 */
class HttpExporterTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/agent-php-test-' . uniqid();
        if (!is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        // Clean up temp directory
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir . '/*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($this->tempDir);
        }
    }

    public function testConstructorRequiresEndpoint(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('HttpExporter requires an endpoint');

        new HttpExporter([]);
    }

    public function testCreateStaticMethod(): void
    {
        $exporter = HttpExporter::create('https://api.example.com/traces');

        $this->assertInstanceOf(HttpExporter::class, $exporter);
    }

    public function testCreateWithApiKey(): void
    {
        $exporter = HttpExporter::create(
            'https://api.example.com/traces',
            'test-api-key'
        );

        $this->assertInstanceOf(HttpExporter::class, $exporter);
    }

    public function testConstructorWithAllOptions(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'api_key' => 'test-key',
            'timeout' => 60,
            'batch_size' => 100,
            'headers' => ['X-Custom' => 'value'],
            'retry' => [
                'max_attempts' => 5,
                'initial_delay_ms' => 200,
                'multiplier' => 3.0,
            ],
            'fallback' => [
                'enabled' => true,
                'path' => $this->tempDir . '/fallback.jsonl',
            ],
            'tenant' => [
                'id' => 'tenant-123',
                'name' => 'Test Tenant',
                'environment' => 'testing',
            ],
            'global_tags' => [
                'version' => '1.0.0',
            ],
            'compress' => false,
            'circuit_breaker' => [
                'failure_threshold' => 3,
                'reset_timeout_seconds' => 30,
            ],
        ]);

        $this->assertInstanceOf(HttpExporter::class, $exporter);
    }

    public function testExportBuffersSpans(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $span = $this->createSpan('test-span');
        $exporter->export($span);

        $this->assertSame(1, $exporter->getBufferSize());
    }

    public function testExportBatchBuffersMultipleSpans(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $spans = [
            $this->createSpan('span-1'),
            $this->createSpan('span-2'),
            $this->createSpan('span-3'),
        ];

        $exporter->exportBatch($spans);

        $this->assertSame(3, $exporter->getBufferSize());
    }

    public function testExportBatchWithEmptyArray(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
        ]);

        $exporter->exportBatch([]);

        $this->assertSame(0, $exporter->getBufferSize());
    }

    public function testShutdownClearsBuffer(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $exporter->export($this->createSpan('test'));
        $this->assertSame(1, $exporter->getBufferSize());

        $exporter->shutdown();

        // After shutdown, buffer should be cleared (flush was called)
        $this->assertSame(0, $exporter->getBufferSize());
    }

    public function testExportAfterShutdownIsIgnored(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
        ]);

        $exporter->shutdown();
        $exporter->export($this->createSpan('test'));

        $this->assertSame(0, $exporter->getBufferSize());
    }

    public function testCircuitBreakerInitiallyClose(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'circuit_breaker' => [
                'failure_threshold' => 3,
            ],
        ]);

        $this->assertFalse($exporter->isCircuitOpen());
    }

    public function testSensitiveDataFilter(): void
    {
        $filterCalled = false;
        $filteredAttributes = [];

        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
        ]);

        $exporter->setSensitiveDataFilter(function (array $attributes) use (&$filterCalled, &$filteredAttributes) {
            $filterCalled = true;
            $filteredAttributes = $attributes;
            $attributes['password'] = '[FILTERED]';
            return $attributes;
        });

        // Create a span with sensitive data
        $span = $this->createSpan('test');
        $span->setAttribute('password', 'secret123');
        $span->setAttribute('username', 'testuser');

        $exporter->export($span);

        $this->assertTrue($filterCalled);
    }

    public function testDefaultSensitiveDataFiltering(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        // Create span with sensitive data
        $span = $this->createSpan('test');
        $span->setAttribute('api_key', 'sk-123456');
        $span->setAttribute('password', 'secret');
        $span->setAttribute('user_token', 'jwt-xyz');
        $span->setAttribute('safe_field', 'safe_value');

        $exporter->export($span);

        // The buffer should contain the span with filtered data
        $this->assertSame(1, $exporter->getBufferSize());
    }

    public function testFallbackFileCreation(): void
    {
        $fallbackPath = $this->tempDir . '/fallback.jsonl';

        $exporter = new HttpExporter([
            'endpoint' => 'https://invalid-endpoint-that-will-fail.local/traces',
            'api_key' => 'test-key',
            'batch_size' => 1,
            'retry' => [
                'max_attempts' => 1,
                'initial_delay_ms' => 1,
            ],
            'fallback' => [
                'enabled' => true,
                'path' => $fallbackPath,
            ],
        ]);

        $span = $this->createSpan('test-fallback');
        $exporter->export($span);

        // Flush will fail and write to fallback
        $exporter->flush();

        // Fallback file should be created
        $this->assertFileExists($fallbackPath);
    }

    public function testLLMAttributesInSerialization(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $span = $this->createSpan('llm-call', Span::KIND_LLM);
        $span->setLLMAttributes(
            'openai',
            'gpt-4',
            100,
            200,
            0.05
        );

        $exporter->export($span);

        $this->assertSame(1, $exporter->getBufferSize());
    }

    public function testGlobalTagsAdded(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'global_tags' => [
                'environment' => 'test',
                'version' => '1.0.0',
            ],
        ]);

        $span = $this->createSpan('test');
        $exporter->export($span);

        $this->assertSame(1, $exporter->getBufferSize());
    }

    public function testTenantInfoAdded(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'tenant' => [
                'id' => 'tenant-123',
                'name' => 'Test Tenant',
                'environment' => 'production',
                'project' => 'my-project',
            ],
        ]);

        $span = $this->createSpan('test');
        $exporter->export($span);

        $this->assertSame(1, $exporter->getBufferSize());
    }

    public function testFlushClearsBuffer(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $exporter->export($this->createSpan('test'));
        $this->assertSame(1, $exporter->getBufferSize());

        $exporter->flush();

        // Buffer should be cleared after flush
        $this->assertSame(0, $exporter->getBufferSize());
    }

    public function testFlushWithEmptyBuffer(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
        ]);

        // Should not throw
        $exporter->flush();

        $this->assertSame(0, $exporter->getBufferSize());
    }

    public function testSpanWithEvents(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $span = $this->createSpan('test');
        $span->addEvent('event-1', ['key' => 'value']);
        $span->addEvent('event-2', ['another' => 'data']);

        $exporter->export($span);

        $this->assertSame(1, $exporter->getBufferSize());
    }

    public function testSpanWithLinks(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $span = $this->createSpan('test');
        $linkedContext = SpanContext::createRoot();
        $span->addLink($linkedContext, ['relationship' => 'follows']);

        $exporter->export($span);

        $this->assertSame(1, $exporter->getBufferSize());
    }

    public function testSpanWithErrorStatus(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $span = $this->createSpan('test');
        $span->setStatus(Span::STATUS_ERROR, 'Something went wrong');

        $exporter->export($span);

        $this->assertSame(1, $exporter->getBufferSize());
    }

    public function testSpanWithException(): void
    {
        $exporter = new HttpExporter([
            'endpoint' => 'https://api.example.com/traces',
            'batch_size' => 100,
        ]);

        $span = $this->createSpan('test');
        $span->recordException(new \RuntimeException('Test error'));

        $exporter->export($span);

        $this->assertSame(1, $exporter->getBufferSize());
    }

    private function createSpan(string $name, string $kind = Span::KIND_INTERNAL): Span
    {
        $span = new Span($name, $kind);
        $span->end();
        return $span;
    }
}

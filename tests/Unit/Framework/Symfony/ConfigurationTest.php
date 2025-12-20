<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Framework\Symfony;

use AgentPHP\Framework\Symfony\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

/**
 * @covers \AgentPHP\Framework\Symfony\DependencyInjection\Configuration
 */
class ConfigurationTest extends TestCase
{
    private Configuration $configuration;

    private Processor $processor;

    protected function setUp(): void
    {
        $this->configuration = new Configuration();
        $this->processor = new Processor();
    }

    public function testGetConfigTreeBuilder(): void
    {
        $treeBuilder = $this->configuration->getConfigTreeBuilder();

        $this->assertSame('agent', $treeBuilder->buildTree()->getName());
    }

    public function testDefaultValues(): void
    {
        $config = $this->processConfiguration([]);

        $this->assertSame('openai', $config['provider']);
        $this->assertSame('AgentPHP', $config['name']);
        $this->assertSame('You are a helpful assistant.', $config['system_prompt']);
        $this->assertSame(10, $config['max_iterations']);
        $this->assertSame(0.7, $config['temperature']);
        $this->assertNull($config['max_tokens']);
        $this->assertSame(30, $config['timeout']);
        $this->assertFalse($config['streaming']);
    }

    public function testProviderConfiguration(): void
    {
        $config = $this->processConfiguration([
            'provider' => 'anthropic',
            'providers' => [
                'anthropic' => [
                    'api_key' => 'test-key',
                    'model' => 'claude-3-opus',
                ],
            ],
        ]);

        $this->assertSame('anthropic', $config['provider']);
        $this->assertSame('test-key', $config['providers']['anthropic']['api_key']);
        $this->assertSame('claude-3-opus', $config['providers']['anthropic']['model']);
    }

    public function testMemoryConfiguration(): void
    {
        $config = $this->processConfiguration([
            'memory' => [
                'driver' => 'sliding_window',
                'max_tokens' => 8000,
            ],
        ]);

        $this->assertSame('sliding_window', $config['memory']['driver']);
        $this->assertSame(8000, $config['memory']['max_tokens']);
    }

    public function testMemoryDefaultValues(): void
    {
        $config = $this->processConfiguration([]);

        $this->assertSame('conversation', $config['memory']['driver']);
        $this->assertSame(4000, $config['memory']['max_tokens']);
    }

    public function testHumanLoopConfiguration(): void
    {
        $config = $this->processConfiguration([
            'human_loop' => [
                'enabled' => true,
                'timeout' => 600,
                'auto_approve' => true,
            ],
        ]);

        $this->assertTrue($config['human_loop']['enabled']);
        $this->assertSame(600, $config['human_loop']['timeout']);
        $this->assertTrue($config['human_loop']['auto_approve']);
    }

    public function testHumanLoopDefaultValues(): void
    {
        $config = $this->processConfiguration([]);

        $this->assertFalse($config['human_loop']['enabled']);
        $this->assertSame(300, $config['human_loop']['timeout']);
        $this->assertFalse($config['human_loop']['auto_approve']);
    }

    public function testMiddlewareConfiguration(): void
    {
        $config = $this->processConfiguration([
            'middleware' => [
                'logging' => [
                    'enabled' => true,
                    'level' => 'info',
                ],
                'retry' => [
                    'enabled' => true,
                    'max_retries' => 5,
                    'delay' => 2000,
                    'multiplier' => 3.0,
                ],
                'rate_limit' => [
                    'enabled' => true,
                    'max_requests' => 100,
                    'window' => 120,
                ],
                'cache' => [
                    'enabled' => true,
                    'ttl' => 7200,
                ],
            ],
        ]);

        // Logging
        $this->assertTrue($config['middleware']['logging']['enabled']);
        $this->assertSame('info', $config['middleware']['logging']['level']);

        // Retry
        $this->assertTrue($config['middleware']['retry']['enabled']);
        $this->assertSame(5, $config['middleware']['retry']['max_retries']);
        $this->assertSame(2000, $config['middleware']['retry']['delay']);
        $this->assertSame(3.0, $config['middleware']['retry']['multiplier']);

        // Rate limit
        $this->assertTrue($config['middleware']['rate_limit']['enabled']);
        $this->assertSame(100, $config['middleware']['rate_limit']['max_requests']);
        $this->assertSame(120, $config['middleware']['rate_limit']['window']);

        // Cache
        $this->assertTrue($config['middleware']['cache']['enabled']);
        $this->assertSame(7200, $config['middleware']['cache']['ttl']);
    }

    public function testMiddlewareDefaultValues(): void
    {
        $config = $this->processConfiguration([]);

        // Logging defaults
        $this->assertFalse($config['middleware']['logging']['enabled']);
        $this->assertSame('debug', $config['middleware']['logging']['level']);

        // Retry defaults
        $this->assertTrue($config['middleware']['retry']['enabled']);
        $this->assertSame(3, $config['middleware']['retry']['max_retries']);
        $this->assertSame(1000, $config['middleware']['retry']['delay']);
        $this->assertSame(2.0, $config['middleware']['retry']['multiplier']);

        // Rate limit defaults
        $this->assertFalse($config['middleware']['rate_limit']['enabled']);
        $this->assertSame(60, $config['middleware']['rate_limit']['max_requests']);
        $this->assertSame(60, $config['middleware']['rate_limit']['window']);

        // Cache defaults
        $this->assertFalse($config['middleware']['cache']['enabled']);
        $this->assertSame(3600, $config['middleware']['cache']['ttl']);
    }

    public function testToolsConfiguration(): void
    {
        $config = $this->processConfiguration([
            'tools' => [
                'app.tool.search',
                'app.tool.calculator',
            ],
        ]);

        $this->assertCount(2, $config['tools']);
        $this->assertContains('app.tool.search', $config['tools']);
        $this->assertContains('app.tool.calculator', $config['tools']);
    }

    public function testToolsDefaultValue(): void
    {
        $config = $this->processConfiguration([]);

        $this->assertEmpty($config['tools']);
    }

    public function testTemperatureRange(): void
    {
        $config = $this->processConfiguration([
            'temperature' => 1.5,
        ]);

        $this->assertSame(1.5, $config['temperature']);
    }

    public function testProviderDefaults(): void
    {
        $config = $this->processConfiguration([]);

        // OpenAI defaults
        $this->assertSame('gpt-4', $config['providers']['openai']['model']);
        $this->assertSame(30, $config['providers']['openai']['timeout']);

        // Anthropic defaults
        $this->assertSame('claude-3-sonnet-20240229', $config['providers']['anthropic']['model']);

        // Google defaults
        $this->assertSame('gemini-pro', $config['providers']['google']['model']);
    }

    private function processConfiguration(array $config): array
    {
        return $this->processor->processConfiguration(
            $this->configuration,
            [$config]
        );
    }
}

<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Exceptions\ValidationException;
use AgentPHP\Providers\ProviderConfig;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\ProviderConfig
 */
class ProviderConfigTest extends TestCase
{
    public function testConstruction(): void
    {
        $config = new ProviderConfig('sk-test-key', 'gpt-4');

        $this->assertSame('sk-test-key', $config->getApiKey());
        $this->assertSame('gpt-4', $config->getModel());
        $this->assertNull($config->getBaseUrl());
        $this->assertSame(30, $config->getTimeout());
        $this->assertSame(3, $config->getMaxRetries());
    }

    public function testConstructionWithAllParameters(): void
    {
        $config = new ProviderConfig(
            'sk-test-key',
            'gpt-4-turbo',
            'https://custom.api.com',
            60,
            5,
            ['temperature' => 0.7],
            ['X-Custom-Header' => 'value'],
            'org-123',
            '2024-01-01'
        );

        $this->assertSame('https://custom.api.com', $config->getBaseUrl());
        $this->assertSame(60, $config->getTimeout());
        $this->assertSame(5, $config->getMaxRetries());
        $this->assertSame(['temperature' => 0.7], $config->getDefaultOptions());
        $this->assertSame(['X-Custom-Header' => 'value'], $config->getHeaders());
        $this->assertSame('org-123', $config->getOrganization());
        $this->assertSame('2024-01-01', $config->getApiVersion());
    }

    public function testEmptyApiKeyThrowsException(): void
    {
        $this->expectException(ValidationException::class);

        new ProviderConfig('', 'gpt-4');
    }

    public function testEmptyModelThrowsException(): void
    {
        $this->expectException(ValidationException::class);

        new ProviderConfig('sk-key', '');
    }

    public function testFromArray(): void
    {
        $config = ProviderConfig::fromArray([
            'api_key' => 'sk-test',
            'model' => 'claude-3',
            'timeout' => 45,
        ]);

        $this->assertSame('sk-test', $config->getApiKey());
        $this->assertSame('claude-3', $config->getModel());
        $this->assertSame(45, $config->getTimeout());
    }

    public function testFromArrayWithCamelCase(): void
    {
        $config = ProviderConfig::fromArray([
            'apiKey' => 'sk-test',
            'model' => 'gpt-4',
            'baseUrl' => 'https://api.example.com',
            'maxRetries' => 2,
        ]);

        $this->assertSame('sk-test', $config->getApiKey());
        $this->assertSame('https://api.example.com', $config->getBaseUrl());
        $this->assertSame(2, $config->getMaxRetries());
    }

    public function testForOpenAI(): void
    {
        $config = ProviderConfig::forOpenAI('sk-openai-key', 'gpt-4-turbo', 'org-123');

        $this->assertSame('sk-openai-key', $config->getApiKey());
        $this->assertSame('gpt-4-turbo', $config->getModel());
        $this->assertSame('https://api.openai.com/v1', $config->getBaseUrl());
        $this->assertSame('org-123', $config->getOrganization());
    }

    public function testForAnthropic(): void
    {
        $config = ProviderConfig::forAnthropic('sk-anthropic-key', 'claude-3-opus', '2024-01-01');

        $this->assertSame('sk-anthropic-key', $config->getApiKey());
        $this->assertSame('claude-3-opus', $config->getModel());
        $this->assertSame('https://api.anthropic.com/v1', $config->getBaseUrl());
        $this->assertSame('2024-01-01', $config->getApiVersion());
    }

    public function testForGoogle(): void
    {
        $config = ProviderConfig::forGoogle('google-api-key', 'gemini-pro');

        $this->assertSame('google-api-key', $config->getApiKey());
        $this->assertSame('gemini-pro', $config->getModel());
        // Base URL is null - GoogleProvider determines it based on model capabilities
        $this->assertNull($config->getBaseUrl());
    }

    public function testForGoogleInteractions(): void
    {
        $config = ProviderConfig::forGoogleInteractions('google-api-key', 'gemini-2.5-flash');

        $this->assertSame('google-api-key', $config->getApiKey());
        $this->assertSame('gemini-2.5-flash', $config->getModel());
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta', $config->getBaseUrl());
    }

    public function testGetDefaultOption(): void
    {
        $config = new ProviderConfig(
            'key',
            'model',
            null,
            30,
            3,
            ['temperature' => 0.5, 'max_tokens' => 1000]
        );

        $this->assertSame(0.5, $config->getDefaultOption('temperature'));
        $this->assertSame(1000, $config->getDefaultOption('max_tokens'));
        $this->assertNull($config->getDefaultOption('nonexistent'));
        $this->assertSame('default', $config->getDefaultOption('nonexistent', 'default'));
    }

    public function testWithModel(): void
    {
        $config = new ProviderConfig('key', 'gpt-3.5-turbo');
        $newConfig = $config->withModel('gpt-4');

        $this->assertSame('gpt-3.5-turbo', $config->getModel());
        $this->assertSame('gpt-4', $newConfig->getModel());
    }

    public function testWithBaseUrl(): void
    {
        $config = new ProviderConfig('key', 'model');
        $newConfig = $config->withBaseUrl('https://custom.api.com');

        $this->assertNull($config->getBaseUrl());
        $this->assertSame('https://custom.api.com', $newConfig->getBaseUrl());
    }

    public function testWithTimeout(): void
    {
        $config = new ProviderConfig('key', 'model');
        $newConfig = $config->withTimeout(60);

        $this->assertSame(30, $config->getTimeout());
        $this->assertSame(60, $newConfig->getTimeout());
    }

    public function testWithDefaultOptions(): void
    {
        $config = new ProviderConfig('key', 'model', null, 30, 3, ['temperature' => 0.5]);
        $newConfig = $config->withDefaultOptions(['max_tokens' => 1000]);

        $this->assertArrayNotHasKey('max_tokens', $config->getDefaultOptions());
        $this->assertSame(0.5, $newConfig->getDefaultOption('temperature'));
        $this->assertSame(1000, $newConfig->getDefaultOption('max_tokens'));
    }

    public function testWithHeaders(): void
    {
        $config = new ProviderConfig('key', 'model');
        $newConfig = $config->withHeaders(['X-Custom' => 'value']);

        $this->assertEmpty($config->getHeaders());
        $this->assertSame(['X-Custom' => 'value'], $newConfig->getHeaders());
    }

    public function testMergeOptions(): void
    {
        $config = new ProviderConfig('key', 'model', null, 30, 3, ['temperature' => 0.5]);
        $merged = $config->mergeOptions(['max_tokens' => 1000, 'temperature' => 0.8]);

        $this->assertSame(0.8, $merged['temperature']);
        $this->assertSame(1000, $merged['max_tokens']);
    }

    public function testHasBaseUrl(): void
    {
        $config = new ProviderConfig('key', 'model');
        $this->assertFalse($config->hasBaseUrl());

        $config = new ProviderConfig('key', 'model', 'https://api.example.com');
        $this->assertTrue($config->hasBaseUrl());
    }

    public function testHasOrganization(): void
    {
        $config = new ProviderConfig('key', 'model');
        $this->assertFalse($config->hasOrganization());

        $config = ProviderConfig::forOpenAI('key', 'model', 'org-123');
        $this->assertTrue($config->hasOrganization());
    }

    public function testHasApiVersion(): void
    {
        $config = new ProviderConfig('key', 'model');
        $this->assertFalse($config->hasApiVersion());

        $config = ProviderConfig::forAnthropic('key', 'model', '2024-01-01');
        $this->assertTrue($config->hasApiVersion());
    }

    public function testToArray(): void
    {
        $config = new ProviderConfig(
            'sk-test-key-12345678',
            'gpt-4',
            'https://api.example.com',
            45,
            2,
            ['temperature' => 0.7],
            ['X-Custom' => 'value'],
            'org-123',
            '2024-01-01'
        );

        $array = $config->toArray();

        $this->assertArrayHasKey('api_key', $array);
        $this->assertArrayHasKey('model', $array);
        $this->assertArrayHasKey('base_url', $array);
        $this->assertArrayHasKey('timeout', $array);
        $this->assertArrayHasKey('max_retries', $array);
        $this->assertArrayHasKey('default_options', $array);
        $this->assertArrayHasKey('headers', $array);
        $this->assertArrayHasKey('organization', $array);
        $this->assertArrayHasKey('api_version', $array);

        // API key should be masked
        $this->assertNotSame('sk-test-key-12345678', $array['api_key']);
        $this->assertStringContainsString('*', $array['api_key']);
    }

    public function testGetMaskedApiKey(): void
    {
        $config = new ProviderConfig('sk-test-key-12345678', 'model');
        $masked = $config->getMaskedApiKey();

        $this->assertStringStartsWith('sk-t', $masked);
        $this->assertStringEndsWith('5678', $masked);
        $this->assertStringContainsString('*', $masked);
    }

    public function testGetMaskedApiKeyShort(): void
    {
        $config = new ProviderConfig('12345678', 'model');
        $masked = $config->getMaskedApiKey();

        $this->assertSame('********', $masked);
    }

    public function testJsonSerialize(): void
    {
        $config = new ProviderConfig('sk-test-key', 'gpt-4');
        $json = json_encode($config);
        $decoded = json_decode($json, true);

        $this->assertArrayHasKey('model', $decoded);
        $this->assertSame('gpt-4', $decoded['model']);
    }

    public function testTimeoutMinimum(): void
    {
        $config = new ProviderConfig('key', 'model', null, -5);

        $this->assertSame(1, $config->getTimeout());
    }

    public function testMaxRetriesMinimum(): void
    {
        $config = new ProviderConfig('key', 'model', null, 30, -2);

        $this->assertSame(0, $config->getMaxRetries());
    }
}

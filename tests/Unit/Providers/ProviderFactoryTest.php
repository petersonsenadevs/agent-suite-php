<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Providers\AnthropicProvider;
use AgentPHP\Providers\GoogleProvider;
use AgentPHP\Providers\OpenAIProvider;
use AgentPHP\Providers\ProviderFactory;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\ProviderFactory
 */
class ProviderFactoryTest extends TestCase
{
    protected function setUp(): void
    {
        // Reset factory to default state before each test
        ProviderFactory::reset();
    }

    public function testCreateOpenAI(): void
    {
        $provider = ProviderFactory::create('openai', [
            'api_key' => 'sk-test-key',
            'model' => 'gpt-4',
        ]);

        $this->assertInstanceOf(OpenAIProvider::class, $provider);
        $this->assertSame('openai', $provider->getName());
    }

    public function testCreateAnthropic(): void
    {
        $provider = ProviderFactory::create('anthropic', [
            'api_key' => 'sk-ant-test-key',
            'model' => 'claude-3-sonnet-20240229',
        ]);

        $this->assertInstanceOf(AnthropicProvider::class, $provider);
        $this->assertSame('anthropic', $provider->getName());
    }

    public function testCreateGoogle(): void
    {
        $provider = ProviderFactory::create('google', [
            'api_key' => 'google-test-key',
            'model' => 'gemini-pro',
        ]);

        $this->assertInstanceOf(GoogleProvider::class, $provider);
        $this->assertSame('google', $provider->getName());
    }

    public function testCreateWithCaseInsensitive(): void
    {
        $provider = ProviderFactory::create('OPENAI', [
            'api_key' => 'sk-test',
            'model' => 'gpt-4',
        ]);

        $this->assertInstanceOf(OpenAIProvider::class, $provider);
    }

    public function testCreateUnknownProviderThrows(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Unknown provider: unknown');

        ProviderFactory::create('unknown', ['api_key' => 'test', 'model' => 'test']);
    }

    public function testOpenAIShortcut(): void
    {
        $provider = ProviderFactory::openai('sk-test-key', 'gpt-4-turbo', 'org-123');

        $this->assertInstanceOf(OpenAIProvider::class, $provider);
        $this->assertSame('gpt-4-turbo', $provider->getModel());
    }

    public function testAnthropicShortcut(): void
    {
        $provider = ProviderFactory::anthropic('sk-ant-test', 'claude-3-opus', '2024-01-01');

        $this->assertInstanceOf(AnthropicProvider::class, $provider);
        $this->assertSame('claude-3-opus', $provider->getModel());
    }

    public function testGoogleShortcut(): void
    {
        $provider = ProviderFactory::google('google-key', 'gemini-pro-vision');

        $this->assertInstanceOf(GoogleProvider::class, $provider);
        $this->assertSame('gemini-pro-vision', $provider->getModel());
    }

    public function testRegisterCustomProvider(): void
    {
        // Register the OpenAIProvider with a custom name
        ProviderFactory::register('custom', OpenAIProvider::class);

        $this->assertTrue(ProviderFactory::has('custom'));

        // Verify we can create from the custom name
        $provider = ProviderFactory::create('custom', [
            'api_key' => 'test-key',
            'model' => 'gpt-4',
        ]);

        $this->assertInstanceOf(OpenAIProvider::class, $provider);
    }

    public function testHas(): void
    {
        $this->assertTrue(ProviderFactory::has('openai'));
        $this->assertTrue(ProviderFactory::has('anthropic'));
        $this->assertTrue(ProviderFactory::has('google'));
        $this->assertFalse(ProviderFactory::has('unknown'));
    }

    public function testHasCaseInsensitive(): void
    {
        $this->assertTrue(ProviderFactory::has('OpenAI'));
        $this->assertTrue(ProviderFactory::has('ANTHROPIC'));
    }

    public function testGetAvailable(): void
    {
        $available = ProviderFactory::getAvailable();

        $this->assertContains('openai', $available);
        $this->assertContains('anthropic', $available);
        $this->assertContains('google', $available);
    }

    public function testUnregister(): void
    {
        $this->assertTrue(ProviderFactory::has('google'));

        ProviderFactory::unregister('google');

        $this->assertFalse(ProviderFactory::has('google'));
    }

    public function testReset(): void
    {
        ProviderFactory::unregister('google');
        $this->assertFalse(ProviderFactory::has('google'));

        ProviderFactory::reset();
        $this->assertTrue(ProviderFactory::has('google'));
    }

    public function testDefaultModels(): void
    {
        $openai = ProviderFactory::openai('key');
        $this->assertSame('gpt-4', $openai->getModel());

        $anthropic = ProviderFactory::anthropic('key');
        $this->assertSame('claude-3-sonnet-20240229', $anthropic->getModel());

        $google = ProviderFactory::google('key');
        $this->assertSame('gemini-pro', $google->getModel());
    }

    public function testFromEnvironmentOpenAI(): void
    {
        // Set environment variables
        putenv('OPENAI_API_KEY=sk-env-test-key');
        putenv('OPENAI_MODEL=gpt-4-turbo');

        try {
            $provider = ProviderFactory::fromEnvironment('openai');

            $this->assertInstanceOf(OpenAIProvider::class, $provider);
            $this->assertSame('gpt-4-turbo', $provider->getModel());
        } finally {
            // Clean up
            putenv('OPENAI_API_KEY');
            putenv('OPENAI_MODEL');
        }
    }

    public function testFromEnvironmentMissingApiKey(): void
    {
        putenv('OPENAI_API_KEY');

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('OPENAI_API_KEY');

        ProviderFactory::fromEnvironment('openai');
    }

    public function testFromEnvironmentUnknownProvider(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Unknown provider');

        ProviderFactory::fromEnvironment('unknown');
    }

    public function testFromEnvironmentAnthropic(): void
    {
        putenv('ANTHROPIC_API_KEY=sk-ant-env-key');
        putenv('ANTHROPIC_MODEL=claude-3-haiku');

        try {
            $provider = ProviderFactory::fromEnvironment('anthropic');

            $this->assertInstanceOf(AnthropicProvider::class, $provider);
            $this->assertSame('claude-3-haiku', $provider->getModel());
        } finally {
            putenv('ANTHROPIC_API_KEY');
            putenv('ANTHROPIC_MODEL');
        }
    }

    public function testFromEnvironmentGoogle(): void
    {
        putenv('GOOGLE_API_KEY=google-env-key');

        try {
            $provider = ProviderFactory::fromEnvironment('google');

            $this->assertInstanceOf(GoogleProvider::class, $provider);
        } finally {
            putenv('GOOGLE_API_KEY');
        }
    }

    public function testCreateReturnsProviderInterface(): void
    {
        $provider = ProviderFactory::create('openai', [
            'api_key' => 'test',
            'model' => 'gpt-4',
        ]);

        $this->assertInstanceOf(ProviderInterface::class, $provider);
    }
}

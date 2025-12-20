<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Providers;

use AgentPHP\Contracts\Formatting\MessageFormatterInterface;
use AgentPHP\Contracts\Formatting\ResponseParserInterface;
use AgentPHP\Contracts\Formatting\ToolFormatterInterface;
use AgentPHP\Contracts\Streaming\StreamParserInterface;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Formatting\Messages\AnthropicMessageFormatter;
use AgentPHP\Formatting\Messages\GoogleMessageFormatter;
use AgentPHP\Formatting\Messages\OpenAIMessageFormatter;
use AgentPHP\Formatting\Response\AnthropicResponseParser;
use AgentPHP\Formatting\Response\GoogleResponseParser;
use AgentPHP\Formatting\Response\OpenAIResponseParser;
use AgentPHP\Formatting\Tools\AnthropicToolFormatter;
use AgentPHP\Formatting\Tools\GoogleToolFormatter;
use AgentPHP\Formatting\Tools\OpenAIToolFormatter;
use AgentPHP\Providers\ProviderComponentFactory;
use AgentPHP\Streaming\Parsers\AnthropicStreamParser;
use AgentPHP\Streaming\Parsers\GoogleStreamParser;
use AgentPHP\Streaming\Parsers\OpenAIStreamParser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Providers\ProviderComponentFactory
 */
class ProviderComponentFactoryTest extends TestCase
{
    protected function setUp(): void
    {
        ProviderComponentFactory::clearCache();
    }

    protected function tearDown(): void
    {
        ProviderComponentFactory::clearCache();
    }

    // Message Formatter Tests

    public function testCreateMessageFormatterOpenAI(): void
    {
        $formatter = ProviderComponentFactory::createMessageFormatter('openai');

        $this->assertInstanceOf(MessageFormatterInterface::class, $formatter);
        $this->assertInstanceOf(OpenAIMessageFormatter::class, $formatter);
        $this->assertSame('openai', $formatter->getProviderName());
    }

    public function testCreateMessageFormatterAnthropic(): void
    {
        $formatter = ProviderComponentFactory::createMessageFormatter('anthropic');

        $this->assertInstanceOf(AnthropicMessageFormatter::class, $formatter);
        $this->assertSame('anthropic', $formatter->getProviderName());
    }

    public function testCreateMessageFormatterGoogle(): void
    {
        $formatter = ProviderComponentFactory::createMessageFormatter('google');

        $this->assertInstanceOf(GoogleMessageFormatter::class, $formatter);
        $this->assertSame('google', $formatter->getProviderName());
    }

    public function testCreateMessageFormatterGeminiAlias(): void
    {
        $formatter = ProviderComponentFactory::createMessageFormatter('gemini');

        $this->assertInstanceOf(GoogleMessageFormatter::class, $formatter);
    }

    public function testCreateMessageFormatterCaseInsensitive(): void
    {
        $formatter = ProviderComponentFactory::createMessageFormatter('OpenAI');

        $this->assertInstanceOf(OpenAIMessageFormatter::class, $formatter);
    }

    public function testCreateMessageFormatterUnknownProvider(): void
    {
        $this->expectException(ProviderException::class);

        ProviderComponentFactory::createMessageFormatter('unknown');
    }

    // Tool Formatter Tests

    public function testCreateToolFormatterOpenAI(): void
    {
        $formatter = ProviderComponentFactory::createToolFormatter('openai');

        $this->assertInstanceOf(ToolFormatterInterface::class, $formatter);
        $this->assertInstanceOf(OpenAIToolFormatter::class, $formatter);
    }

    public function testCreateToolFormatterAnthropic(): void
    {
        $formatter = ProviderComponentFactory::createToolFormatter('anthropic');

        $this->assertInstanceOf(AnthropicToolFormatter::class, $formatter);
    }

    public function testCreateToolFormatterGoogle(): void
    {
        $formatter = ProviderComponentFactory::createToolFormatter('google');

        $this->assertInstanceOf(GoogleToolFormatter::class, $formatter);
    }

    // Response Parser Tests

    public function testCreateResponseParserOpenAI(): void
    {
        $parser = ProviderComponentFactory::createResponseParser('openai');

        $this->assertInstanceOf(ResponseParserInterface::class, $parser);
        $this->assertInstanceOf(OpenAIResponseParser::class, $parser);
    }

    public function testCreateResponseParserAnthropic(): void
    {
        $parser = ProviderComponentFactory::createResponseParser('anthropic');

        $this->assertInstanceOf(AnthropicResponseParser::class, $parser);
    }

    public function testCreateResponseParserGoogle(): void
    {
        $parser = ProviderComponentFactory::createResponseParser('google');

        $this->assertInstanceOf(GoogleResponseParser::class, $parser);
    }

    // Stream Parser Tests

    public function testCreateStreamParserOpenAI(): void
    {
        $parser = ProviderComponentFactory::createStreamParser('openai');

        $this->assertInstanceOf(StreamParserInterface::class, $parser);
        $this->assertInstanceOf(OpenAIStreamParser::class, $parser);
    }

    public function testCreateStreamParserAnthropic(): void
    {
        $parser = ProviderComponentFactory::createStreamParser('anthropic');

        $this->assertInstanceOf(AnthropicStreamParser::class, $parser);
    }

    public function testCreateStreamParserGoogle(): void
    {
        $parser = ProviderComponentFactory::createStreamParser('google');

        $this->assertInstanceOf(GoogleStreamParser::class, $parser);
    }

    // Create All Tests

    public function testCreateAll(): void
    {
        $components = ProviderComponentFactory::createAll('openai');

        $this->assertArrayHasKey('messageFormatter', $components);
        $this->assertArrayHasKey('toolFormatter', $components);
        $this->assertArrayHasKey('responseParser', $components);
        $this->assertArrayHasKey('streamParser', $components);

        $this->assertInstanceOf(MessageFormatterInterface::class, $components['messageFormatter']);
        $this->assertInstanceOf(ToolFormatterInterface::class, $components['toolFormatter']);
        $this->assertInstanceOf(ResponseParserInterface::class, $components['responseParser']);
        $this->assertInstanceOf(StreamParserInterface::class, $components['streamParser']);
    }

    // Caching Tests

    public function testCachingReturnsSameInstance(): void
    {
        $first = ProviderComponentFactory::createMessageFormatter('openai');
        $second = ProviderComponentFactory::createMessageFormatter('openai');

        $this->assertSame($first, $second);
    }

    public function testFreshOptionBypassesCache(): void
    {
        $first = ProviderComponentFactory::createMessageFormatter('openai');
        $second = ProviderComponentFactory::createMessageFormatter('openai', ['fresh' => true]);

        $this->assertNotSame($first, $second);
    }

    public function testClearCache(): void
    {
        $first = ProviderComponentFactory::createMessageFormatter('openai');

        ProviderComponentFactory::clearCache();

        $second = ProviderComponentFactory::createMessageFormatter('openai');

        $this->assertNotSame($first, $second);
    }

    // Utility Method Tests

    public function testGetSupportedProviders(): void
    {
        $providers = ProviderComponentFactory::getSupportedProviders();

        $this->assertContains('openai', $providers);
        $this->assertContains('anthropic', $providers);
        $this->assertContains('google', $providers);
        $this->assertContains('gemini', $providers);
    }

    public function testIsSupported(): void
    {
        $this->assertTrue(ProviderComponentFactory::isSupported('openai'));
        $this->assertTrue(ProviderComponentFactory::isSupported('OpenAI'));
        $this->assertTrue(ProviderComponentFactory::isSupported('ANTHROPIC'));
        $this->assertTrue(ProviderComponentFactory::isSupported('google'));
        $this->assertTrue(ProviderComponentFactory::isSupported('gemini'));

        $this->assertFalse(ProviderComponentFactory::isSupported('unknown'));
        $this->assertFalse(ProviderComponentFactory::isSupported(''));
    }
}

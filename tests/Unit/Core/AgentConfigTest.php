<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\AgentConfig;
use AgentPHP\Exceptions\ValidationException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * @covers \AgentPHP\Core\AgentConfig
 */
class AgentConfigTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = AgentConfig::defaults();

        $this->assertNull($config->getName());
        $this->assertNull($config->getSystemPrompt());
        $this->assertSame(10, $config->getMaxIterations());
        $this->assertSame(30, $config->getTimeout());
        $this->assertFalse($config->isStreaming());
        $this->assertTrue($config->shouldValidateToolArguments());
        $this->assertFalse($config->shouldSkipApproval());
        $this->assertSame(0.7, $config->getTemperature());
        $this->assertNull($config->getMaxTokens());
        $this->assertEmpty($config->getProviderOptions());
        $this->assertEmpty($config->getMetadata());
        $this->assertTrue($config->shouldAutoExecuteTools());
        $this->assertSame(4000, $config->getMaxContextTokens());
        $this->assertTrue($config->shouldThrowOnError());
    }

    public function testFromArray(): void
    {
        $config = AgentConfig::fromArray([
            'name' => 'TestAgent',
            'system_prompt' => 'You are helpful.',
            'max_iterations' => 5,
            'timeout' => 60,
            'streaming' => true,
            'validate_tool_arguments' => false,
            'skip_approval' => true,
            'temperature' => 0.5,
            'max_tokens' => 1000,
            'provider_options' => ['model' => 'gpt-4'],
            'metadata' => ['key' => 'value'],
            'auto_execute_tools' => false,
            'max_context_tokens' => 8000,
            'throw_on_error' => false,
        ]);

        $this->assertSame('TestAgent', $config->getName());
        $this->assertSame('You are helpful.', $config->getSystemPrompt());
        $this->assertSame(5, $config->getMaxIterations());
        $this->assertSame(60, $config->getTimeout());
        $this->assertTrue($config->isStreaming());
        $this->assertFalse($config->shouldValidateToolArguments());
        $this->assertTrue($config->shouldSkipApproval());
        $this->assertSame(0.5, $config->getTemperature());
        $this->assertSame(1000, $config->getMaxTokens());
        $this->assertSame(['model' => 'gpt-4'], $config->getProviderOptions());
        $this->assertSame(['key' => 'value'], $config->getMetadata());
        $this->assertFalse($config->shouldAutoExecuteTools());
        $this->assertSame(8000, $config->getMaxContextTokens());
        $this->assertFalse($config->shouldThrowOnError());
    }

    public function testSetName(): void
    {
        $config = new AgentConfig();

        $result = $config->setName('MyAgent');

        $this->assertSame($config, $result);
        $this->assertSame('MyAgent', $config->getName());
    }

    public function testSetSystemPrompt(): void
    {
        $config = new AgentConfig();

        $result = $config->setSystemPrompt('Be helpful.');

        $this->assertSame($config, $result);
        $this->assertSame('Be helpful.', $config->getSystemPrompt());
    }

    public function testSetMaxIterations(): void
    {
        $config = new AgentConfig();

        $config->setMaxIterations(20);

        $this->assertSame(20, $config->getMaxIterations());
    }

    public function testSetMaxIterationsMinimum(): void
    {
        $config = new AgentConfig();

        $config->setMaxIterations(-5);

        $this->assertSame(1, $config->getMaxIterations());
    }

    public function testSetTimeout(): void
    {
        $config = new AgentConfig();

        $config->setTimeout(120);

        $this->assertSame(120, $config->getTimeout());
    }

    public function testSetTimeoutMinimum(): void
    {
        $config = new AgentConfig();

        $config->setTimeout(0);

        $this->assertSame(1, $config->getTimeout());
    }

    public function testSetStreaming(): void
    {
        $config = new AgentConfig();

        $result = $config->setStreaming(true);

        $this->assertSame($config, $result);
        $this->assertTrue($config->isStreaming());
    }

    public function testSetValidateToolArguments(): void
    {
        $config = new AgentConfig();

        $result = $config->setValidateToolArguments(false);

        $this->assertSame($config, $result);
        $this->assertFalse($config->shouldValidateToolArguments());
    }

    public function testSetSkipApproval(): void
    {
        $config = new AgentConfig();

        $result = $config->setSkipApproval(true);

        $this->assertSame($config, $result);
        $this->assertTrue($config->shouldSkipApproval());
    }

    public function testSetTemperature(): void
    {
        $config = new AgentConfig();

        $config->setTemperature(1.5);

        $this->assertSame(1.5, $config->getTemperature());
    }

    public function testSetTemperatureClamped(): void
    {
        $config = new AgentConfig();

        $config->setTemperature(-1.0);
        $this->assertSame(0.0, $config->getTemperature());

        $config->setTemperature(3.0);
        $this->assertSame(2.0, $config->getTemperature());
    }

    public function testSetMaxTokens(): void
    {
        $config = new AgentConfig();

        $result = $config->setMaxTokens(500);

        $this->assertSame($config, $result);
        $this->assertSame(500, $config->getMaxTokens());
    }

    public function testSetMaxTokensNull(): void
    {
        $config = AgentConfig::fromArray(['max_tokens' => 500]);

        $config->setMaxTokens(null);

        $this->assertNull($config->getMaxTokens());
    }

    public function testSetProviderOptions(): void
    {
        $config = new AgentConfig();

        $result = $config->setProviderOptions(['model' => 'gpt-4', 'top_p' => 0.9]);

        $this->assertSame($config, $result);
        $this->assertSame(['model' => 'gpt-4', 'top_p' => 0.9], $config->getProviderOptions());
    }

    public function testAddProviderOption(): void
    {
        $config = new AgentConfig();

        $result = $config->addProviderOption('model', 'gpt-4');

        $this->assertSame($config, $result);
        $this->assertSame(['model' => 'gpt-4'], $config->getProviderOptions());
    }

    public function testSetMetadata(): void
    {
        $config = new AgentConfig();

        $result = $config->setMetadata(['key' => 'value']);

        $this->assertSame($config, $result);
        $this->assertSame(['key' => 'value'], $config->getMetadata());
    }

    public function testAddMetadata(): void
    {
        $config = new AgentConfig();

        $result = $config->addMetadata('key', 'value');

        $this->assertSame($config, $result);
        $this->assertSame('value', $config->getMetadataValue('key'));
    }

    public function testGetMetadataValue(): void
    {
        $config = AgentConfig::fromArray(['metadata' => ['foo' => 'bar']]);

        $this->assertSame('bar', $config->getMetadataValue('foo'));
        $this->assertNull($config->getMetadataValue('missing'));
        $this->assertSame('default', $config->getMetadataValue('missing', 'default'));
    }

    public function testSetAutoExecuteTools(): void
    {
        $config = new AgentConfig();

        $result = $config->setAutoExecuteTools(false);

        $this->assertSame($config, $result);
        $this->assertFalse($config->shouldAutoExecuteTools());
    }

    public function testSetMaxContextTokens(): void
    {
        $config = new AgentConfig();

        $result = $config->setMaxContextTokens(16000);

        $this->assertSame($config, $result);
        $this->assertSame(16000, $config->getMaxContextTokens());
    }

    public function testSetMaxContextTokensMinimum(): void
    {
        $config = new AgentConfig();

        $config->setMaxContextTokens(50);

        $this->assertSame(100, $config->getMaxContextTokens());
    }

    public function testSetThrowOnError(): void
    {
        $config = new AgentConfig();

        $result = $config->setThrowOnError(false);

        $this->assertSame($config, $result);
        $this->assertFalse($config->shouldThrowOnError());
    }

    public function testMerge(): void
    {
        $config1 = AgentConfig::fromArray([
            'name' => 'Agent1',
            'temperature' => 0.5,
            'provider_options' => ['model' => 'gpt-3.5'],
        ]);

        $config2 = AgentConfig::fromArray([
            'name' => 'Agent2',
            'max_iterations' => 20,
            'provider_options' => ['top_p' => 0.9],
        ]);

        $merged = $config1->merge($config2);

        $this->assertSame('Agent2', $merged->getName());
        $this->assertSame(0.7, $merged->getTemperature()); // Uses config2's temperature
        $this->assertSame(20, $merged->getMaxIterations());
        $this->assertSame(['model' => 'gpt-3.5', 'top_p' => 0.9], $merged->getProviderOptions());
    }

    public function testToChatOptions(): void
    {
        $config = AgentConfig::fromArray([
            'temperature' => 0.8,
            'max_tokens' => 1000,
            'provider_options' => ['model' => 'gpt-4'],
        ]);

        $options = $config->toChatOptions();

        $this->assertSame(0.8, $options['temperature']);
        $this->assertSame(1000, $options['max_tokens']);
        $this->assertSame('gpt-4', $options['model']);
    }

    public function testToChatOptionsWithoutMaxTokens(): void
    {
        $config = AgentConfig::fromArray([
            'temperature' => 0.8,
        ]);

        $options = $config->toChatOptions();

        $this->assertSame(0.8, $options['temperature']);
        $this->assertArrayNotHasKey('max_tokens', $options);
    }

    public function testToArray(): void
    {
        $config = AgentConfig::fromArray([
            'name' => 'TestAgent',
            'system_prompt' => 'Be helpful.',
            'max_iterations' => 5,
            'temperature' => 0.8,
        ]);

        $array = $config->toArray();

        $this->assertSame('TestAgent', $array['name']);
        $this->assertSame('Be helpful.', $array['system_prompt']);
        $this->assertSame(5, $array['max_iterations']);
        $this->assertSame(0.8, $array['temperature']);
        $this->assertArrayHasKey('timeout', $array);
        $this->assertArrayHasKey('streaming', $array);
    }

    public function testJsonSerialize(): void
    {
        $config = AgentConfig::fromArray(['name' => 'Test']);

        $json = json_encode($config);
        $decoded = json_decode($json, true);

        $this->assertSame('Test', $decoded['name']);
    }

    public function testValidate(): void
    {
        $config = new AgentConfig();

        $this->assertTrue($config->validate());
    }

    public function testValidateThrowsOnInvalidTemperature(): void
    {
        $config = new AgentConfig();

        // Manually set invalid temperature
        $reflection = new ReflectionProperty($config, 'temperature');
        $reflection->setAccessible(true);
        $reflection->setValue($config, 3.0);

        $this->expectException(ValidationException::class);

        $config->validate();
    }

    public function testVerboseDefaults(): void
    {
        $config = new AgentConfig();

        $this->assertFalse($config->isVerbose());
        $this->assertSame(2, $config->getVerboseLevel());
    }

    public function testSetVerbose(): void
    {
        $config = new AgentConfig();
        $config->setVerbose(true);

        $this->assertTrue($config->isVerbose());
    }

    public function testSetVerboseLevel(): void
    {
        $config = new AgentConfig();
        $config->setVerboseLevel(3);

        $this->assertSame(3, $config->getVerboseLevel());
    }

    public function testSetVerboseLevelClamped(): void
    {
        $config = new AgentConfig();

        $config->setVerboseLevel(0);
        $this->assertSame(1, $config->getVerboseLevel());

        $config->setVerboseLevel(5);
        $this->assertSame(3, $config->getVerboseLevel());
    }

    public function testVerboseFromArray(): void
    {
        $config = AgentConfig::fromArray([
            'verbose' => true,
            'verbose_level' => 3,
        ]);

        $this->assertTrue($config->isVerbose());
        $this->assertSame(3, $config->getVerboseLevel());
    }

    public function testVerboseToArray(): void
    {
        $config = new AgentConfig();
        $config->setVerbose(true);
        $config->setVerboseLevel(3);

        $array = $config->toArray();

        $this->assertArrayHasKey('verbose', $array);
        $this->assertArrayHasKey('verbose_level', $array);
        $this->assertTrue($array['verbose']);
        $this->assertSame(3, $array['verbose_level']);
    }

    public function testVerboseMerge(): void
    {
        $config1 = new AgentConfig();
        $config1->setVerbose(false);
        $config1->setVerboseLevel(1);

        $config2 = new AgentConfig();
        $config2->setVerbose(true);
        $config2->setVerboseLevel(3);

        $merged = $config1->merge($config2);

        $this->assertTrue($merged->isVerbose());
        $this->assertSame(3, $merged->getVerboseLevel());
    }
}

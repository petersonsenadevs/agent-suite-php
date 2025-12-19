<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\Usage;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Core\Usage
 */
class UsageTest extends TestCase
{
    public function testCreateUsage(): void
    {
        $usage = new Usage(100, 50);

        $this->assertSame(100, $usage->getPromptTokens());
        $this->assertSame(50, $usage->getCompletionTokens());
        $this->assertNull($usage->getCachedTokens());
        $this->assertFalse($usage->hasCachedTokens());
    }

    public function testCreateUsageWithCachedTokens(): void
    {
        $usage = new Usage(100, 50, 25);

        $this->assertSame(100, $usage->getPromptTokens());
        $this->assertSame(50, $usage->getCompletionTokens());
        $this->assertSame(25, $usage->getCachedTokens());
        $this->assertTrue($usage->hasCachedTokens());
    }

    public function testTotalTokens(): void
    {
        $usage = new Usage(100, 50);

        $this->assertSame(150, $usage->getTotalTokens());
    }

    public function testTotalTokensWithLargeNumbers(): void
    {
        $usage = new Usage(50000, 25000);

        $this->assertSame(75000, $usage->getTotalTokens());
    }

    public function testAddUsage(): void
    {
        $usage1 = new Usage(100, 50);
        $usage2 = new Usage(200, 100);

        $combined = $usage1->add($usage2);

        $this->assertSame(300, $combined->getPromptTokens());
        $this->assertSame(150, $combined->getCompletionTokens());
        $this->assertSame(450, $combined->getTotalTokens());

        // Original unchanged
        $this->assertSame(100, $usage1->getPromptTokens());
    }

    public function testAddUsageWithCachedTokens(): void
    {
        $usage1 = new Usage(100, 50, 10);
        $usage2 = new Usage(200, 100, 20);

        $combined = $usage1->add($usage2);

        $this->assertSame(30, $combined->getCachedTokens());
    }

    public function testAddUsageOnlyOneCached(): void
    {
        $usage1 = new Usage(100, 50, 10);
        $usage2 = new Usage(200, 100);

        $combined = $usage1->add($usage2);

        $this->assertSame(10, $combined->getCachedTokens());
    }

    public function testZero(): void
    {
        $usage = Usage::zero();

        $this->assertSame(0, $usage->getPromptTokens());
        $this->assertSame(0, $usage->getCompletionTokens());
        $this->assertSame(0, $usage->getTotalTokens());
        $this->assertNull($usage->getCachedTokens());
    }

    public function testToArray(): void
    {
        $usage = new Usage(100, 50);

        $array = $usage->toArray();

        $this->assertSame(100, $array['prompt_tokens']);
        $this->assertSame(50, $array['completion_tokens']);
        $this->assertSame(150, $array['total_tokens']);
        $this->assertArrayNotHasKey('cached_tokens', $array);
    }

    public function testToArrayWithCachedTokens(): void
    {
        $usage = new Usage(100, 50, 25);

        $array = $usage->toArray();

        $this->assertSame(25, $array['cached_tokens']);
    }

    public function testFromArray(): void
    {
        $data = [
            'prompt_tokens' => 100,
            'completion_tokens' => 50,
            'cached_tokens' => 25,
        ];

        $usage = Usage::fromArray($data);

        $this->assertSame(100, $usage->getPromptTokens());
        $this->assertSame(50, $usage->getCompletionTokens());
        $this->assertSame(25, $usage->getCachedTokens());
    }

    public function testFromArrayDefaults(): void
    {
        $usage = Usage::fromArray([]);

        $this->assertSame(0, $usage->getPromptTokens());
        $this->assertSame(0, $usage->getCompletionTokens());
        $this->assertNull($usage->getCachedTokens());
    }

    public function testJsonSerialize(): void
    {
        $usage = new Usage(100, 50);

        $json = json_encode($usage);
        $decoded = json_decode($json, true);

        $this->assertSame(100, $decoded['prompt_tokens']);
        $this->assertSame(50, $decoded['completion_tokens']);
        $this->assertSame(150, $decoded['total_tokens']);
    }
}

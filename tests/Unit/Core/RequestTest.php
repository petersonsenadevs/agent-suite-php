<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Request;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Core\Request
 */
class RequestTest extends TestCase
{
    public function testConstruction(): void
    {
        $request = new Request();

        $this->assertEmpty($request->getMessages());
        $this->assertEmpty($request->getOptions());
        $this->assertEmpty($request->getTools());
        $this->assertNull($request->getProvider());
        $this->assertNull($request->getModel());
    }

    public function testConstructionWithAllParameters(): void
    {
        $messages = [Message::user('Hello')];
        $options = ['temperature' => 0.7];
        $tools = [['name' => 'search']];
        $metadata = Metadata::fromArray(['key' => 'value']);

        $request = new Request($messages, $options, $tools, $metadata, 'openai', 'gpt-4');

        $this->assertCount(1, $request->getMessages());
        $this->assertSame(['temperature' => 0.7], $request->getOptions());
        $this->assertCount(1, $request->getTools());
        $this->assertSame('openai', $request->getProvider());
        $this->assertSame('gpt-4', $request->getModel());
        $this->assertSame('value', $request->getMetadata()->get('key'));
    }

    public function testChat(): void
    {
        $request = Request::chat([
            ['role' => 'user', 'content' => 'Hello'],
        ], ['temperature' => 0.5]);

        $this->assertCount(1, $request->getMessages());
        $this->assertSame(0.5, $request->getOption('temperature'));
    }

    public function testChatWithMessageObjects(): void
    {
        $request = Request::chat([
            Message::system('Be helpful'),
            Message::user('Hello'),
        ]);

        $this->assertCount(2, $request->getMessages());
        $this->assertTrue($request->getMessages()[0]->isSystem());
    }

    public function testFromString(): void
    {
        $request = Request::fromString('Hello world', ['max_tokens' => 100]);

        $this->assertCount(1, $request->getMessages());
        $this->assertTrue($request->getMessages()[0]->isUser());
        $this->assertSame('Hello world', $request->getMessages()[0]->getContent());
        $this->assertSame(100, $request->getOption('max_tokens'));
    }

    public function testGetMessagesArray(): void
    {
        $request = Request::chat([
            Message::user('Hello'),
        ]);

        $array = $request->getMessagesArray();

        $this->assertIsArray($array);
        $this->assertSame('user', $array[0]['role']);
        $this->assertSame('Hello', $array[0]['content']);
    }

    public function testGetOption(): void
    {
        $request = new Request([], ['temperature' => 0.7]);

        $this->assertSame(0.7, $request->getOption('temperature'));
        $this->assertNull($request->getOption('nonexistent'));
        $this->assertSame('default', $request->getOption('nonexistent', 'default'));
    }

    public function testHasTools(): void
    {
        $request = new Request();
        $this->assertFalse($request->hasTools());

        $request = new Request([], [], [['name' => 'search']]);
        $this->assertTrue($request->hasTools());
    }

    public function testGetLastMessage(): void
    {
        $request = new Request();
        $this->assertNull($request->getLastMessage());

        $request = Request::chat([
            Message::user('First'),
            Message::assistant('Second'),
        ]);

        $this->assertSame('Second', $request->getLastMessage()->getContent());
    }

    public function testGetSystemMessage(): void
    {
        $request = Request::chat([
            Message::user('Hello'),
        ]);
        $this->assertNull($request->getSystemMessage());

        $request = Request::chat([
            Message::system('Be helpful'),
            Message::user('Hello'),
        ]);
        $this->assertSame('Be helpful', $request->getSystemMessage()->getContent());
    }

    public function testWithMessages(): void
    {
        $request = Request::chat([Message::user('First')]);
        $newRequest = $request->withMessages([Message::assistant('Second')]);

        $this->assertCount(1, $request->getMessages());
        $this->assertCount(2, $newRequest->getMessages());
    }

    public function testWithOptions(): void
    {
        $request = new Request([], ['temperature' => 0.5]);
        $newRequest = $request->withOptions(['max_tokens' => 100]);

        $this->assertNull($request->getOption('max_tokens'));
        $this->assertSame(0.5, $newRequest->getOption('temperature'));
        $this->assertSame(100, $newRequest->getOption('max_tokens'));
    }

    public function testWithTools(): void
    {
        $request = new Request();
        $newRequest = $request->withTools([['name' => 'search']]);

        $this->assertFalse($request->hasTools());
        $this->assertTrue($newRequest->hasTools());
    }

    public function testWithMetadata(): void
    {
        $request = new Request();
        $newRequest = $request->withMetadata(['key' => 'value']);

        $this->assertTrue($request->getMetadata()->isEmpty());
        $this->assertSame('value', $newRequest->getMetadata()->get('key'));
    }

    public function testWithProvider(): void
    {
        $request = new Request();
        $newRequest = $request->withProvider('anthropic');

        $this->assertNull($request->getProvider());
        $this->assertSame('anthropic', $newRequest->getProvider());
    }

    public function testWithModel(): void
    {
        $request = new Request();
        $newRequest = $request->withModel('gpt-4-turbo');

        $this->assertNull($request->getModel());
        $this->assertSame('gpt-4-turbo', $newRequest->getModel());
    }

    public function testGetCacheKey(): void
    {
        $request1 = Request::chat([Message::user('Hello')]);
        $request2 = Request::chat([Message::user('Hello')]);
        $request3 = Request::chat([Message::user('Goodbye')]);

        $this->assertSame($request1->getCacheKey(), $request2->getCacheKey());
        $this->assertNotSame($request1->getCacheKey(), $request3->getCacheKey());
    }

    public function testToArray(): void
    {
        $request = Request::chat(
            [Message::user('Hello')],
            ['temperature' => 0.7]
        );

        $array = $request->toArray();

        $this->assertArrayHasKey('messages', $array);
        $this->assertArrayHasKey('options', $array);
        $this->assertCount(1, $array['messages']);
    }

    public function testToArrayMinimal(): void
    {
        $request = new Request([Message::user('Hi')]);

        $array = $request->toArray();

        $this->assertArrayHasKey('messages', $array);
        $this->assertArrayNotHasKey('options', $array);
        $this->assertArrayNotHasKey('tools', $array);
    }

    public function testFromArray(): void
    {
        $data = [
            'messages' => [
                ['role' => 'user', 'content' => 'Hello'],
            ],
            'options' => ['temperature' => 0.5],
            'provider' => 'openai',
            'model' => 'gpt-4',
        ];

        $request = Request::fromArray($data);

        $this->assertCount(1, $request->getMessages());
        $this->assertSame(0.5, $request->getOption('temperature'));
        $this->assertSame('openai', $request->getProvider());
        $this->assertSame('gpt-4', $request->getModel());
    }

    public function testJsonSerialize(): void
    {
        $request = Request::chat([Message::user('Hello')]);

        $json = json_encode($request);
        $decoded = json_decode($json, true);

        $this->assertArrayHasKey('messages', $decoded);
    }

    public function testImmutability(): void
    {
        $request = new Request();

        $this->assertNotSame($request, $request->withProvider('openai'));
        $this->assertNotSame($request, $request->withModel('gpt-4'));
        $this->assertNotSame($request, $request->withOptions(['temp' => 0.5]));
        $this->assertNotSame($request, $request->withMessages([Message::user('Hi')]));
        $this->assertNotSame($request, $request->withTools([['name' => 'test']]));
    }
}

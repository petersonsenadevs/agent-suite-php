<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Memory;

use AgentPHP\Core\Message;
use AgentPHP\Memory\InMemoryStore;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Memory\InMemoryStore
 */
class InMemoryStoreTest extends TestCase
{
    private InMemoryStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryStore();
    }

    public function testAddMessage(): void
    {
        $message = Message::user('Hello');

        $this->store->add($message);

        $this->assertCount(1, $this->store);
        $this->assertSame($message, $this->store->get(0));
    }

    public function testAddMany(): void
    {
        $messages = [
            Message::user('Hello'),
            Message::assistant('Hi'),
        ];

        $this->store->addMany($messages);

        $this->assertCount(2, $this->store);
    }

    public function testGetMessages(): void
    {
        $this->store->add(Message::user('First'));
        $this->store->add(Message::assistant('Second'));

        $messages = $this->store->getMessages();

        $this->assertCount(2, $messages);
        $this->assertSame('First', $messages[0]->getContent());
        $this->assertSame('Second', $messages[1]->getContent());
    }

    public function testGetLastN(): void
    {
        $this->store->add(Message::user('1'));
        $this->store->add(Message::user('2'));
        $this->store->add(Message::user('3'));
        $this->store->add(Message::user('4'));

        $last2 = $this->store->getLastN(2);

        $this->assertCount(2, $last2);
        $this->assertSame('3', $last2[0]->getContent());
        $this->assertSame('4', $last2[1]->getContent());
    }

    public function testGetFirstN(): void
    {
        $this->store->add(Message::user('1'));
        $this->store->add(Message::user('2'));
        $this->store->add(Message::user('3'));

        $first2 = $this->store->getFirstN(2);

        $this->assertCount(2, $first2);
        $this->assertSame('1', $first2[0]->getContent());
        $this->assertSame('2', $first2[1]->getContent());
    }

    public function testGet(): void
    {
        $this->store->add(Message::user('First'));
        $this->store->add(Message::user('Second'));

        $this->assertSame('First', $this->store->get(0)->getContent());
        $this->assertSame('Second', $this->store->get(1)->getContent());
        $this->assertNull($this->store->get(99));
    }

    public function testFirst(): void
    {
        $this->assertNull($this->store->first());

        $this->store->add(Message::user('First'));
        $this->store->add(Message::user('Second'));

        $this->assertSame('First', $this->store->first()->getContent());
    }

    public function testLast(): void
    {
        $this->assertNull($this->store->last());

        $this->store->add(Message::user('First'));
        $this->store->add(Message::user('Second'));

        $this->assertSame('Second', $this->store->last()->getContent());
    }

    public function testClear(): void
    {
        $this->store->add(Message::user('Hello'));
        $this->store->add(Message::user('World'));

        $this->store->clear();

        $this->assertTrue($this->store->isEmpty());
        $this->assertCount(0, $this->store);
    }

    public function testRemoveLast(): void
    {
        $this->store->add(Message::user('1'));
        $this->store->add(Message::user('2'));
        $this->store->add(Message::user('3'));

        $removed = $this->store->removeLast(2);

        $this->assertCount(2, $removed);
        $this->assertSame('2', $removed[0]->getContent());
        $this->assertCount(1, $this->store);
    }

    public function testRemoveFirst(): void
    {
        $this->store->add(Message::user('1'));
        $this->store->add(Message::user('2'));
        $this->store->add(Message::user('3'));

        $removed = $this->store->removeFirst(2);

        $this->assertCount(2, $removed);
        $this->assertSame('1', $removed[0]->getContent());
        $this->assertCount(1, $this->store);
        $this->assertSame('3', $this->store->first()->getContent());
    }

    public function testGetTokenCount(): void
    {
        $this->store->add(Message::user('Hello world'));

        $count = $this->store->getTokenCount();

        $this->assertGreaterThan(0, $count);
    }

    public function testIsEmpty(): void
    {
        $this->assertTrue($this->store->isEmpty());

        $this->store->add(Message::user('Hello'));

        $this->assertFalse($this->store->isEmpty());
    }

    public function testGetByRole(): void
    {
        $this->store->add(Message::user('User 1'));
        $this->store->add(Message::assistant('Assistant 1'));
        $this->store->add(Message::user('User 2'));

        $userMessages = $this->store->getByRole(Message::ROLE_USER);

        $this->assertCount(2, $userMessages);
    }

    public function testGetUserMessages(): void
    {
        $this->store->add(Message::user('User 1'));
        $this->store->add(Message::assistant('Assistant'));
        $this->store->add(Message::user('User 2'));

        $userMessages = $this->store->getUserMessages();

        $this->assertCount(2, $userMessages);
        $this->assertSame('User 1', $userMessages[0]->getContent());
    }

    public function testGetAssistantMessages(): void
    {
        $this->store->add(Message::user('User'));
        $this->store->add(Message::assistant('Assistant 1'));
        $this->store->add(Message::assistant('Assistant 2'));

        $assistantMessages = $this->store->getAssistantMessages();

        $this->assertCount(2, $assistantMessages);
    }

    public function testReplace(): void
    {
        $this->store->add(Message::user('Original'));

        $result = $this->store->replace(0, Message::user('Replaced'));

        $this->assertTrue($result);
        $this->assertSame('Replaced', $this->store->get(0)->getContent());
    }

    public function testReplaceInvalidIndex(): void
    {
        $result = $this->store->replace(99, Message::user('Test'));

        $this->assertFalse($result);
    }

    public function testIterable(): void
    {
        $this->store->add(Message::user('1'));
        $this->store->add(Message::user('2'));

        $contents = [];
        foreach ($this->store as $message) {
            $contents[] = $message->getContent();
        }

        $this->assertSame(['1', '2'], $contents);
    }

    public function testToArray(): void
    {
        $this->store->add(Message::user('Hello'));

        $array = $this->store->toArray();

        $this->assertCount(1, $array);
        $this->assertSame('user', $array[0]['role']);
        $this->assertSame('Hello', $array[0]['content']);
    }

    public function testFromArray(): void
    {
        $data = [
            ['role' => 'user', 'content' => 'Hello'],
            ['role' => 'assistant', 'content' => 'Hi'],
        ];

        $store = InMemoryStore::fromArray($data);

        $this->assertCount(2, $store);
        $this->assertSame('Hello', $store->get(0)->getContent());
    }

    public function testJsonSerialize(): void
    {
        $this->store->add(Message::user('Hello'));

        $json = json_encode($this->store);
        $decoded = json_decode($json, true);

        $this->assertCount(1, $decoded);
        $this->assertSame('Hello', $decoded[0]['content']);
    }

    public function testGetLastNWithZero(): void
    {
        $this->store->add(Message::user('Hello'));

        $this->assertEmpty($this->store->getLastN(0));
        $this->assertEmpty($this->store->getLastN(-1));
    }

    public function testRemoveLastWithZero(): void
    {
        $this->store->add(Message::user('Hello'));

        $removed = $this->store->removeLast(0);

        $this->assertEmpty($removed);
        $this->assertCount(1, $this->store);
    }
}

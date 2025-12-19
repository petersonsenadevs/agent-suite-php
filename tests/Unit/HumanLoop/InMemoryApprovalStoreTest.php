<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\HumanLoop;

use AgentPHP\HumanLoop\ApprovalRequest;
use AgentPHP\HumanLoop\ApprovalStoreInterface;
use AgentPHP\HumanLoop\InMemoryApprovalStore;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\HumanLoop\InMemoryApprovalStore
 */
class InMemoryApprovalStoreTest extends TestCase
{
    public function testImplementsInterface(): void
    {
        $store = new InMemoryApprovalStore();

        $this->assertInstanceOf(ApprovalStoreInterface::class, $store);
    }

    public function testSaveAndGet(): void
    {
        $store = new InMemoryApprovalStore();
        $request = ApprovalRequest::custom('Test');

        $store->save($request);
        $retrieved = $store->get($request->getId());

        $this->assertNotNull($retrieved);
        $this->assertSame($request->getId(), $retrieved->getId());
    }

    public function testGetNonExistent(): void
    {
        $store = new InMemoryApprovalStore();

        $result = $store->get('nonexistent');

        $this->assertNull($result);
    }

    public function testRemove(): void
    {
        $store = new InMemoryApprovalStore();
        $request = ApprovalRequest::custom('Test');

        $store->save($request);
        $result = $store->remove($request->getId());

        $this->assertTrue($result);
        $this->assertNull($store->get($request->getId()));
    }

    public function testRemoveNonExistent(): void
    {
        $store = new InMemoryApprovalStore();

        $result = $store->remove('nonexistent');

        $this->assertFalse($result);
    }

    public function testHas(): void
    {
        $store = new InMemoryApprovalStore();
        $request = ApprovalRequest::custom('Test');

        $this->assertFalse($store->has($request->getId()));

        $store->save($request);

        $this->assertTrue($store->has($request->getId()));
    }

    public function testAll(): void
    {
        $store = new InMemoryApprovalStore();
        $request1 = ApprovalRequest::custom('Test 1');
        $request2 = ApprovalRequest::custom('Test 2');

        $store->save($request1);
        $store->save($request2);

        $all = $store->all();

        $this->assertCount(2, $all);
    }

    public function testGetExpired(): void
    {
        $store = new InMemoryApprovalStore();
        $expiredRequest = ApprovalRequest::custom('Expired', [], 1);
        $validRequest = ApprovalRequest::custom('Valid', [], 3600);

        $store->save($expiredRequest);
        $store->save($validRequest);

        sleep(2);

        $expired = $store->getExpired();

        $this->assertCount(1, $expired);
        $this->assertSame($expiredRequest->getId(), $expired[0]->getId());
    }

    public function testCount(): void
    {
        $store = new InMemoryApprovalStore();

        $this->assertSame(0, $store->count());

        $store->save(ApprovalRequest::custom('Test 1'));
        $this->assertSame(1, $store->count());

        $store->save(ApprovalRequest::custom('Test 2'));
        $this->assertSame(2, $store->count());
    }

    public function testClear(): void
    {
        $store = new InMemoryApprovalStore();
        $store->save(ApprovalRequest::custom('Test 1'));
        $store->save(ApprovalRequest::custom('Test 2'));

        $store->clear();

        $this->assertSame(0, $store->count());
    }

    public function testGetByType(): void
    {
        $store = new InMemoryApprovalStore();

        $customRequest = ApprovalRequest::custom('Custom');
        $messageRequest = ApprovalRequest::forMessageSend(
            \AgentPHP\Core\Message::user('Hello')
        );

        $store->save($customRequest);
        $store->save($messageRequest);

        $custom = $store->getByType(ApprovalRequest::TYPE_CUSTOM);
        $message = $store->getByType(ApprovalRequest::TYPE_MESSAGE_SEND);

        $this->assertCount(1, $custom);
        $this->assertCount(1, $message);
    }

    public function testGetByStatus(): void
    {
        $store = new InMemoryApprovalStore();

        $pendingRequest = ApprovalRequest::custom('Pending');
        $approvedRequest = ApprovalRequest::custom('Approved')->approve();

        $store->save($pendingRequest);
        $store->save($approvedRequest);

        $pending = $store->getByStatus(ApprovalRequest::STATUS_PENDING);
        $approved = $store->getByStatus(ApprovalRequest::STATUS_APPROVED);

        $this->assertCount(1, $pending);
        $this->assertCount(1, $approved);
    }

    public function testGetPending(): void
    {
        $store = new InMemoryApprovalStore();

        $pendingRequest = ApprovalRequest::custom('Pending', [], 3600);
        $expiredRequest = ApprovalRequest::custom('Expired', [], 1);
        $approvedRequest = ApprovalRequest::custom('Approved')->approve();

        $store->save($pendingRequest);
        $store->save($expiredRequest);
        $store->save($approvedRequest);

        sleep(2);

        $pending = $store->getPending();

        $this->assertCount(1, $pending);
        $this->assertSame($pendingRequest->getId(), $pending[0]->getId());
    }

    public function testUpdateRequest(): void
    {
        $store = new InMemoryApprovalStore();
        $request = ApprovalRequest::custom('Test');

        $store->save($request);

        $approved = $request->approve();
        $store->save($approved);

        $retrieved = $store->get($request->getId());

        $this->assertTrue($retrieved->isApproved());
    }
}

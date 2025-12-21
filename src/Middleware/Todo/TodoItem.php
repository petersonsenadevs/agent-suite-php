<?php

declare(strict_types=1);

namespace AgentPHP\Middleware\Todo;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Represents a single todo item in a todo list.
 *
 * TodoItem is an immutable value object that tracks the state
 * of a task including its content, status, and timestamps.
 */
class TodoItem
{
    /** @var string Task is waiting to be started */
    public const STATUS_PENDING = 'pending';

    /** @var string Task is currently being worked on */
    public const STATUS_IN_PROGRESS = 'in_progress';

    /** @var string Task has been completed */
    public const STATUS_COMPLETED = 'completed';

    /** @var string Unique identifier for the todo item */
    private string $id;

    /** @var string The task description (imperative form) */
    private string $content;

    /** @var string The active form description (present continuous) */
    private string $activeForm;

    /** @var string Current status of the task */
    private string $status;

    /** @var DateTimeInterface When the task was created */
    private DateTimeInterface $createdAt;

    /** @var DateTimeInterface|null When the task was started */
    private ?DateTimeInterface $startedAt;

    /** @var DateTimeInterface|null When the task was completed */
    private ?DateTimeInterface $completedAt;

    /**
     * Creates a new TodoItem.
     *
     * @param string $content The task description (imperative form)
     * @param string $activeForm The active form description (present continuous)
     * @param string $status Initial status (defaults to pending)
     * @param string|null $id Optional ID (generated if not provided)
     */
    public function __construct(
        string $content,
        string $activeForm,
        string $status = self::STATUS_PENDING,
        ?string $id = null
    ) {
        $this->id = $id ?? $this->generateId();
        $this->content = $content;
        $this->activeForm = $activeForm;
        $this->status = $status;
        $this->createdAt = new DateTimeImmutable();
        $this->startedAt = null;
        $this->completedAt = null;
    }

    /**
     * Creates a new TodoItem from an array.
     *
     * @param array $data The data array
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        $item = new self(
            $data['content'] ?? '',
            $data['activeForm'] ?? $data['active_form'] ?? '',
            $data['status'] ?? self::STATUS_PENDING,
            $data['id'] ?? null
        );

        return $item;
    }

    /**
     * Gets the unique identifier.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Gets the task content (imperative form).
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * Gets the active form description.
     */
    public function getActiveForm(): string
    {
        return $this->activeForm;
    }

    /**
     * Gets the current status.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Gets the creation timestamp.
     */
    public function getCreatedAt(): DateTimeInterface
    {
        return $this->createdAt;
    }

    /**
     * Gets the start timestamp.
     */
    public function getStartedAt(): ?DateTimeInterface
    {
        return $this->startedAt;
    }

    /**
     * Gets the completion timestamp.
     */
    public function getCompletedAt(): ?DateTimeInterface
    {
        return $this->completedAt;
    }

    /**
     * Checks if the task is pending.
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Checks if the task is in progress.
     */
    public function isInProgress(): bool
    {
        return $this->status === self::STATUS_IN_PROGRESS;
    }

    /**
     * Checks if the task is completed.
     */
    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * Returns a new TodoItem with status set to in_progress.
     *
     * @return self
     */
    public function start(): self
    {
        $clone = clone $this;
        $clone->status = self::STATUS_IN_PROGRESS;
        $clone->startedAt = new DateTimeImmutable();

        return $clone;
    }

    /**
     * Returns a new TodoItem with status set to completed.
     *
     * @return self
     */
    public function complete(): self
    {
        $clone = clone $this;
        $clone->status = self::STATUS_COMPLETED;
        $clone->completedAt = new DateTimeImmutable();

        if ($clone->startedAt === null) {
            $clone->startedAt = $clone->completedAt;
        }

        return $clone;
    }

    /**
     * Returns a new TodoItem with updated content.
     *
     * @param string $content New content
     * @param string|null $activeForm New active form (optional)
     *
     * @return self
     */
    public function withContent(string $content, ?string $activeForm = null): self
    {
        $clone = clone $this;
        $clone->content = $content;

        if ($activeForm !== null) {
            $clone->activeForm = $activeForm;
        }

        return $clone;
    }

    /**
     * Converts the TodoItem to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content,
            'activeForm' => $this->activeForm,
            'status' => $this->status,
            'createdAt' => $this->createdAt->format('c'),
            'startedAt' => $this->startedAt?->format('c'),
            'completedAt' => $this->completedAt?->format('c'),
        ];
    }

    /**
     * Gets the display text based on status.
     *
     * @return string
     */
    public function getDisplayText(): string
    {
        return match ($this->status) {
            self::STATUS_IN_PROGRESS => $this->activeForm,
            default => $this->content,
        };
    }

    /**
     * Generates a unique identifier.
     */
    private function generateId(): string
    {
        return 'todo_' . bin2hex(random_bytes(8));
    }
}

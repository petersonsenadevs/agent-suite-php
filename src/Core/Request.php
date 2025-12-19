<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use JsonSerializable;

/**
 * Represents a request to an LLM provider.
 *
 * This immutable value object encapsulates all the data needed
 * for a chat request, including messages, options, and tools.
 *
 * @package AgentPHP\Core
 */
class Request implements JsonSerializable
{
    /**
     * @var Message[] The messages to send
     */
    private array $messages;

    /**
     * @var array Request options (temperature, max_tokens, etc.)
     */
    private array $options;

    /**
     * @var array Tool definitions
     */
    private array $tools;

    /**
     * @var Metadata Request metadata
     */
    private Metadata $metadata;

    /**
     * @var string|null The provider to use
     */
    private ?string $provider;

    /**
     * @var string|null The model to use
     */
    private ?string $model;

    /**
     * Creates a new Request instance.
     *
     * @param Message[]     $messages The messages to send
     * @param array         $options  Request options
     * @param array         $tools    Tool definitions
     * @param Metadata|null $metadata Request metadata
     * @param string|null   $provider The provider name
     * @param string|null   $model    The model name
     */
    public function __construct(
        array $messages = [],
        array $options = [],
        array $tools = [],
        ?Metadata $metadata = null,
        ?string $provider = null,
        ?string $model = null
    ) {
        $this->messages = $messages;
        $this->options = $options;
        $this->tools = $tools;
        $this->metadata = $metadata ?? Metadata::empty();
        $this->provider = $provider;
        $this->model = $model;
    }

    /**
     * Creates a simple chat request.
     *
     * @param Message[]|array[] $messages The messages
     * @param array             $options  Request options
     *
     * @return self
     */
    public static function chat(array $messages, array $options = []): self
    {
        $formattedMessages = array_map(function ($message) {
            if ($message instanceof Message) {
                return $message;
            }
            return Message::fromArray($message);
        }, $messages);

        return new self($formattedMessages, $options);
    }

    /**
     * Creates a request with a single user message.
     *
     * @param string $content The message content
     * @param array  $options Request options
     *
     * @return self
     */
    public static function fromString(string $content, array $options = []): self
    {
        return new self([Message::user($content)], $options);
    }

    /**
     * Gets the messages.
     *
     * @return Message[]
     */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /**
     * Gets the messages as arrays.
     *
     * @return array
     */
    public function getMessagesArray(): array
    {
        return array_map(fn(Message $m) => $m->toArray(), $this->messages);
    }

    /**
     * Gets the request options.
     *
     * @return array
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Gets a specific option value.
     *
     * @param string $key     The option key
     * @param mixed  $default Default value if not set
     *
     * @return mixed
     */
    public function getOption(string $key, $default = null)
    {
        return $this->options[$key] ?? $default;
    }

    /**
     * Gets the tool definitions.
     *
     * @return array
     */
    public function getTools(): array
    {
        return $this->tools;
    }

    /**
     * Checks if tools are defined.
     *
     * @return bool
     */
    public function hasTools(): bool
    {
        return !empty($this->tools);
    }

    /**
     * Gets the request metadata.
     *
     * @return Metadata
     */
    public function getMetadata(): Metadata
    {
        return $this->metadata;
    }

    /**
     * Gets the provider name.
     *
     * @return string|null
     */
    public function getProvider(): ?string
    {
        return $this->provider;
    }

    /**
     * Gets the model name.
     *
     * @return string|null
     */
    public function getModel(): ?string
    {
        return $this->model;
    }

    /**
     * Gets the last message.
     *
     * @return Message|null
     */
    public function getLastMessage(): ?Message
    {
        if (empty($this->messages)) {
            return null;
        }

        return $this->messages[count($this->messages) - 1];
    }

    /**
     * Gets the system message if present.
     *
     * @return Message|null
     */
    public function getSystemMessage(): ?Message
    {
        foreach ($this->messages as $message) {
            if ($message->isSystem()) {
                return $message;
            }
        }

        return null;
    }

    /**
     * Creates a copy with additional messages.
     *
     * @param Message[] $messages Messages to add
     *
     * @return self
     */
    public function withMessages(array $messages): self
    {
        return new self(
            array_merge($this->messages, $messages),
            $this->options,
            $this->tools,
            $this->metadata,
            $this->provider,
            $this->model
        );
    }

    /**
     * Creates a copy with modified options.
     *
     * @param array $options Options to merge
     *
     * @return self
     */
    public function withOptions(array $options): self
    {
        return new self(
            $this->messages,
            array_merge($this->options, $options),
            $this->tools,
            $this->metadata,
            $this->provider,
            $this->model
        );
    }

    /**
     * Creates a copy with tools.
     *
     * @param array $tools Tool definitions
     *
     * @return self
     */
    public function withTools(array $tools): self
    {
        return new self(
            $this->messages,
            $this->options,
            $tools,
            $this->metadata,
            $this->provider,
            $this->model
        );
    }

    /**
     * Creates a copy with metadata.
     *
     * @param Metadata|array $metadata Metadata to add
     *
     * @return self
     */
    public function withMetadata($metadata): self
    {
        $newMetadata = $this->metadata->merge($metadata);

        return new self(
            $this->messages,
            $this->options,
            $this->tools,
            $newMetadata,
            $this->provider,
            $this->model
        );
    }

    /**
     * Creates a copy with a provider.
     *
     * @param string $provider The provider name
     *
     * @return self
     */
    public function withProvider(string $provider): self
    {
        return new self(
            $this->messages,
            $this->options,
            $this->tools,
            $this->metadata,
            $provider,
            $this->model
        );
    }

    /**
     * Creates a copy with a model.
     *
     * @param string $model The model name
     *
     * @return self
     */
    public function withModel(string $model): self
    {
        return new self(
            $this->messages,
            $this->options,
            $this->tools,
            $this->metadata,
            $this->provider,
            $model
        );
    }

    /**
     * Gets a cache key for this request.
     *
     * @return string
     */
    public function getCacheKey(): string
    {
        $data = [
            'messages' => $this->getMessagesArray(),
            'options' => $this->options,
            'tools' => $this->tools,
            'provider' => $this->provider,
            'model' => $this->model,
        ];

        return hash('sha256', json_encode($data));
    }

    /**
     * Converts to array format.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'messages' => $this->getMessagesArray(),
        ];

        if (!empty($this->options)) {
            $data['options'] = $this->options;
        }

        if (!empty($this->tools)) {
            $data['tools'] = $this->tools;
        }

        if (!$this->metadata->isEmpty()) {
            $data['metadata'] = $this->metadata->toArray();
        }

        if ($this->provider !== null) {
            $data['provider'] = $this->provider;
        }

        if ($this->model !== null) {
            $data['model'] = $this->model;
        }

        return $data;
    }

    /**
     * Creates a Request from an array.
     *
     * @param array $data The array data
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        $messages = [];
        foreach ($data['messages'] ?? [] as $message) {
            $messages[] = $message instanceof Message
                ? $message
                : Message::fromArray($message);
        }

        $metadata = isset($data['metadata'])
            ? Metadata::fromArray($data['metadata'])
            : Metadata::empty();

        return new self(
            $messages,
            $data['options'] ?? [],
            $data['tools'] ?? [],
            $metadata,
            $data['provider'] ?? null,
            $data['model'] ?? null
        );
    }

    /**
     * @inheritDoc
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}

<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Streaming\StreamHandler;
use AgentPHP\Tools\ToolCall;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;

/**
 * Google Gemini Interactions API provider implementation.
 *
 * Uses the new unified Interactions API that supports:
 * - Stateful conversations with previous_interaction_id
 * - Built-in tools (google_search, code_execution, url_context)
 * - Agents (deep-research-pro-preview-12-2025)
 * - MCP (Model Context Protocol)
 * - Multimodal input/output
 *
 * @see https://ai.google.dev/gemini-api/docs/interactions
 */
class GoogleInteractionsProvider extends AbstractProvider
{
    /** Provider name constant. */
    public const NAME = 'google-interactions';

    /** Base URL for the Interactions API. */
    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    /** @var string|null Last interaction ID for stateful conversations */
    private ?string $lastInteractionId = null;

    /** @var bool Whether to use stateful mode */
    private bool $statefulMode = false;

    /** @var array Built-in tools to include */
    private array $builtInTools = [];

    /**
     * Creates a new Google Interactions provider instance.
     *
     * @param ProviderConfig $config Provider configuration
     * @param ClientInterface|null $httpClient Optional HTTP client
     */
    public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
    {
        parent::__construct($config, $httpClient);
    }

    /**
     * Creates a Google Interactions provider with the given API key.
     *
     * @param string $apiKey The API key
     * @param string $model The model to use (e.g., 'gemini-3-flash-preview')
     */
    public static function create(
        string $apiKey,
        string $model = 'gemini-2.5-flash'
    ): self {
        $config = ProviderConfig::forGoogleInteractions($apiKey, $model);

        return new self($config);
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * Enables stateful mode for multi-turn conversations.
     *
     * @param bool $enabled Whether to enable stateful mode
     *
     * @return $this
     */
    public function withStatefulMode(bool $enabled = true): self
    {
        $this->statefulMode = $enabled;

        return $this;
    }

    /**
     * Adds Google Search as a built-in tool.
     *
     * @return $this
     */
    public function withGoogleSearch(): self
    {
        $this->builtInTools['google_search'] = ['type' => 'google_search'];

        return $this;
    }

    /**
     * Adds Code Execution as a built-in tool.
     *
     * @return $this
     */
    public function withCodeExecution(): self
    {
        $this->builtInTools['code_execution'] = ['type' => 'code_execution'];

        return $this;
    }

    /**
     * Adds URL Context as a built-in tool.
     *
     * @return $this
     */
    public function withUrlContext(): self
    {
        $this->builtInTools['url_context'] = ['type' => 'url_context'];

        return $this;
    }

    /**
     * Gets the last interaction ID.
     *
     * @return string|null The last interaction ID
     */
    public function getLastInteractionId(): ?string
    {
        return $this->lastInteractionId;
    }

    /**
     * Sets the previous interaction ID for continuing a conversation.
     *
     * @param string $interactionId The previous interaction ID
     *
     * @return $this
     */
    public function setPreviousInteractionId(string $interactionId): self
    {
        $this->lastInteractionId = $interactionId;

        return $this;
    }

    /**
     * Resets the conversation state.
     *
     * @return $this
     */
    public function resetConversation(): self
    {
        $this->lastInteractionId = null;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function chat(array $messages, array $options = [])
    {
        $payload = $this->formatRequest($messages, $options);

        try {
            $response = $this->httpClient->request('POST', $this->getEndpoint(), [
                'headers' => $this->getHeaders(),
                'json' => $payload,
                'timeout' => $this->config->getTimeout(),
            ]);

            $data = $this->handleResponse($response);

            return $this->parseResponse($data);
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                $data = $this->handleResponse($e->getResponse());

                return $this->parseResponse($data);
            }

            throw ProviderException::connectionFailed(
                $this->getName(),
                $e->getMessage(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function chatStream(array $messages, array $options = []): StreamInterface
    {
        $payload = $this->formatRequest($messages, $options);
        $payload['stream'] = true;

        $response = $this->sendStreamingRequest($payload, $this->getEndpoint() . '?alt=sse');
        $streamHandler = StreamHandler::forProvider('google-interactions');

        return $streamHandler->handle($response->getBody());
    }

    /**
     * {@inheritdoc}
     */
    protected function getEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? self::BASE_URL;

        return rtrim($baseUrl, '/') . '/interactions';
    }

    /**
     * {@inheritdoc}
     */
    protected function getHeaders(): array
    {
        return [
            'Content-Type' => 'application/json',
            'x-goog-api-key' => $this->config->getApiKey(),
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function formatRequest(array $messages, array $options): array
    {
        $payload = [
            'model' => $this->config->getModel(),
        ];

        // Format input based on message structure
        $payload['input'] = $this->formatInput($messages, $options);

        // Add system instruction if present
        $systemInstruction = $options['system'] ?? $this->extractSystemInstruction($messages);
        if ($systemInstruction !== null) {
            $payload['system_instruction'] = $systemInstruction;
        }

        // Add previous interaction ID for stateful mode
        if ($this->statefulMode && $this->lastInteractionId !== null) {
            $payload['previous_interaction_id'] = $this->lastInteractionId;
        }

        // Add tools (custom + built-in)
        $tools = $this->formatTools($options);
        if (!empty($tools)) {
            $payload['tools'] = $tools;
        }

        // Add generation config
        $generationConfig = [];

        if (isset($options['temperature'])) {
            $generationConfig['temperature'] = $options['temperature'];
        }

        if (isset($options['max_tokens']) || isset($options['maxOutputTokens'])) {
            $generationConfig['max_output_tokens'] = $options['max_tokens'] ?? $options['maxOutputTokens'];
        }

        if (isset($options['thinking_level'])) {
            $generationConfig['thinking_level'] = $options['thinking_level'];
        }

        if (!empty($generationConfig)) {
            $payload['generation_config'] = $generationConfig;
        }

        // Response format (structured output)
        if (isset($options['response_format'])) {
            $payload['response_format'] = $options['response_format'];
        }

        // Response modalities (for image generation)
        if (isset($options['response_modalities'])) {
            $payload['response_modalities'] = $options['response_modalities'];
        }

        return $payload;
    }

    /**
     * Formats input for the Interactions API.
     *
     * @param array $messages The messages
     * @param array $options Request options
     *
     * @return array|string Formatted input
     */
    protected function formatInput(array $messages, array $options): array|string
    {
        // Filter out system messages (handled separately)
        $nonSystemMessages = array_filter($messages, function ($msg) {
            $role = $msg instanceof Message ? $msg->getRole() : ($msg['role'] ?? 'user');

            return $role !== 'system';
        });

        // If stateful mode and we have previous interaction, only send the last user message
        if ($this->statefulMode && $this->lastInteractionId !== null) {
            $lastMessage = end($nonSystemMessages);
            if ($lastMessage) {
                return $this->formatSingleInput($lastMessage);
            }
        }

        // For stateless mode or first message, format all messages
        $formattedMessages = [];
        foreach ($nonSystemMessages as $message) {
            $formattedMessages[] = $this->formatMessageForInput($message);
        }

        // If only one message and it's simple text, return as string
        if (count($formattedMessages) === 1 && isset($formattedMessages[0]['content'])) {
            $content = $formattedMessages[0]['content'];
            if (is_string($content)) {
                return $content;
            }
        }

        return $formattedMessages;
    }

    /**
     * Formats a single input (for stateful mode).
     *
     * @param Message|array $message The message
     *
     * @return string|array The formatted input
     */
    protected function formatSingleInput(Message|array $message): string|array
    {
        // Normalize to array if Message object
        if ($message instanceof Message) {
            $messageArray = $message->toArray();
            $content = $message->getContent();
            $role = $message->getRole();
        } else {
            $messageArray = $message;
            $content = $message['content'] ?? '';
            $role = $message['role'] ?? 'user';
        }

        // Check if there's a tool result
        if ($role === 'tool' || isset($messageArray['tool_call_id'])) {
            return [
                [
                    'type' => 'function_result',
                    'name' => $messageArray['name'] ?? '',
                    'call_id' => $messageArray['tool_call_id'] ?? '',
                    'result' => $content,
                ],
            ];
        }

        return $content;
    }

    /**
     * Formats a message for the input array.
     *
     * @param Message|array $message The message
     *
     * @return array Formatted message
     */
    protected function formatMessageForInput(Message|array $message): array
    {
        $role = $message instanceof Message ? $message->getRole() : ($message['role'] ?? 'user');
        $content = $message instanceof Message ? $message->getContent() : ($message['content'] ?? '');

        // Map roles
        $mappedRole = match ($role) {
            'assistant' => 'model',
            'tool' => 'user',
            default => $role,
        };

        $formatted = [
            'role' => $mappedRole,
            'content' => $content,
        ];

        // Handle tool results
        if ($role === 'tool') {
            $formatted['content'] = [
                [
                    'type' => 'function_result',
                    'name' => $message['name'] ?? '',
                    'call_id' => $message['tool_call_id'] ?? '',
                    'result' => $content,
                ],
            ];
        }

        return $formatted;
    }

    /**
     * Extracts system instruction from messages.
     *
     * @param array $messages The messages
     *
     * @return string|null The system instruction
     */
    protected function extractSystemInstruction(array $messages): ?string
    {
        foreach ($messages as $message) {
            $role = $message instanceof Message ? $message->getRole() : ($message['role'] ?? 'user');
            if ($role === 'system') {
                return $message instanceof Message ? $message->getContent() : ($message['content'] ?? '');
            }
        }

        return null;
    }

    /**
     * Formats tools for the Interactions API.
     *
     * @param array $options Request options
     *
     * @return array Formatted tools
     */
    protected function formatTools(array $options): array
    {
        $tools = [];

        // Add built-in tools
        foreach ($this->builtInTools as $tool) {
            $tools[] = $tool;
        }

        // Add custom function tools
        $customTools = $options['tools'] ?? $this->tools;
        foreach ($customTools as $tool) {
            if (is_object($tool) && method_exists($tool, 'getSchema')) {
                $schema = $tool->getSchema();
                $tools[] = [
                    'type' => 'function',
                    'name' => $schema['name'],
                    'description' => $schema['description'] ?? '',
                    'parameters' => $schema['parameters'] ?? ['type' => 'object', 'properties' => []],
                ];
            } elseif (is_array($tool)) {
                // Already formatted or raw format
                if (isset($tool['type']) && $tool['type'] === 'function') {
                    $tools[] = $tool;
                } else {
                    $tools[] = [
                        'type' => 'function',
                        'name' => $tool['name'] ?? '',
                        'description' => $tool['description'] ?? '',
                        'parameters' => $tool['parameters'] ?? ['type' => 'object', 'properties' => []],
                    ];
                }
            }
        }

        return $tools;
    }

    /**
     * Handles the HTTP response.
     *
     * @param ResponseInterface $response The HTTP response
     *
     * @throws ProviderException
     *
     * @return array The response data
     */
    protected function handleResponse(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        $data = json_decode($body, true) ?? [];

        $statusCode = $response->getStatusCode();

        if ($statusCode >= 400) {
            $errorMessage = $data['error']['message'] ?? $data['message'] ?? 'Unknown error';

            throw new ProviderException(
                $errorMessage,
                ProviderException::CODE_PROVIDER,
                null,
                ['response' => $data],
                $this->getName(),
                $statusCode
            );
        }

        return $data;
    }

    /**
     * {@inheritdoc}
     */
    protected function parseResponse(array $response): Response
    {
        // Store interaction ID for stateful mode
        if (isset($response['id'])) {
            $this->lastInteractionId = $response['id'];
        }

        $outputs = $response['outputs'] ?? [];
        $textContent = '';
        $toolCalls = [];

        // Parse outputs
        foreach ($outputs as $output) {
            $type = $output['type'] ?? 'text';

            if ($type === 'text') {
                $textContent .= $output['text'] ?? '';
            } elseif ($type === 'function_call') {
                $toolCalls[] = new ToolCall(
                    $output['id'] ?? $this->generateToolCallId(),
                    $output['name'] ?? '',
                    $output['arguments'] ?? [],
                    'function'
                );
            }
        }

        // Create message
        $message = Message::assistant($textContent);

        // Create usage
        $usage = null;
        if (isset($response['usage'])) {
            $usage = new Usage(
                $response['usage']['input_tokens'] ?? $response['usage']['prompt_tokens'] ?? 0,
                $response['usage']['output_tokens'] ?? $response['usage']['completion_tokens'] ?? 0,
                $response['usage']['cached_tokens'] ?? null
            );
        }

        // Determine finish reason
        $status = $response['status'] ?? 'completed';
        $finishReason = match ($status) {
            'completed' => empty($toolCalls) ? Response::FINISH_STOP : Response::FINISH_TOOL_CALLS,
            'requires_action' => Response::FINISH_TOOL_CALLS,
            'in_progress' => Response::FINISH_STOP,
            'failed' => Response::FINISH_STOP,
            default => Response::FINISH_STOP,
        };

        // Create metadata
        $metadata = Metadata::fromArray([
            'interaction_id' => $response['id'] ?? null,
            'status' => $status,
            'store' => $response['store'] ?? null,
        ]);

        return new Response(
            $message,
            $usage,
            $toolCalls,
            $finishReason,
            $this->config->getModel(),
            $metadata
        );
    }

    /**
     * Generates a unique tool call ID.
     */
    protected function generateToolCallId(): string
    {
        return 'call_' . bin2hex(random_bytes(12));
    }

    /**
     * {@inheritdoc}
     */
    protected function parseToolCall(array $data): ToolCall
    {
        return new ToolCall(
            $data['id'] ?? $this->generateToolCallId(),
            $data['name'] ?? '',
            $data['arguments'] ?? [],
            'function'
        );
    }
}

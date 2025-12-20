<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Streaming\StreamHandler;
use AgentPHP\Tools\ToolCall;
use GuzzleHttp\ClientInterface;
use stdClass;

/**
 * Anthropic Claude provider implementation.
 *
 * Supports Claude 3 Opus, Sonnet, Haiku and other Anthropic models.
 * Uses SOLID-compliant formatting components for message/tool formatting and response parsing.
 */
class AnthropicProvider extends AbstractProvider
{
    /** Provider name constant. */
    public const NAME = 'anthropic';

    /** Default API version. */
    private const DEFAULT_API_VERSION = '2023-06-01';

    /**
     * Creates a new Anthropic provider instance.
     *
     * @param ProviderConfig $config Provider configuration
     * @param ClientInterface|null $httpClient Optional HTTP client
     */
    public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
    {
        parent::__construct($config, $httpClient);
        $this->initializeComponents();
    }

    /**
     * Creates an Anthropic provider with the given API key.
     *
     * @param string $apiKey The API key
     * @param string $model The model to use
     * @param string $apiVersion The API version
     */
    public static function create(
        string $apiKey,
        string $model = 'claude-3-sonnet-20240229',
        string $apiVersion = self::DEFAULT_API_VERSION
    ): self {
        $config = ProviderConfig::forAnthropic($apiKey, $model, $apiVersion);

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
     * {@inheritdoc}
     */
    public function chatStream(array $messages, array $options = []): StreamInterface
    {
        $formattedMessages = $this->formatMessages($messages);
        $payload = $this->formatRequest($formattedMessages, $options);

        // Enable streaming
        $payload['stream'] = true;

        $response = $this->sendStreamingRequest($payload);
        $streamHandler = StreamHandler::forProvider(StreamHandler::PROVIDER_ANTHROPIC);

        return $streamHandler->handle($response->getBody());
    }

    /**
     * {@inheritdoc}
     */
    protected function getEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? 'https://api.anthropic.com/v1';

        return rtrim($baseUrl, '/') . '/messages';
    }

    /**
     * {@inheritdoc}
     */
    protected function getHeaders(): array
    {
        $headers = [
            'x-api-key' => $this->config->getApiKey(),
            'Content-Type' => 'application/json',
            'anthropic-version' => $this->config->getApiVersion() ?? self::DEFAULT_API_VERSION,
        ];

        // Merge custom headers
        return array_merge($headers, $this->config->getHeaders());
    }

    /**
     * {@inheritdoc}
     */
    protected function formatRequest(array $messages, array $options): array
    {
        // Use the message formatter component to extract system message and format messages
        if ($this->messageFormatter !== null) {
            $extracted = $this->messageFormatter->extractSystemMessage($messages);
            $systemMessage = $extracted['system'];
            $formattedMessages = $this->messageFormatter->formatMessages($extracted['messages']);
        } else {
            // Fallback: Separate system message from other messages manually
            $systemMessage = null;
            $conversationMessages = [];

            foreach ($messages as $message) {
                if ($message['role'] === 'system') {
                    $systemMessage = $message['content'];
                } else {
                    $conversationMessages[] = $message;
                }
            }

            $formattedMessages = $this->formatMessagesForAnthropic($conversationMessages);
        }

        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $formattedMessages,
            'max_tokens' => $options['max_tokens'] ?? 4096,
        ];

        // Add system message if present
        if ($systemMessage !== null) {
            $payload['system'] = $systemMessage;
        }

        // Add optional parameters
        if (isset($options['temperature'])) {
            $payload['temperature'] = $options['temperature'];
        }

        if (isset($options['top_p'])) {
            $payload['top_p'] = $options['top_p'];
        }

        if (isset($options['top_k'])) {
            $payload['top_k'] = $options['top_k'];
        }

        if (isset($options['stop_sequences'])) {
            $payload['stop_sequences'] = $options['stop_sequences'];
        }

        // Add metadata
        if (isset($options['metadata'])) {
            $payload['metadata'] = $options['metadata'];
        }

        // Add tools if available
        if (!empty($this->tools) || !empty($options['tools'])) {
            $tools = $options['tools'] ?? $this->tools;

            // Use the tool formatter component for formatting
            $payload['tools'] = $this->toolFormatter !== null
                ? $this->toolFormatter->formatTools($tools)
                : $this->formatTools($tools);

            if (isset($options['tool_choice'])) {
                $payload['tool_choice'] = $this->toolFormatter !== null
                    ? $this->toolFormatter->formatToolChoice($options['tool_choice'])
                    : $this->formatToolChoice($options['tool_choice']);
            }
        }

        return $payload;
    }

    /**
     * Formats messages for Anthropic API.
     *
     * @deprecated Use MessageFormatterInterface::formatMessages() via the messageFormatter property instead.
     *             This method is kept for backward compatibility.
     *
     * @param array $messages Raw messages
     *
     * @return array Formatted messages
     */
    protected function formatMessagesForAnthropic(array $messages): array
    {
        return array_map(function ($message) {
            $formatted = [
                'role' => $this->mapRole($message['role']),
            ];

            // Handle content - Anthropic uses content blocks
            if (isset($message['content'])) {
                $formatted['content'] = $this->formatContent($message);
            }

            return $formatted;
        }, $messages);
    }

    /**
     * Maps message roles to Anthropic format.
     *
     * @deprecated Use MessageFormatterInterface::mapRole() via the messageFormatter property instead.
     *             This method is kept for backward compatibility.
     *
     * @param string $role The role to map
     *
     * @return string Anthropic role
     */
    protected function mapRole(string $role): string
    {
        // Anthropic only supports 'user' and 'assistant' roles in messages
        return match ($role) {
            'user', 'tool' => 'user',
            'assistant' => 'assistant',
            default => 'user',
        };
    }

    /**
     * Formats message content for Anthropic.
     *
     * @param array $message The message data
     *
     * @return string|array The formatted content
     */
    protected function formatContent(array $message): string|array
    {
        // Handle tool result messages
        if ($message['role'] === 'tool') {
            return [
                [
                    'type' => 'tool_result',
                    'tool_use_id' => $message['tool_call_id'] ?? '',
                    'content' => $message['content'],
                ],
            ];
        }

        // Handle messages with tool calls
        if (isset($message['tool_calls'])) {
            $content = [];

            // Add text content if present
            if (!empty($message['content'])) {
                $content[] = [
                    'type' => 'text',
                    'text' => $message['content'],
                ];
            }

            // Add tool use blocks
            foreach ($message['tool_calls'] as $tc) {
                if ($tc instanceof ToolCall) {
                    $content[] = $tc->toAnthropicFormat();
                } else {
                    $content[] = [
                        'type' => 'tool_use',
                        'id' => $tc['id'],
                        'name' => $tc['name'] ?? $tc['function']['name'] ?? '',
                        'input' => $tc['input'] ?? $tc['arguments'] ?? $tc['function']['arguments'] ?? [],
                    ];
                }
            }

            return $content;
        }

        // Simple text content
        return $message['content'];
    }

    /**
     * Formats tool choice for Anthropic.
     *
     * @deprecated Use ToolFormatterInterface::formatToolChoice() via the toolFormatter property instead.
     *             This method is kept for backward compatibility.
     *
     * @param mixed $toolChoice The tool choice option
     *
     * @return array Formatted tool choice
     */
    protected function formatToolChoice($toolChoice): array
    {
        if (is_array($toolChoice)) {
            return $toolChoice;
        }

        return match ($toolChoice) {
            'auto' => ['type' => 'auto'],
            'any' => ['type' => 'any'],
            'none' => ['type' => 'none'],
            default => ['type' => 'tool', 'name' => $toolChoice],
        };
    }

    /**
     * {@inheritdoc}
     */
    protected function parseResponse(array $response): Response
    {
        // Use the response parser component if available
        if ($this->responseParser !== null) {
            return $this->responseParser->parseResponse($response, $this->config->getModel());
        }

        // Fallback to inline parsing for backward compatibility
        return $this->parseResponseLegacy($response);
    }

    /**
     * Legacy response parsing method.
     *
     * @deprecated Use ResponseParserInterface::parseResponse() via the responseParser property instead.
     *             This method is kept for backward compatibility.
     *
     * @param array $response Raw response data
     *
     * @return Response Parsed response
     */
    protected function parseResponseLegacy(array $response): Response
    {
        $content = '';
        $toolCalls = [];

        // Parse content blocks
        foreach ($response['content'] ?? [] as $block) {
            if ($block['type'] === 'text') {
                $content .= $block['text'];
            } elseif ($block['type'] === 'tool_use') {
                $toolCalls[] = ToolCall::fromAnthropicFormat($block);
            }
        }

        // Create message
        $message = Message::assistant($content);

        // Create usage
        $usage = null;

        if (isset($response['usage'])) {
            $usage = new Usage(
                $response['usage']['input_tokens'] ?? 0,
                $response['usage']['output_tokens'] ?? 0,
                $response['usage']['cache_read_input_tokens'] ?? null
            );
        }

        // Determine finish reason
        $finishReason = $this->mapFinishReason($response['stop_reason'] ?? 'end_turn');

        // Create metadata
        $metadata = Metadata::fromArray([
            'id' => $response['id'] ?? null,
            'type' => $response['type'] ?? null,
        ]);

        return new Response(
            $message,
            $usage,
            $toolCalls,
            $finishReason,
            $response['model'] ?? $this->config->getModel(),
            $metadata
        );
    }

    /**
     * Maps Anthropic stop reason to Response constants.
     *
     * @deprecated Use ResponseParserInterface::mapFinishReason() via the responseParser property instead.
     *             This method is kept for backward compatibility.
     *
     * @param string $reason Anthropic stop reason
     *
     * @return string Response finish reason constant
     */
    protected function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'end_turn', 'stop_sequence' => Response::FINISH_STOP,
            'tool_use' => Response::FINISH_TOOL_CALLS,
            'max_tokens' => Response::FINISH_LENGTH,
            default => Response::FINISH_STOP,
        };
    }

    /**
     * {@inheritdoc}
     *
     * @deprecated Use ToolFormatterInterface::parseToolCall() via the toolFormatter property instead.
     *             This method is kept for backward compatibility.
     */
    protected function parseToolCall(array $data): ToolCall
    {
        // Use the tool formatter component if available
        if ($this->toolFormatter !== null) {
            return $this->toolFormatter->parseToolCall($data);
        }

        return ToolCall::fromAnthropicFormat($data);
    }

    /**
     * {@inheritdoc}
     *
     * @deprecated Use ToolFormatterInterface::formatTools() via the toolFormatter property instead.
     *             This method is kept for backward compatibility.
     */
    protected function formatTools(array $tools): array
    {
        return array_map(function ($tool) {
            // If it's a tool interface implementation
            if (is_object($tool) && method_exists($tool, 'toAnthropicFormat')) {
                return $tool->toAnthropicFormat();
            }

            // If already in correct format
            if (isset($tool['input_schema'])) {
                return $tool;
            }

            // Convert from generic format
            return [
                'name' => $tool['name'] ?? '',
                'description' => $tool['description'] ?? '',
                'input_schema' => $tool['parameters'] ?? $tool['input_schema'] ?? [
                    'type' => 'object',
                    'properties' => new stdClass(),
                ],
            ];
        }, $tools);
    }
}

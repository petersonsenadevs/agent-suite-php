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
 * OpenAI GPT provider implementation.
 *
 * Supports GPT-4, GPT-4 Turbo, GPT-3.5 Turbo and other OpenAI models.
 * Uses SOLID-compliant formatting components for message/tool formatting and response parsing.
 */
class OpenAIProvider extends AbstractProvider
{
    /** Provider name constant. */
    public const NAME = 'openai';

    /** Default API endpoint. */
    private const DEFAULT_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    /**
     * Creates a new OpenAI provider instance.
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
     * Creates an OpenAI provider with the given API key.
     *
     * @param string $apiKey The API key
     * @param string $model The model to use
     * @param string|null $organization Optional organization ID
     */
    public static function create(
        string $apiKey,
        string $model = 'gpt-4',
        ?string $organization = null
    ): self {
        $config = ProviderConfig::forOpenAI($apiKey, $model, $organization);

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

        // Enable stream options for usage data
        $payload['stream_options'] = ['include_usage' => true];

        $response = $this->sendStreamingRequest($payload);
        $streamHandler = StreamHandler::forProvider(StreamHandler::PROVIDER_OPENAI);

        return $streamHandler->handle($response->getBody());
    }

    /**
     * {@inheritdoc}
     */
    protected function getEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? 'https://api.openai.com/v1';

        return rtrim($baseUrl, '/') . '/chat/completions';
    }

    /**
     * {@inheritdoc}
     */
    protected function getHeaders(): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->config->getApiKey(),
            'Content-Type' => 'application/json',
        ];

        if ($this->config->hasOrganization()) {
            $headers['OpenAI-Organization'] = $this->config->getOrganization();
        }

        // Merge custom headers
        return array_merge($headers, $this->config->getHeaders());
    }

    /**
     * {@inheritdoc}
     */
    protected function formatRequest(array $messages, array $options): array
    {
        // Use the message formatter component for formatting
        $formattedMessages = $this->messageFormatter !== null
            ? $this->messageFormatter->formatMessages($messages)
            : $this->formatMessagesForOpenAI($messages);

        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $formattedMessages,
        ];

        // Add optional parameters
        if (isset($options['temperature'])) {
            $payload['temperature'] = $options['temperature'];
        }

        if (isset($options['max_tokens'])) {
            $payload['max_tokens'] = $options['max_tokens'];
        }

        if (isset($options['top_p'])) {
            $payload['top_p'] = $options['top_p'];
        }

        if (isset($options['frequency_penalty'])) {
            $payload['frequency_penalty'] = $options['frequency_penalty'];
        }

        if (isset($options['presence_penalty'])) {
            $payload['presence_penalty'] = $options['presence_penalty'];
        }

        if (isset($options['stop'])) {
            $payload['stop'] = $options['stop'];
        }

        if (isset($options['user'])) {
            $payload['user'] = $options['user'];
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
                    : $options['tool_choice'];
            }
        }

        // Response format
        if (isset($options['response_format'])) {
            $payload['response_format'] = $options['response_format'];
        }

        // Seed for reproducibility
        if (isset($options['seed'])) {
            $payload['seed'] = $options['seed'];
        }

        return $payload;
    }

    /**
     * Formats messages for OpenAI API.
     *
     * @deprecated Use MessageFormatterInterface::formatMessages() via the messageFormatter property instead.
     *             This method is kept for backward compatibility.
     *
     * @param array $messages Raw messages
     *
     * @return array Formatted messages
     */
    protected function formatMessagesForOpenAI(array $messages): array
    {
        return array_map(function ($message) {
            $formatted = [
                'role' => $message['role'],
            ];

            // Handle content
            if (isset($message['content'])) {
                $formatted['content'] = $message['content'];
            }

            // Handle tool call ID for tool responses
            if ($message['role'] === 'tool' && isset($message['tool_call_id'])) {
                $formatted['tool_call_id'] = $message['tool_call_id'];
            }

            // Handle name for tool responses
            if (isset($message['name'])) {
                $formatted['name'] = $message['name'];
            }

            // Handle tool calls in assistant messages
            if (isset($message['tool_calls'])) {
                $formatted['tool_calls'] = array_map(function ($tc) {
                    if ($tc instanceof ToolCall) {
                        return $tc->toOpenAIFormat();
                    }

                    return $tc;
                }, $message['tool_calls']);
            }

            return $formatted;
        }, $messages);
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
        $choice = $response['choices'][0] ?? [];
        $messageData = $choice['message'] ?? [];

        // Create message
        $message = Message::assistant($messageData['content'] ?? '');

        // Create usage
        $usage = null;

        if (isset($response['usage'])) {
            $usage = new Usage(
                $response['usage']['prompt_tokens'] ?? 0,
                $response['usage']['completion_tokens'] ?? 0,
                $response['usage']['prompt_tokens_details']['cached_tokens'] ?? null
            );
        }

        // Parse tool calls
        $toolCalls = [];

        if (isset($messageData['tool_calls'])) {
            foreach ($messageData['tool_calls'] as $tc) {
                $toolCalls[] = ToolCall::fromOpenAIFormat($tc);
            }
        }

        // Determine finish reason
        $finishReason = $this->mapFinishReason($choice['finish_reason'] ?? 'stop');

        // Create metadata
        $metadata = Metadata::fromArray([
            'id' => $response['id'] ?? null,
            'created' => $response['created'] ?? null,
            'system_fingerprint' => $response['system_fingerprint'] ?? null,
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
     * Maps OpenAI finish reason to Response constants.
     *
     * @deprecated Use ResponseParserInterface::mapFinishReason() via the responseParser property instead.
     *             This method is kept for backward compatibility.
     *
     * @param string $reason OpenAI finish reason
     *
     * @return string Response finish reason constant
     */
    protected function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'stop' => Response::FINISH_STOP,
            'tool_calls', 'function_call' => Response::FINISH_TOOL_CALLS,
            'length' => Response::FINISH_LENGTH,
            'content_filter' => Response::FINISH_CONTENT_FILTER,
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

        return ToolCall::fromOpenAIFormat($data);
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
            // If already in correct format
            if (isset($tool['type']) && $tool['type'] === 'function') {
                return $tool;
            }

            // If it's a tool interface implementation
            if (is_object($tool) && method_exists($tool, 'toOpenAIFormat')) {
                return $tool->toOpenAIFormat();
            }

            // Convert from simple format
            return [
                'type' => 'function',
                'function' => [
                    'name' => $tool['name'] ?? '',
                    'description' => $tool['description'] ?? '',
                    'parameters' => $tool['parameters'] ?? [
                        'type' => 'object',
                        'properties' => new stdClass(),
                    ],
                ],
            ];
        }, $tools);
    }
}

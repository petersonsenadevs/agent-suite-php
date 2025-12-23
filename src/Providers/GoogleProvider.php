<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Formatting\Messages\GoogleMessageFormatter;
use AgentPHP\Streaming\StreamHandler;
use AgentPHP\Tools\ToolCall;
use GuzzleHttp\ClientInterface;
use stdClass;

/**
 * Google Gemini provider implementation.
 *
 * Supports Gemini Pro, Gemini Pro Vision and other Google AI models.
 * Uses SOLID-compliant formatting components for message/tool formatting and response parsing.
 */
class GoogleProvider extends AbstractProvider
{
    /** Provider name constant. */
    public const NAME = 'google';

    /**
     * Creates a new Google provider instance.
     *
     * @param ProviderConfig $config Provider configuration
     * @param ClientInterface|null $httpClient Optional HTTP client
     */
    public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
    {
        parent::__construct($config, $httpClient);

        // Initialize components with Google-specific options
        // Use 'fresh' to avoid cached formatter with wrong settings
        $this->initializeComponents([
            'supportsSystemInstruction' => $this->supportsSystemInstruction(),
            'fresh' => true,
        ]);

        // Ensure the message formatter has the correct system instruction support setting
        if ($this->messageFormatter instanceof GoogleMessageFormatter) {
            $this->messageFormatter->setSupportsSystemInstruction($this->supportsSystemInstruction());
        }
    }

    /**
     * Creates a Google provider with the given API key.
     *
     * @param string $apiKey The API key
     * @param string $model The model to use
     */
    public static function create(
        string $apiKey,
        string $model = 'gemini-pro'
    ): self {
        $config = ProviderConfig::forGoogle($apiKey, $model);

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

        $response = $this->sendStreamingRequest($payload, $this->getStreamingEndpoint());
        $streamHandler = StreamHandler::forProvider(StreamHandler::PROVIDER_GOOGLE);

        return $streamHandler->handle($response->getBody());
    }

    /**
     * {@inheritdoc}
     */
    protected function getEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? $this->getDefaultBaseUrl();
        $model = $this->config->getModel();
        $apiKey = $this->config->getApiKey();

        return rtrim($baseUrl, '/') . "/models/{$model}:generateContent?key={$apiKey}";
    }

    /**
     * Gets the streaming endpoint URL.
     */
    protected function getStreamingEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? $this->getDefaultBaseUrl();
        $model = $this->config->getModel();
        $apiKey = $this->config->getApiKey();

        return rtrim($baseUrl, '/') . "/models/{$model}:streamGenerateContent?key={$apiKey}&alt=sse";
    }

    /**
     * Gets the default base URL based on model capabilities.
     * Models like gemini-1.5-* support systemInstruction and need v1beta.
     */
    protected function getDefaultBaseUrl(): string
    {
        $model = $this->config->getModel();

        // Models that support systemInstruction need v1beta
        if ($this->supportsSystemInstruction()) {
            return 'https://generativelanguage.googleapis.com/v1beta';
        }

        return 'https://generativelanguage.googleapis.com/v1';
    }

    /**
     * Checks if the current model supports systemInstruction.
     */
    protected function supportsSystemInstruction(): bool
    {
        $model = $this->config->getModel();

        // Gemini 1.5 and newer models support systemInstruction
        return str_contains($model, 'gemini-1.5')
            || str_contains($model, 'gemini-2')
            || str_contains($model, 'gemini-exp');
    }

    /**
     * {@inheritdoc}
     */
    protected function getHeaders(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'x-goog-api-key' => $this->config->getApiKey(),
        ];

        // Merge custom headers
        return array_merge($headers, $this->config->getHeaders());
    }

    /**
     * {@inheritdoc}
     */
    protected function formatRequest(array $messages, array $options): array
    {
        // Use the message formatter component if available
        if ($this->messageFormatter !== null) {
            $extracted = $this->messageFormatter->extractSystemMessage($messages);
            $systemInstruction = $extracted['system'];
            $contents = $this->messageFormatter->formatMessages($extracted['messages']);
        } else {
            // Fallback: Separate system instruction from content manually
            $systemInstruction = null;
            $contents = [];

            foreach ($messages as $message) {
                if ($message['role'] === 'system') {
                    $systemInstruction = $message['content'];
                } else {
                    $contents[] = $this->formatMessage($message);
                }
            }

            // For models that don't support systemInstruction, prepend as user message
            if ($systemInstruction !== null && !$this->supportsSystemInstruction()) {
                array_unshift($contents, [
                    'role' => 'user',
                    'parts' => [['text' => "[System Instructions]\n" . $systemInstruction]],
                ]);
                // Add a model acknowledgment to maintain conversation flow
                array_splice($contents, 1, 0, [[
                    'role' => 'model',
                    'parts' => [['text' => 'I understand and will follow these instructions.']],
                ]]);
                $systemInstruction = null; // Don't add as systemInstruction
            }
        }

        $payload = [
            'contents' => $contents,
        ];

        // Add system instruction only for supported models
        if ($systemInstruction !== null && $this->supportsSystemInstruction()) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemInstruction]],
            ];
        }

        // Add generation config
        $generationConfig = [];

        if (isset($options['temperature'])) {
            $generationConfig['temperature'] = $options['temperature'];
        }

        if (isset($options['max_tokens']) || isset($options['maxOutputTokens'])) {
            $generationConfig['maxOutputTokens'] = $options['max_tokens'] ?? $options['maxOutputTokens'];
        }

        if (isset($options['top_p']) || isset($options['topP'])) {
            $generationConfig['topP'] = $options['top_p'] ?? $options['topP'];
        }

        if (isset($options['top_k']) || isset($options['topK'])) {
            $generationConfig['topK'] = $options['top_k'] ?? $options['topK'];
        }

        if (isset($options['stop_sequences']) || isset($options['stopSequences'])) {
            $generationConfig['stopSequences'] = $options['stop_sequences'] ?? $options['stopSequences'];
        }

        if (!empty($generationConfig)) {
            $payload['generationConfig'] = $generationConfig;
        }

        // Add tools if available
        if (!empty($this->tools) || !empty($options['tools'])) {
            $tools = $options['tools'] ?? $this->tools;

            // Use the tool formatter component for formatting
            $formattedTools = $this->toolFormatter !== null
                ? $this->toolFormatter->formatTools($tools)
                : $this->formatTools($tools);

            $payload['tools'] = [
                ['functionDeclarations' => $formattedTools],
            ];

            // Tool config
            if (isset($options['tool_choice'])) {
                $payload['toolConfig'] = $this->toolFormatter !== null
                    ? $this->toolFormatter->formatToolChoice($options['tool_choice'])
                    : $this->formatToolConfig($options['tool_choice']);
            }
        }

        // Safety settings
        if (isset($options['safety_settings']) || isset($options['safetySettings'])) {
            $payload['safetySettings'] = $options['safety_settings'] ?? $options['safetySettings'];
        }

        return $payload;
    }

    /**
     * Formats a single message for Google API.
     *
     * @deprecated Use MessageFormatterInterface::formatMessage() via the messageFormatter property instead.
     *             This method is kept for backward compatibility.
     *
     * @param array $message The message data
     *
     * @return array Formatted message
     */
    protected function formatMessage(array $message): array
    {
        $role = $this->mapRole($message['role']);
        $parts = [];

        // Handle text content
        if (!empty($message['content'])) {
            $parts[] = ['text' => $message['content']];
        }

        // Handle tool calls
        if (isset($message['tool_calls'])) {
            foreach ($message['tool_calls'] as $tc) {
                $name = $tc instanceof ToolCall
                    ? $tc->getName()
                    : ($tc['name'] ?? $tc['function']['name'] ?? '');
                $args = $tc instanceof ToolCall
                    ? $tc->getArguments()
                    : ($tc['arguments'] ?? $tc['input'] ?? $tc['function']['arguments'] ?? []);

                // Si los argumentos vienen como string JSON, decodificar
                if (is_string($args)) {
                    $decoded = json_decode($args, true);
                    $args = $decoded !== null ? $decoded : [];
                }

                $parts[] = [
                    'functionCall' => [
                        'name' => $name,
                        'args' => $args,
                    ],
                ];
            }
        }

        // Handle tool results
        if ($message['role'] === 'tool') {
            $parts = [
                [
                    'functionResponse' => [
                        'name' => $message['name'] ?? '',
                        'response' => [
                            'content' => $message['content'],
                        ],
                    ],
                ],
            ];
        }

        return [
            'role' => $role,
            'parts' => $parts,
        ];
    }

    /**
     * Maps message roles to Google format.
     *
     * @deprecated Use MessageFormatterInterface::mapRole() via the messageFormatter property instead.
     *             This method is kept for backward compatibility.
     *
     * @param string $role The role to map
     *
     * @return string Google role
     */
    protected function mapRole(string $role): string
    {
        return match ($role) {
            'user', 'tool' => 'user',
            'assistant' => 'model',
            default => 'user',
        };
    }

    /**
     * Formats tool config for Google API.
     *
     * @deprecated Use ToolFormatterInterface::formatToolChoice() via the toolFormatter property instead.
     *             This method is kept for backward compatibility.
     *
     * @param mixed $toolChoice The tool choice option
     *
     * @return array Formatted tool config
     */
    protected function formatToolConfig($toolChoice): array
    {
        if (is_array($toolChoice)) {
            return $toolChoice;
        }

        return match ($toolChoice) {
            'auto' => ['functionCallingConfig' => ['mode' => 'AUTO']],
            'any' => ['functionCallingConfig' => ['mode' => 'ANY']],
            'none' => ['functionCallingConfig' => ['mode' => 'NONE']],
            default => [
                'functionCallingConfig' => [
                    'mode' => 'ANY',
                    'allowedFunctionNames' => [$toolChoice],
                ],
            ],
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
        $candidate = $response['candidates'][0] ?? [];
        $content = $candidate['content'] ?? [];
        $parts = $content['parts'] ?? [];

        $textContent = '';
        $toolCalls = [];

        // Parse parts
        foreach ($parts as $part) {
            if (isset($part['text'])) {
                $textContent .= $part['text'];
            } elseif (isset($part['functionCall'])) {
                $toolCalls[] = new ToolCall(
                    $this->generateToolCallId(),
                    $part['functionCall']['name'],
                    $part['functionCall']['args'] ?? [],
                    'function'
                );
            }
        }

        // Create message
        $message = Message::assistant($textContent);

        // Create usage
        $usage = null;

        if (isset($response['usageMetadata'])) {
            $usage = new Usage(
                $response['usageMetadata']['promptTokenCount'] ?? 0,
                $response['usageMetadata']['candidatesTokenCount'] ?? 0,
                $response['usageMetadata']['cachedContentTokenCount'] ?? null
            );
        }

        // Determine finish reason
        $finishReason = $this->mapFinishReason($candidate['finishReason'] ?? 'STOP');

        // Create metadata
        $metadata = Metadata::fromArray([
            'safety_ratings' => $candidate['safetyRatings'] ?? null,
            'citation_metadata' => $candidate['citationMetadata'] ?? null,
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
     * Maps Google finish reason to Response constants.
     *
     * @deprecated Use ResponseParserInterface::mapFinishReason() via the responseParser property instead.
     *             This method is kept for backward compatibility.
     *
     * @param string $reason Google finish reason
     *
     * @return string Response finish reason constant
     */
    protected function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'STOP' => Response::FINISH_STOP,
            'TOOL_CALL', 'FUNCTION_CALL' => Response::FINISH_TOOL_CALLS,
            'MAX_TOKENS' => Response::FINISH_LENGTH,
            'SAFETY', 'RECITATION' => Response::FINISH_CONTENT_FILTER,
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

        return new ToolCall(
            $this->generateToolCallId(),
            $data['functionCall']['name'] ?? '',
            $data['functionCall']['args'] ?? [],
            'function'
        );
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
            if (is_object($tool) && method_exists($tool, 'toGoogleFormat')) {
                return $tool->toGoogleFormat();
            }

            // If already in correct format
            if (isset($tool['parameters']['type'])) {
                return [
                    'name' => $tool['name'] ?? '',
                    'description' => $tool['description'] ?? '',
                    'parameters' => $tool['parameters'],
                ];
            }

            // Convert from generic format
            return [
                'name' => $tool['name'] ?? '',
                'description' => $tool['description'] ?? '',
                'parameters' => $tool['parameters'] ?? [
                    'type' => 'object',
                    'properties' => new stdClass(),
                ],
            ];
        }, $tools);
    }
}

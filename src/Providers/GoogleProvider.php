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

/**
 * Google Gemini provider implementation.
 *
 * Supports Gemini Pro, Gemini Pro Vision and other Google AI models.
 *
 * @package AgentPHP\Providers
 */
class GoogleProvider extends AbstractProvider
{
    /**
     * Provider name constant.
     */
    public const NAME = 'google';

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
    protected function getEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? 'https://generativelanguage.googleapis.com/v1';
        $model = $this->config->getModel();

        return rtrim($baseUrl, '/') . "/models/{$model}:generateContent";
    }

    /**
     * Gets the streaming endpoint URL.
     *
     * @return string
     */
    protected function getStreamingEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? 'https://generativelanguage.googleapis.com/v1';
        $model = $this->config->getModel();

        return rtrim($baseUrl, '/') . "/models/{$model}:streamGenerateContent?alt=sse";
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
        // Separate system instruction from content
        $systemInstruction = null;
        $contents = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $systemInstruction = $message['content'];
            } else {
                $contents[] = $this->formatMessage($message);
            }
        }

        $payload = [
            'contents' => $contents,
        ];

        // Add system instruction
        if ($systemInstruction !== null) {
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
            $payload['tools'] = [
                ['functionDeclarations' => $this->formatTools($tools)],
            ];

            // Tool config
            if (isset($options['tool_choice'])) {
                $payload['toolConfig'] = $this->formatToolConfig($options['tool_choice']);
            }
        }

        // Safety settings
        if (isset($options['safety_settings']) || isset($options['safetySettings'])) {
            $payload['safetySettings'] = $options['safety_settings'] ?? $options['safetySettings'];
        }

        return $payload;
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
     * Formats a single message for Google API.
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
                if ($tc instanceof ToolCall) {
                    $parts[] = [
                        'functionCall' => [
                            'name' => $tc->getName(),
                            'args' => $tc->getArguments(),
                        ],
                    ];
                } else {
                    $parts[] = [
                        'functionCall' => [
                            'name' => $tc['name'] ?? $tc['function']['name'] ?? '',
                            'args' => $tc['arguments'] ?? $tc['input'] ?? $tc['function']['arguments'] ?? [],
                        ],
                    ];
                }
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
     *
     * @return string
     */
    protected function generateToolCallId(): string
    {
        return 'call_' . bin2hex(random_bytes(12));
    }

    /**
     * Maps Google finish reason to Response constants.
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
     */
    protected function parseToolCall(array $data): ToolCall
    {
        return new ToolCall(
            $this->generateToolCallId(),
            $data['functionCall']['name'] ?? '',
            $data['functionCall']['args'] ?? [],
            'function'
        );
    }

    /**
     * {@inheritdoc}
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
                    'properties' => new \stdClass(),
                ],
            ];
        }, $tools);
    }

    /**
     * Creates a Google provider with the given API key.
     *
     * @param string $apiKey The API key
     * @param string $model  The model to use
     *
     * @return self
     */
    public static function create(
        string $apiKey,
        string $model = 'gemini-pro'
    ): self {
        $config = ProviderConfig::forGoogle($apiKey, $model);

        return new self($config);
    }
}

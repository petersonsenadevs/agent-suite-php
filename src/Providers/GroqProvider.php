<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Tools\ToolCall;
use GuzzleHttp\ClientInterface;

/**
 * Groq provider for ultra-fast LLM inference.
 *
 * Groq provides extremely fast inference for open-source models
 * like Llama, Mixtral, and Gemma using their custom LPU hardware.
 *
 * Features:
 * - OpenAI-compatible API
 * - Sub-second response times
 * - Support for Llama 3.1, Mixtral, Gemma
 * - Tool calling support
 * - Streaming support
 *
 * @see https://groq.com/
 * @see https://console.groq.com/docs/quickstart
 */
class GroqProvider extends AbstractProvider
{
    /** Provider name */
    protected string $name = 'groq';

    /** Default base URL */
    protected string $baseUrl = 'https://api.groq.com/openai/v1';

    /** Models that support tool calling */
    private const TOOL_CAPABLE_MODELS = [
        'llama-3.1-70b-versatile',
        'llama-3.1-8b-instant',
        'llama3-groq-70b-8192-tool-use-preview',
        'llama3-groq-8b-8192-tool-use-preview',
        'mixtral-8x7b-32768',
    ];

    /**
     * Creates a new GroqProvider instance.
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
     * Creates a Groq provider instance.
     *
     * @param string $apiKey The Groq API key
     * @param string $model The model to use
     */
    public static function create(
        string $apiKey,
        string $model = 'llama-3.1-70b-versatile'
    ): self {
        $config = ProviderConfig::forGroq($apiKey, $model);

        return new self($config);
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * {@inheritdoc}
     */
    protected function getEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? $this->baseUrl;

        return rtrim($baseUrl, '/') . '/chat/completions';
    }

    /**
     * {@inheritdoc}
     */
    protected function getHeaders(): array
    {
        return [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $this->config->getApiKey(),
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function formatRequest(array $messages, array $options): array
    {
        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $this->formatMessagesForGroq($messages),
            'stream' => $options['stream'] ?? false,
        ];

        // Temperature
        if (isset($options['temperature'])) {
            $payload['temperature'] = $options['temperature'];
        } elseif ($this->config->getDefaultOption('temperature') !== null) {
            $payload['temperature'] = $this->config->getDefaultOption('temperature');
        }

        // Max tokens
        if (isset($options['max_tokens'])) {
            $payload['max_tokens'] = $options['max_tokens'];
        } elseif ($this->config->getDefaultOption('max_tokens') !== null) {
            $payload['max_tokens'] = $this->config->getDefaultOption('max_tokens');
        }

        // Top P
        if (isset($options['top_p'])) {
            $payload['top_p'] = $options['top_p'];
        }

        // Stop sequences
        if (isset($options['stop'])) {
            $payload['stop'] = $options['stop'];
        }

        // Seed for reproducibility
        if (isset($options['seed'])) {
            $payload['seed'] = $options['seed'];
        }

        // Response format (JSON mode)
        if (isset($options['response_format'])) {
            $payload['response_format'] = $options['response_format'];
        }

        // Tools support
        if (!empty($options['tools'])) {
            $payload['tools'] = $this->formatTools($options['tools']);

            // Tool choice
            if (isset($options['tool_choice'])) {
                $payload['tool_choice'] = $options['tool_choice'];
            }
        }

        // Frequency penalty
        if (isset($options['frequency_penalty'])) {
            $payload['frequency_penalty'] = $options['frequency_penalty'];
        }

        // Presence penalty
        if (isset($options['presence_penalty'])) {
            $payload['presence_penalty'] = $options['presence_penalty'];
        }

        return $payload;
    }

    /**
     * {@inheritdoc}
     */
    protected function parseResponse(array $response): Response
    {
        $choice = $response['choices'][0] ?? [];
        $messageData = $choice['message'] ?? [];
        $content = $messageData['content'] ?? '';

        // Parse tool calls if present
        $toolCalls = [];
        if (!empty($messageData['tool_calls'])) {
            $toolCalls = $this->createToolCalls($messageData['tool_calls']);
        }

        // Create usage data
        $usage = null;
        if (isset($response['usage'])) {
            $usage = new Usage(
                $response['usage']['prompt_tokens'] ?? 0,
                $response['usage']['completion_tokens'] ?? 0
            );
        }

        // Determine finish reason
        $finishReason = $this->mapFinishReason($choice['finish_reason'] ?? 'stop');

        // Create Message object
        $message = Message::assistant($content);

        // Create metadata with Groq-specific info
        $metadata = Metadata::fromArray([
            'id' => $response['id'] ?? null,
            'model' => $response['model'] ?? $this->config->getModel(),
            'created' => $response['created'] ?? null,
            'system_fingerprint' => $response['system_fingerprint'] ?? null,
            'x_groq' => $response['x_groq'] ?? null, // Groq-specific metadata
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
     * {@inheritdoc}
     */
    protected function parseToolCall(array $data): ToolCall
    {
        $arguments = $data['function']['arguments'] ?? '{}';

        // Parse JSON arguments
        if (is_string($arguments)) {
            $arguments = json_decode($arguments, true) ?? [];
        }

        return new ToolCall(
            $data['id'] ?? uniqid('call_'),
            $data['function']['name'] ?? '',
            $arguments
        );
    }

    /**
     * {@inheritdoc}
     */
    protected function formatTools(array $tools): array
    {
        return array_map(function ($tool) {
            // If already in OpenAI format
            if (isset($tool['type']) && $tool['type'] === 'function') {
                return $tool;
            }

            // Convert from simple format
            return [
                'type' => 'function',
                'function' => [
                    'name' => $tool['name'] ?? '',
                    'description' => $tool['description'] ?? '',
                    'parameters' => $tool['parameters'] ?? ['type' => 'object', 'properties' => []],
                ],
            ];
        }, $tools);
    }

    /**
     * Formats messages for Groq's API (OpenAI-compatible).
     *
     * @param array $messages The messages to format
     */
    private function formatMessagesForGroq(array $messages): array
    {
        $formatted = [];

        foreach ($messages as $message) {
            $role = $message['role'] ?? 'user';
            $content = $message['content'] ?? '';

            // Handle tool results
            if ($role === 'tool') {
                $formatted[] = [
                    'role' => 'tool',
                    'content' => is_string($content) ? $content : json_encode($content),
                    'tool_call_id' => $message['tool_call_id'] ?? '',
                ];
                continue;
            }

            // Handle assistant messages with tool calls
            if ($role === 'assistant' && !empty($message['tool_calls'])) {
                $formatted[] = [
                    'role' => 'assistant',
                    'content' => $content ?: null,
                    'tool_calls' => $message['tool_calls'],
                ];
                continue;
            }

            // Handle multimodal content (images) - Groq doesn't support yet
            if (is_array($content)) {
                $textContent = '';
                foreach ($content as $part) {
                    if (isset($part['type']) && $part['type'] === 'text') {
                        $textContent .= $part['text'];
                    }
                }
                $content = $textContent;
            }

            $formatted[] = [
                'role' => $role,
                'content' => $content,
            ];
        }

        return $formatted;
    }

    /**
     * Maps Groq finish reasons to standard finish reasons.
     */
    private function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'stop' => Response::FINISH_STOP,
            'length' => Response::FINISH_LENGTH,
            'tool_calls' => Response::FINISH_TOOL_CALLS,
            'content_filter' => Response::FINISH_CONTENT_FILTER,
            default => Response::FINISH_STOP,
        };
    }

    /**
     * {@inheritdoc}
     */
    public function supportsTools(): bool
    {
        $model = strtolower($this->config->getModel());

        foreach (self::TOOL_CAPABLE_MODELS as $capable) {
            if (str_contains($model, strtolower($capable))) {
                return true;
            }
        }

        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsFunctionCalling(): bool
    {
        return $this->supportsTools();
    }

    /**
     * Gets available models from Groq.
     *
     * @return array List of available models
     */
    public function listModels(): array
    {
        $baseUrl = $this->config->getBaseUrl() ?? $this->baseUrl;
        $endpoint = rtrim($baseUrl, '/') . '/models';

        $response = $this->httpClient->request('GET', $endpoint, [
            'headers' => $this->getHeaders(),
        ]);

        $data = json_decode((string) $response->getBody(), true);

        return $data['data'] ?? [];
    }

    /**
     * Gets the list of recommended models.
     *
     * @return array Model information
     */
    public static function getRecommendedModels(): array
    {
        return [
            [
                'id' => 'llama-3.1-70b-versatile',
                'name' => 'Llama 3.1 70B Versatile',
                'context_window' => 131072,
                'description' => 'Most capable Llama model, best for complex tasks',
            ],
            [
                'id' => 'llama-3.1-8b-instant',
                'name' => 'Llama 3.1 8B Instant',
                'context_window' => 131072,
                'description' => 'Fast and efficient, good for simple tasks',
            ],
            [
                'id' => 'mixtral-8x7b-32768',
                'name' => 'Mixtral 8x7B',
                'context_window' => 32768,
                'description' => 'Mixture of experts model, balanced performance',
            ],
            [
                'id' => 'gemma2-9b-it',
                'name' => 'Gemma 2 9B IT',
                'context_window' => 8192,
                'description' => 'Google Gemma model, instruction-tuned',
            ],
            [
                'id' => 'llama3-groq-70b-8192-tool-use-preview',
                'name' => 'Llama 3 70B Tool Use',
                'context_window' => 8192,
                'description' => 'Optimized for tool/function calling',
            ],
        ];
    }
}

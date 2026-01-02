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

/**
 * OpenRouter provider for accessing 400+ models from 50+ providers.
 *
 * OpenRouter provides a unified API gateway that normalizes requests across
 * multiple LLM providers (OpenAI, Anthropic, Google, etc.) with features like:
 * - Automatic fallback to backup models
 * - Smart model routing (:floor for cheapest, :nitro for fastest)
 * - Consistent API response format
 * - Tool calling support
 * - Streaming support
 *
 * @see https://openrouter.ai/
 * @see https://openrouter.ai/docs/api/overview
 */
class OpenRouterProvider extends AbstractProvider
{
    /** Provider name */
    protected string $name = 'openrouter';

    /** Default base URL */
    protected string $baseUrl = 'https://openrouter.ai/api/v1';

    /**
     * Creates a new OpenRouter provider instance.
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
     * Creates an OpenRouter provider with the given API key.
     *
     * @param string $apiKey The OpenRouter API key
     * @param string $model The model to use (e.g., 'openai/gpt-4', 'anthropic/claude-3-sonnet')
     */
    public static function create(
        string $apiKey,
        string $model = 'openai/gpt-4-turbo'
    ): self {
        $config = ProviderConfig::forOpenRouter($apiKey, $model);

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
            'messages' => $messages,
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

        // Provider routing (OpenRouter specific)
        if (isset($options['provider'])) {
            $payload['provider'] = $options['provider'];
        }

        // Models fallback array
        if (isset($options['models'])) {
            $payload['models'] = $options['models'];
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

        // Create metadata with OpenRouter-specific info
        $metadata = Metadata::fromArray([
            'id' => $response['id'] ?? null,
            'model' => $response['model'] ?? $this->config->getModel(),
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
     * Maps OpenRouter finish reasons to standard finish reasons.
     */
    private function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'stop' => Response::FINISH_STOP,
            'length' => Response::FINISH_LENGTH,
            'tool_calls' => Response::FINISH_TOOL_CALLS,
            'content_filter' => Response::FINISH_CONTENT_FILTER,
            'error' => Response::FINISH_STOP,
            default => Response::FINISH_STOP,
        };
    }

    /**
     * {@inheritdoc}
     */
    public function supportsTools(): bool
    {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsFunctionCalling(): bool
    {
        return true;
    }

    /**
     * Gets available models from OpenRouter.
     *
     * @return array List of available models
     */
    public function listModels(): array
    {
        $baseUrl = $this->config->getBaseUrl() ?? $this->baseUrl;
        $endpoint = rtrim($baseUrl, '/') . '/models';

        $response = $this->httpClient->request('GET', $endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->config->getApiKey(),
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);

        return $data['data'] ?? [];
    }

    /**
     * Gets recommended models from OpenRouter.
     *
     * @return array List of recommended models
     */
    public static function getRecommendedModels(): array
    {
        return [
            [
                'id' => 'openai/gpt-4-turbo',
                'name' => 'OpenAI GPT-4 Turbo',
                'description' => 'Most capable OpenAI model',
            ],
            [
                'id' => 'openai/gpt-4',
                'name' => 'OpenAI GPT-4',
                'description' => 'OpenAI GPT-4 standard',
            ],
            [
                'id' => 'anthropic/claude-3-opus',
                'name' => 'Claude 3 Opus',
                'description' => 'Most capable Anthropic model',
            ],
            [
                'id' => 'anthropic/claude-3-sonnet',
                'name' => 'Claude 3 Sonnet',
                'description' => 'Balanced Anthropic model',
            ],
            [
                'id' => 'google/gemini-pro',
                'name' => 'Google Gemini Pro',
                'description' => 'Google Gemini Pro model',
            ],
            [
                'id' => 'meta-llama/llama-3-70b-instruct',
                'name' => 'Llama 3 70B Instruct',
                'description' => 'Meta Llama 3 70B instruction-tuned',
            ],
        ];
    }
}

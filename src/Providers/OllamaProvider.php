<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Tools\ToolCall;
use GuzzleHttp\ClientInterface;

/**
 * Ollama provider for local LLM inference.
 *
 * Ollama allows running large language models locally without
 * requiring an API key. Supports models like Llama, Mistral, etc.
 *
 * @see https://ollama.ai/
 */
class OllamaProvider extends AbstractProvider
{
    /** Provider name */
    protected string $name = 'ollama';

    /** Default base URL */
    protected string $baseUrl = 'http://localhost:11434';

    /**
     * Creates a new OllamaProvider instance.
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
     * Creates a provider for a local Ollama instance.
     *
     * @param string $model The model name (e.g., 'llama3.1', 'mistral', 'codellama')
     * @param string $baseUrl The Ollama server URL
     */
    public static function create(
        string $model = 'llama3.1',
        string $baseUrl = 'http://localhost:11434'
    ): self {
        $config = new ProviderConfig([
            'provider' => 'ollama',
            'model' => $model,
            'base_url' => $baseUrl,
        ]);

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
        $baseUrl = $this->config->get('base_url', $this->baseUrl);

        return rtrim($baseUrl, '/') . '/api/chat';
    }

    /**
     * {@inheritdoc}
     */
    protected function getHeaders(): array
    {
        return [
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function formatRequest(array $messages, array $options): array
    {
        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $this->formatMessagesForOllama($messages),
            'stream' => false,
        ];

        // Temperature
        if (isset($options['temperature'])) {
            $payload['options']['temperature'] = $options['temperature'];
        } elseif ($this->config->getTemperature() !== null) {
            $payload['options']['temperature'] = $this->config->getTemperature();
        }

        // Max tokens (Ollama uses num_predict)
        if (isset($options['max_tokens'])) {
            $payload['options']['num_predict'] = $options['max_tokens'];
        } elseif ($this->config->getMaxTokens() !== null) {
            $payload['options']['num_predict'] = $this->config->getMaxTokens();
        }

        // Top P
        if (isset($options['top_p'])) {
            $payload['options']['top_p'] = $options['top_p'];
        }

        // Top K
        if (isset($options['top_k'])) {
            $payload['options']['top_k'] = $options['top_k'];
        }

        // Seed for reproducibility
        if (isset($options['seed'])) {
            $payload['options']['seed'] = $options['seed'];
        }

        // Tools support (if model supports it)
        if (!empty($options['tools'])) {
            $payload['tools'] = $this->formatTools($options['tools']);
        }

        // Format (for JSON mode)
        if (isset($options['format'])) {
            $payload['format'] = $options['format'];
        }

        // Keep alive
        if (isset($options['keep_alive'])) {
            $payload['keep_alive'] = $options['keep_alive'];
        }

        return $payload;
    }

    /**
     * {@inheritdoc}
     */
    protected function parseResponse(array $response): Response
    {
        $message = $response['message'] ?? [];
        $content = $message['content'] ?? '';

        // Parse tool calls if present
        $toolCalls = [];
        if (!empty($message['tool_calls'])) {
            $toolCalls = $this->createToolCalls($message['tool_calls']);
        }

        // Create usage data
        $usage = null;
        if (isset($response['prompt_eval_count']) || isset($response['eval_count'])) {
            $usage = new Usage(
                $response['prompt_eval_count'] ?? 0,
                $response['eval_count'] ?? 0
            );
        }

        return new Response(
            $content,
            $usage,
            $toolCalls,
            [
                'model' => $response['model'] ?? $this->config->getModel(),
                'created_at' => $response['created_at'] ?? null,
                'done' => $response['done'] ?? true,
                'done_reason' => $response['done_reason'] ?? null,
                'total_duration' => $response['total_duration'] ?? null,
                'load_duration' => $response['load_duration'] ?? null,
                'prompt_eval_duration' => $response['prompt_eval_duration'] ?? null,
                'eval_duration' => $response['eval_duration'] ?? null,
            ]
        );
    }

    /**
     * {@inheritdoc}
     */
    protected function parseToolCall(array $data): ToolCall
    {
        return new ToolCall(
            $data['id'] ?? uniqid('tool_'),
            $data['function']['name'] ?? '',
            $data['function']['arguments'] ?? []
        );
    }

    /**
     * {@inheritdoc}
     */
    protected function formatTools(array $tools): array
    {
        return array_map(function ($tool) {
            // If already in OpenAI format, convert to Ollama format
            if (isset($tool['type']) && $tool['type'] === 'function') {
                return [
                    'type' => 'function',
                    'function' => $tool['function'],
                ];
            }

            return $tool;
        }, $tools);
    }

    /**
     * Formats messages for Ollama's API format.
     *
     * @param array $messages The messages to format
     */
    private function formatMessagesForOllama(array $messages): array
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
                    'tool_call_id' => $message['tool_call_id'] ?? null,
                ];
                continue;
            }

            // Handle assistant messages with tool calls
            if ($role === 'assistant' && !empty($message['tool_calls'])) {
                $formatted[] = [
                    'role' => 'assistant',
                    'content' => $content,
                    'tool_calls' => $message['tool_calls'],
                ];
                continue;
            }

            // Handle multimodal content (images)
            if (is_array($content)) {
                $images = [];
                $textContent = '';

                foreach ($content as $part) {
                    if ($part['type'] === 'text') {
                        $textContent .= $part['text'];
                    } elseif ($part['type'] === 'image_url') {
                        // Extract base64 image data
                        $imageUrl = $part['image_url']['url'] ?? '';
                        if (str_starts_with($imageUrl, 'data:')) {
                            $base64 = preg_replace('/^data:image\/\w+;base64,/', '', $imageUrl);
                            $images[] = $base64;
                        }
                    }
                }

                $formatted[] = [
                    'role' => $role,
                    'content' => $textContent,
                    'images' => $images,
                ];
                continue;
            }

            $formatted[] = [
                'role' => $role,
                'content' => $content,
            ];
        }

        return $formatted;
    }

    /**
     * Lists available models on the Ollama server.
     *
     * @return array List of model information
     */
    public function listModels(): array
    {
        $baseUrl = $this->config->get('base_url', $this->baseUrl);
        $endpoint = rtrim($baseUrl, '/') . '/api/tags';

        $response = $this->httpClient->request('GET', $endpoint, [
            'headers' => $this->getHeaders(),
        ]);

        $data = json_decode((string) $response->getBody(), true);

        return $data['models'] ?? [];
    }

    /**
     * Pulls (downloads) a model from the Ollama library.
     *
     * @param string $model The model name to pull
     * @param bool $stream Whether to stream progress
     *
     * @return array Pull status information
     */
    public function pullModel(string $model, bool $stream = false): array
    {
        $baseUrl = $this->config->get('base_url', $this->baseUrl);
        $endpoint = rtrim($baseUrl, '/') . '/api/pull';

        $response = $this->httpClient->request('POST', $endpoint, [
            'headers' => $this->getHeaders(),
            'json' => [
                'name' => $model,
                'stream' => $stream,
            ],
        ]);

        return json_decode((string) $response->getBody(), true) ?? [];
    }

    /**
     * Shows information about a specific model.
     *
     * @param string $model The model name
     *
     * @return array Model information
     */
    public function showModel(string $model): array
    {
        $baseUrl = $this->config->get('base_url', $this->baseUrl);
        $endpoint = rtrim($baseUrl, '/') . '/api/show';

        $response = $this->httpClient->request('POST', $endpoint, [
            'headers' => $this->getHeaders(),
            'json' => [
                'name' => $model,
            ],
        ]);

        return json_decode((string) $response->getBody(), true) ?? [];
    }

    /**
     * Generates embeddings for the given text.
     *
     * @param string $text The text to embed
     * @param string|null $model Optional model override
     *
     * @return array The embedding vector
     */
    public function embeddings(string $text, ?string $model = null): array
    {
        $baseUrl = $this->config->get('base_url', $this->baseUrl);
        $endpoint = rtrim($baseUrl, '/') . '/api/embeddings';

        $response = $this->httpClient->request('POST', $endpoint, [
            'headers' => $this->getHeaders(),
            'json' => [
                'model' => $model ?? $this->config->getModel(),
                'prompt' => $text,
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);

        return $data['embedding'] ?? [];
    }

    /**
     * Checks if the Ollama server is running and accessible.
     *
     * @return bool True if the server is accessible
     */
    public function isAvailable(): bool
    {
        try {
            $baseUrl = $this->config->get('base_url', $this->baseUrl);
            $response = $this->httpClient->request('GET', $baseUrl, [
                'timeout' => 5,
            ]);

            return $response->getStatusCode() === 200;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function supportsTools(): bool
    {
        // Only some Ollama models support tool calling
        $model = strtolower($this->config->getModel());

        // Models known to support tool calling
        $toolSupportingModels = [
            'llama3.1',
            'llama3.2',
            'mistral',
            'mixtral',
            'command-r',
        ];

        foreach ($toolSupportingModels as $supported) {
            if (str_contains($model, $supported)) {
                return true;
            }
        }

        return false;
    }
}

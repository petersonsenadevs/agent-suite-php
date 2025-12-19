<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Exceptions\RateLimitException;
use AgentPHP\Exceptions\TimeoutException;
use AgentPHP\Tools\ToolCall;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;

/**
 * Abstract base class for LLM providers.
 *
 * This class provides common functionality for all LLM provider implementations,
 * including HTTP client management, request sending, and error handling.
 *
 * @package AgentPHP\Providers
 */
abstract class AbstractProvider implements ProviderInterface
{
    /**
     * @var ProviderConfig Provider configuration
     */
    protected ProviderConfig $config;

    /**
     * @var ClientInterface HTTP client
     */
    protected ClientInterface $httpClient;

    /**
     * @var array Registered tools
     */
    protected array $tools = [];

    /**
     * Creates a new provider instance.
     *
     * @param ProviderConfig       $config     Provider configuration
     * @param ClientInterface|null $httpClient Optional HTTP client
     */
    public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
    {
        $this->config = $config;
        $this->httpClient = $httpClient ?? $this->createDefaultHttpClient();
    }

    /**
     * Creates the default HTTP client.
     *
     * @return ClientInterface
     */
    protected function createDefaultHttpClient(): ClientInterface
    {
        return new Client([
            'timeout' => $this->config->getTimeout(),
            'connect_timeout' => 10,
            'http_errors' => false,
        ]);
    }

    /**
     * Gets the API endpoint URL.
     *
     * @return string
     */
    abstract protected function getEndpoint(): string;

    /**
     * Formats the request payload for the provider.
     *
     * @param array $messages The messages to send
     * @param array $options  Request options
     *
     * @return array The formatted request payload
     */
    abstract protected function formatRequest(array $messages, array $options): array;

    /**
     * Parses the provider response into a Response object.
     *
     * @param array $response The raw response data
     *
     * @return Response
     */
    abstract protected function parseResponse(array $response): Response;

    /**
     * Gets the request headers.
     *
     * @return array
     */
    abstract protected function getHeaders(): array;

    /**
     * {@inheritdoc}
     */
    public function chat(array $messages, array $options = [])
    {
        $formattedMessages = $this->formatMessages($messages);
        $payload = $this->formatRequest($formattedMessages, $options);

        $responseData = $this->sendRequest($payload);

        return $this->parseResponse($responseData);
    }

    /**
     * {@inheritdoc}
     */
    public function chatStream(array $messages, array $options = []): StreamInterface
    {
        throw ProviderException::unsupportedOperation(
            $this->getName(),
            'streaming'
        );
    }

    /**
     * Sends a streaming request to the provider API.
     *
     * @param array  $payload  The request payload
     * @param string $endpoint Optional custom endpoint
     *
     * @return \Psr\Http\Message\ResponseInterface The streaming response
     *
     * @throws ProviderException
     * @throws RateLimitException
     */
    protected function sendStreamingRequest(array $payload, ?string $endpoint = null): ResponseInterface
    {
        try {
            $response = $this->httpClient->request('POST', $endpoint ?? $this->getEndpoint(), [
                'headers' => $this->getHeaders(),
                'json' => $payload,
                'stream' => true,
                'timeout' => $this->config->getTimeout(),
            ]);

            $statusCode = $response->getStatusCode();

            // Handle errors
            if ($statusCode === 429) {
                $retryAfter = $this->parseRetryAfter($response);
                throw RateLimitException::providerLimit($this->getName(), $retryAfter);
            }

            if ($statusCode === 401 || $statusCode === 403) {
                throw ProviderException::authenticationFailed($this->getName());
            }

            if ($statusCode >= 400) {
                $body = (string) $response->getBody();
                $data = json_decode($body, true) ?? [];
                $errorMessage = $this->extractErrorMessage($data);
                throw new ProviderException(
                    $errorMessage,
                    ProviderException::CODE_PROVIDER,
                    null,
                    ['response' => $data],
                    $this->getName(),
                    $statusCode
                );
            }

            return $response;
        } catch (ConnectException $e) {
            throw ProviderException::connectionFailed(
                $this->getName(),
                $e->getMessage(),
                $e
            );
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                $response = $e->getResponse();
                $statusCode = $response->getStatusCode();

                if ($statusCode === 429) {
                    $retryAfter = $this->parseRetryAfter($response);
                    throw RateLimitException::providerLimit($this->getName(), $retryAfter);
                }

                $body = (string) $response->getBody();
                $data = json_decode($body, true) ?? [];
                throw new ProviderException(
                    $this->extractErrorMessage($data),
                    ProviderException::CODE_PROVIDER,
                    $e,
                    ['response' => $data],
                    $this->getName(),
                    $statusCode
                );
            }

            throw ProviderException::connectionFailed(
                $this->getName(),
                $e->getMessage(),
                $e
            );
        }
    }

    /**
     * Checks if the provider supports streaming.
     *
     * @return bool
     */
    public function supportsStreaming(): bool
    {
        return true;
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
     * Sets the tools available for the provider.
     *
     * @param array $tools Tool definitions
     *
     * @return self
     */
    public function setTools(array $tools): self
    {
        $this->tools = $tools;

        return $this;
    }

    /**
     * Gets the current tools.
     *
     * @return array
     */
    public function getTools(): array
    {
        return $this->tools;
    }

    /**
     * Gets the provider configuration.
     *
     * @return ProviderConfig
     */
    public function getConfig(): ProviderConfig
    {
        return $this->config;
    }

    /**
     * Gets the current model.
     *
     * @return string
     */
    public function getModel(): string
    {
        return $this->config->getModel();
    }

    /**
     * Sends a request to the provider API.
     *
     * @param array $payload The request payload
     *
     * @return array The response data
     *
     * @throws ProviderException
     * @throws RateLimitException
     * @throws TimeoutException
     */
    protected function sendRequest(array $payload): array
    {
        try {
            $response = $this->httpClient->request('POST', $this->getEndpoint(), [
                'headers' => $this->getHeaders(),
                'json' => $payload,
                'timeout' => $this->config->getTimeout(),
            ]);

            return $this->handleResponse($response);
        } catch (ConnectException $e) {
            throw ProviderException::connectionFailed(
                $this->getName(),
                $e->getMessage(),
                $e
            );
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                return $this->handleResponse($e->getResponse());
            }

            throw ProviderException::connectionFailed(
                $this->getName(),
                $e->getMessage(),
                $e
            );
        }
    }

    /**
     * Handles the HTTP response.
     *
     * @param ResponseInterface $response The HTTP response
     *
     * @return array The decoded response data
     *
     * @throws ProviderException
     * @throws RateLimitException
     */
    protected function handleResponse(ResponseInterface $response): array
    {
        $statusCode = $response->getStatusCode();
        $body = (string) $response->getBody();
        $data = json_decode($body, true) ?? [];

        // Handle rate limits
        if ($statusCode === 429) {
            $retryAfter = $this->parseRetryAfter($response);
            throw RateLimitException::providerLimit($this->getName(), $retryAfter);
        }

        // Handle authentication errors
        if ($statusCode === 401 || $statusCode === 403) {
            throw ProviderException::authenticationFailed($this->getName());
        }

        // Handle other errors
        if ($statusCode >= 400) {
            $errorMessage = $this->extractErrorMessage($data);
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
     * Parses the Retry-After header.
     *
     * @param ResponseInterface $response The HTTP response
     *
     * @return int|null Seconds to wait, or null if not specified
     */
    protected function parseRetryAfter(ResponseInterface $response): ?int
    {
        $retryAfter = $response->getHeaderLine('Retry-After');

        if (empty($retryAfter)) {
            return null;
        }

        // Could be seconds or a date
        if (is_numeric($retryAfter)) {
            return (int) $retryAfter;
        }

        // Try parsing as date
        $date = strtotime($retryAfter);
        if ($date !== false) {
            return max(0, $date - time());
        }

        return null;
    }

    /**
     * Extracts error message from response data.
     *
     * @param array $data Response data
     *
     * @return string Error message
     */
    protected function extractErrorMessage(array $data): string
    {
        // Common error structures
        if (isset($data['error']['message'])) {
            return $data['error']['message'];
        }

        if (isset($data['error'])) {
            return is_string($data['error']) ? $data['error'] : json_encode($data['error']);
        }

        if (isset($data['message'])) {
            return $data['message'];
        }

        return 'Unknown error from provider: ' . $this->getName();
    }

    /**
     * Formats messages for the API.
     *
     * @param array $messages Messages (can be Message objects or arrays)
     *
     * @return array Formatted messages
     */
    protected function formatMessages(array $messages): array
    {
        return array_map(function ($message) {
            if ($message instanceof Message) {
                return $message->toArray();
            }

            return $message;
        }, $messages);
    }

    /**
     * Creates a Usage object from response data.
     *
     * @param array $data Usage data
     *
     * @return Usage|null
     */
    protected function createUsage(array $data): ?Usage
    {
        if (empty($data)) {
            return null;
        }

        return new Usage(
            $data['prompt_tokens'] ?? $data['input_tokens'] ?? 0,
            $data['completion_tokens'] ?? $data['output_tokens'] ?? 0,
            $data['cached_tokens'] ?? null
        );
    }

    /**
     * Creates a Message from response data.
     *
     * @param array $data Message data
     *
     * @return Message
     */
    protected function createMessage(array $data): Message
    {
        $role = $data['role'] ?? Message::ROLE_ASSISTANT;
        $content = $data['content'] ?? '';

        return new Message($role, $content);
    }

    /**
     * Creates ToolCall objects from response data.
     *
     * @param array $data Tool calls data
     *
     * @return ToolCall[]
     */
    protected function createToolCalls(array $data): array
    {
        $toolCalls = [];

        foreach ($data as $tc) {
            $toolCalls[] = $this->parseToolCall($tc);
        }

        return $toolCalls;
    }

    /**
     * Parses a single tool call from response data.
     *
     * @param array $data Tool call data
     *
     * @return ToolCall
     */
    abstract protected function parseToolCall(array $data): ToolCall;

    /**
     * Formats tools for the provider.
     *
     * @param array $tools Tool definitions
     *
     * @return array Provider-specific tool format
     */
    abstract protected function formatTools(array $tools): array;
}

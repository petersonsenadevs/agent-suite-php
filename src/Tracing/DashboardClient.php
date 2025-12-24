<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

use AgentPHP\Core\Agent;
use AgentPHP\Tracing\Exporters\HttpExporter;

/**
 * Client for communicating with the AgentPHP Dashboard.
 *
 * Handles agent registration and trace exporter configuration.
 */
class DashboardClient
{
    /** @var string Dashboard base URL */
    private string $baseUrl;

    /** @var string API key for authentication */
    private string $apiKey;

    /** @var array Options (project, environment, version, tags, description) */
    private array $options;

    /** @var string|null Registered agent ID */
    private ?string $agentId = null;

    /** @var bool Whether registration was successful */
    private bool $registered = false;

    /**
     * Creates a new DashboardClient.
     *
     * @param string $baseUrl Dashboard base URL (e.g., 'http://localhost:4000')
     * @param string $apiKey API key (e.g., 'aphp_sk_...')
     * @param array $options Additional options
     */
    public function __construct(string $baseUrl, string $apiKey, array $options = [])
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
        $this->options = $options;
    }

    /**
     * Creates a DashboardClient from environment variables.
     *
     * @param array $options Additional options
     * @return self|null Returns null if environment variables are not set
     */
    public static function fromEnvironment(array $options = []): ?self
    {
        $baseUrl = $_ENV['AGENTPHP_DASHBOARD_URL'] ?? getenv('AGENTPHP_DASHBOARD_URL');
        $apiKey = $_ENV['AGENTPHP_API_KEY'] ?? getenv('AGENTPHP_API_KEY');

        if (!$baseUrl || !$apiKey) {
            return null;
        }

        return new self($baseUrl, $apiKey, $options);
    }

    /**
     * Registers an agent with the dashboard.
     *
     * @param Agent $agent The agent to register
     * @return bool True if registration was successful
     */
    public function register(Agent $agent): bool
    {
        $schema = AgentSchema::fromAgent($agent);
        $this->agentId = $schema->getAgentId();

        $payload = [
            'agent_id' => $this->agentId,
            'name' => $agent->getConfig()->getName() ?? 'Unnamed Agent',
            'description' => $this->options['description'] ?? '',
            'project' => $this->options['project'] ?? 'default',
            'environment' => $this->options['environment'] ?? 'development',
            'version' => $this->options['version'] ?? '1.0.0',
            'sdk_version' => '1.5.0',
            'tags' => $this->options['tags'] ?? [],
            'schema' => [
                'nodes' => $schema->getNodes(),
                'edges' => $schema->getEdges(),
            ],
            'visualization' => $schema->toVisualizationFormat(),
        ];

        $this->registered = $this->sendRequest('/api/v1/agents/register', $payload);

        return $this->registered;
    }

    /**
     * Configures the global tracer with an HttpExporter for this dashboard.
     *
     * @return HttpExporter The configured exporter
     * @throws \RuntimeException If agent is not registered
     */
    public function configureTracer(): HttpExporter
    {
        if ($this->agentId === null) {
            throw new \RuntimeException('Agent must be registered before configuring tracer');
        }

        $tracer = Tracer::getInstance();
        $tracer->setEnabled(true);

        $exporter = new HttpExporter([
            'endpoint' => $this->baseUrl . '/api/v1/traces/ingest',
            'api_key' => $this->apiKey,
            'agent_id' => $this->agentId,
            'batch_size' => 50,
            'timeout' => 30,
            'global_tags' => [
                'project' => $this->options['project'] ?? 'default',
                'environment' => $this->options['environment'] ?? 'development',
                'version' => $this->options['version'] ?? '1.0.0',
            ],
        ]);

        $tracer->addExporter($exporter);

        return $exporter;
    }

    /**
     * Registers an agent and configures tracing in one call.
     *
     * @param Agent $agent The agent to register
     * @return HttpExporter|null The configured exporter, or null if registration failed
     */
    public function registerAndTrace(Agent $agent): ?HttpExporter
    {
        if (!$this->register($agent)) {
            return null;
        }

        return $this->configureTracer();
    }

    /**
     * Gets the registered agent ID.
     */
    public function getAgentId(): ?string
    {
        return $this->agentId;
    }

    /**
     * Checks if the agent is registered.
     */
    public function isRegistered(): bool
    {
        return $this->registered;
    }

    /**
     * Gets the dashboard base URL.
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Sends a request to the dashboard.
     *
     * @param string $endpoint The API endpoint
     * @param array $payload The request payload
     * @return bool True if request was successful
     */
    private function sendRequest(string $endpoint, array $payload): bool
    {
        $url = $this->baseUrl . $endpoint;
        $jsonPayload = json_encode($payload);

        echo "[DashboardClient] POST {$url}\n";
        echo "[DashboardClient] Payload size: " . strlen($jsonPayload) . " bytes\n";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_VERBOSE => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        curl_close($ch);

        echo "[DashboardClient] HTTP {$httpCode}\n";

        if ($response === false || $errno !== 0) {
            echo "[DashboardClient] ERROR: cURL error {$errno}: {$error}\n";
            error_log('AgentPHP Dashboard: Request failed: ' . $error);
            return false;
        }

        echo "[DashboardClient] Response: {$response}\n";

        if ($httpCode >= 400) {
            echo "[DashboardClient] ERROR: HTTP {$httpCode}\n";
            error_log('AgentPHP Dashboard: HTTP ' . $httpCode . ': ' . $response);
            return false;
        }

        echo "[DashboardClient] SUCCESS\n";
        return true;
    }
}

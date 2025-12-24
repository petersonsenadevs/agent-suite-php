<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

use AgentPHP\Core\Agent;
use AgentPHP\Tracing\Exporters\HttpExporter;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

/**
 * Agent Registry - Handles agent registration with the dashboard.
 *
 * This class manages the lifecycle of agent registration:
 * 1. Register agent configuration/schema with the dashboard
 * 2. Get an API key for trace submission
 * 3. Link traces to registered agents
 *
 * Similar to how LangSmith handles project registration.
 */
class AgentRegistry
{
    /** @var string Dashboard API endpoint */
    private string $dashboardUrl;

    /** @var string|null API key for authentication */
    private ?string $apiKey;

    /** @var string|null Tenant/Organization ID */
    private ?string $tenantId;

    /** @var Client HTTP client */
    private Client $client;

    /** @var array Registered agents cache */
    private array $registeredAgents = [];

    /** @var int Request timeout in seconds */
    private int $timeout;

    /**
     * Creates a new AgentRegistry.
     *
     * @param string $dashboardUrl Dashboard API URL
     * @param string|null $apiKey API key for authentication
     * @param string|null $tenantId Tenant/Organization ID
     * @param array $options Additional options
     */
    public function __construct(
        string $dashboardUrl,
        ?string $apiKey = null,
        ?string $tenantId = null,
        array $options = []
    ) {
        $this->dashboardUrl = rtrim($dashboardUrl, '/');
        $this->apiKey = $apiKey;
        $this->tenantId = $tenantId;
        $this->timeout = $options['timeout'] ?? 30;

        $this->client = $options['client'] ?? new Client([
            'timeout' => $this->timeout,
            'http_errors' => false,
        ]);
    }

    /**
     * Creates a registry instance from environment variables.
     *
     * Looks for:
     * - AGENTPHP_DASHBOARD_URL
     * - AGENTPHP_API_KEY
     * - AGENTPHP_TENANT_ID
     */
    public static function fromEnvironment(): self
    {
        $dashboardUrl = getenv('AGENTPHP_DASHBOARD_URL') ?: 'https://dashboard.agentphp.dev';
        $apiKey = getenv('AGENTPHP_API_KEY') ?: null;
        $tenantId = getenv('AGENTPHP_TENANT_ID') ?: null;

        return new self($dashboardUrl, $apiKey, $tenantId);
    }

    /**
     * Registers an agent with the dashboard.
     *
     * Sends the agent's schema to the dashboard and receives
     * a registration response with tracking information.
     *
     * @param Agent $agent The agent to register
     * @param array $options Registration options:
     *   - project: (string) Project name
     *   - environment: (string) Environment (dev, staging, production)
     *   - version: (string) Agent version
     *   - tags: (array) Additional tags
     *   - description: (string) Agent description
     *
     * @return AgentRegistration Registration result
     *
     * @throws RuntimeException If registration fails
     */
    public function register(Agent $agent, array $options = []): AgentRegistration
    {
        // Generate schema
        $schema = AgentSchema::fromAgent($agent);

        // Check if already registered
        $agentId = $schema->getAgentId();
        if (isset($this->registeredAgents[$agentId])) {
            return $this->registeredAgents[$agentId];
        }

        // Build registration payload
        $payload = [
            'agent_id' => $agentId,
            'name' => $schema->getName() ?? $options['name'] ?? 'Unnamed Agent',
            'schema' => $schema->toArray(),
            'visualization' => $schema->toVisualizationFormat(),
            'project' => $options['project'] ?? 'default',
            'environment' => $options['environment'] ?? 'development',
            'version' => $options['version'] ?? '1.0.0',
            'tags' => $options['tags'] ?? [],
            'description' => $options['description'] ?? null,
            'sdk_version' => $this->getSdkVersion(),
            'registered_at' => date('c'),
        ];

        if ($this->tenantId !== null) {
            $payload['tenant_id'] = $this->tenantId;
        }

        // Send registration request
        $response = $this->sendRequest('POST', '/api/v1/agents/register', $payload);

        // Create registration object
        $registration = new AgentRegistration(
            $agentId,
            $response['trace_key'] ?? $this->apiKey ?? $agentId,
            $response['dashboard_url'] ?? "{$this->dashboardUrl}/agents/{$agentId}",
            $response['trace_endpoint'] ?? "{$this->dashboardUrl}/api/v1/traces",
            $schema,
            $response
        );

        // Cache registration
        $this->registeredAgents[$agentId] = $registration;

        return $registration;
    }

    /**
     * Updates an existing agent registration.
     *
     * @param Agent $agent The agent to update
     * @param array $options Update options
     *
     * @return AgentRegistration Updated registration
     */
    public function update(Agent $agent, array $options = []): AgentRegistration
    {
        $schema = AgentSchema::fromAgent($agent);
        $agentId = $schema->getAgentId();

        $payload = [
            'agent_id' => $agentId,
            'schema' => $schema->toArray(),
            'visualization' => $schema->toVisualizationFormat(),
            'updated_at' => date('c'),
        ];

        if (isset($options['version'])) {
            $payload['version'] = $options['version'];
        }

        $response = $this->sendRequest('PUT', "/api/v1/agents/{$agentId}", $payload);

        $registration = new AgentRegistration(
            $agentId,
            $response['trace_key'] ?? $this->registeredAgents[$agentId]->getTraceKey() ?? $agentId,
            $response['dashboard_url'] ?? "{$this->dashboardUrl}/agents/{$agentId}",
            $response['trace_endpoint'] ?? "{$this->dashboardUrl}/api/v1/traces",
            $schema,
            $response
        );

        $this->registeredAgents[$agentId] = $registration;

        return $registration;
    }

    /**
     * Unregisters an agent.
     *
     * @param string $agentId The agent ID to unregister
     *
     * @return bool Whether unregistration was successful
     */
    public function unregister(string $agentId): bool
    {
        $response = $this->sendRequest('DELETE', "/api/v1/agents/{$agentId}");

        if (isset($this->registeredAgents[$agentId])) {
            unset($this->registeredAgents[$agentId]);
        }

        return $response['success'] ?? true;
    }

    /**
     * Gets a registered agent by ID.
     *
     * @param string $agentId The agent ID
     *
     * @return AgentRegistration|null The registration or null if not found
     */
    public function get(string $agentId): ?AgentRegistration
    {
        if (isset($this->registeredAgents[$agentId])) {
            return $this->registeredAgents[$agentId];
        }

        try {
            $response = $this->sendRequest('GET', "/api/v1/agents/{$agentId}");

            if (isset($response['agent_id'])) {
                $schema = new AgentSchema($response['agent_id'], $response['name'] ?? null);

                return new AgentRegistration(
                    $response['agent_id'],
                    $response['trace_key'] ?? $agentId,
                    $response['dashboard_url'] ?? "{$this->dashboardUrl}/agents/{$agentId}",
                    $response['trace_endpoint'] ?? "{$this->dashboardUrl}/api/v1/traces",
                    $schema,
                    $response
                );
            }
        } catch (RuntimeException $e) {
            // Agent not found
        }

        return null;
    }

    /**
     * Lists all registered agents.
     *
     * @param array $filters Optional filters (project, environment, tags)
     *
     * @return array List of agent summaries
     */
    public function list(array $filters = []): array
    {
        $query = http_build_query($filters);
        $response = $this->sendRequest('GET', "/api/v1/agents?{$query}");

        return $response['agents'] ?? [];
    }

    /**
     * Creates an HttpExporter configured for a registered agent.
     *
     * @param AgentRegistration $registration The agent registration
     * @param array $options Additional exporter options
     *
     * @return HttpExporter Configured exporter
     */
    public function createExporter(AgentRegistration $registration, array $options = []): HttpExporter
    {
        return HttpExporter::create(
            $registration->getTraceEndpoint(),
            $registration->getTraceKey(),
            array_merge([
                'global_tags' => [
                    'agent_id' => $registration->getAgentId(),
                ],
            ], $options)
        );
    }

    /**
     * Registers an agent and sets up tracing automatically.
     *
     * This is a convenience method that:
     * 1. Registers the agent
     * 2. Creates an HttpExporter
     * 3. Configures the tracer
     * 4. Returns a fully configured AgentTracer
     *
     * @param Agent $agent The agent to register and trace
     * @param array $options Registration and tracing options
     *
     * @return AgentTracer Configured tracer attached to the agent
     */
    public function registerAndTrace(Agent $agent, array $options = []): AgentTracer
    {
        // Register agent
        $registration = $this->register($agent, $options);

        // Create exporter
        $exporter = $this->createExporter($registration, $options['exporter'] ?? []);

        // Configure tracer
        $tracer = Tracer::getInstance($options['service_name'] ?? 'agent-php');
        $tracer->addExporter($exporter);

        // Attach to agent
        return AgentTracer::attach($agent, $tracer, $options['tracer'] ?? []);
    }

    /**
     * Sends an HTTP request to the dashboard API.
     *
     * @param string $method HTTP method
     * @param string $path API path
     * @param array|null $body Request body
     *
     * @return array Response data
     *
     * @throws RuntimeException If request fails
     */
    private function sendRequest(string $method, string $path, ?array $body = null): array
    {
        $url = $this->dashboardUrl . $path;

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'AgentPHP-SDK/' . $this->getSdkVersion(),
        ];

        if ($this->apiKey !== null) {
            $headers['Authorization'] = "Bearer {$this->apiKey}";
        }

        if ($this->tenantId !== null) {
            $headers['X-Tenant-ID'] = $this->tenantId;
        }

        $options = [
            'headers' => $headers,
        ];

        if ($body !== null) {
            $options['json'] = $body;
        }

        try {
            $response = $this->client->request($method, $url, $options);
            $statusCode = $response->getStatusCode();
            $responseBody = (string) $response->getBody();

            if ($statusCode >= 400) {
                $error = json_decode($responseBody, true);
                throw new RuntimeException(
                    sprintf(
                        'Dashboard API error: %s (HTTP %d)',
                        $error['message'] ?? $responseBody,
                        $statusCode
                    )
                );
            }

            return json_decode($responseBody, true) ?? [];
        } catch (GuzzleException $e) {
            throw new RuntimeException(
                'Failed to communicate with dashboard: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * Gets the SDK version.
     */
    private function getSdkVersion(): string
    {
        // Try to read from composer.json
        $composerPath = dirname(__DIR__, 2) . '/composer.json';
        if (file_exists($composerPath)) {
            $composer = json_decode(file_get_contents($composerPath), true);
            if (isset($composer['version'])) {
                return $composer['version'];
            }
        }

        return '1.0.0';
    }

    /**
     * Gets the dashboard URL.
     */
    public function getDashboardUrl(): string
    {
        return $this->dashboardUrl;
    }

    /**
     * Gets the API key.
     */
    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    /**
     * Gets the tenant ID.
     */
    public function getTenantId(): ?string
    {
        return $this->tenantId;
    }
}

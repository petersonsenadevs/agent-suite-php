<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

use JsonSerializable;

/**
 * Agent Registration - Result of registering an agent with the dashboard.
 *
 * Contains all the information needed to:
 * - Link traces to this agent
 * - Access the dashboard UI
 * - Configure exporters
 */
class AgentRegistration implements JsonSerializable
{
    /** @var string Unique agent identifier */
    private string $agentId;

    /** @var string API key for trace submission */
    private string $traceKey;

    /** @var string Dashboard URL for this agent */
    private string $dashboardUrl;

    /** @var string Endpoint for trace submission */
    private string $traceEndpoint;

    /** @var AgentSchema The agent's schema */
    private AgentSchema $schema;

    /** @var array Additional response data from registration */
    private array $data;

    /** @var int Registration timestamp */
    private int $registeredAt;

    /**
     * Creates a new AgentRegistration.
     *
     * @param string $agentId Unique agent identifier
     * @param string $traceKey API key for traces
     * @param string $dashboardUrl Dashboard URL
     * @param string $traceEndpoint Trace submission endpoint
     * @param AgentSchema $schema Agent schema
     * @param array $data Additional response data
     */
    public function __construct(
        string $agentId,
        string $traceKey,
        string $dashboardUrl,
        string $traceEndpoint,
        AgentSchema $schema,
        array $data = []
    ) {
        $this->agentId = $agentId;
        $this->traceKey = $traceKey;
        $this->dashboardUrl = $dashboardUrl;
        $this->traceEndpoint = $traceEndpoint;
        $this->schema = $schema;
        $this->data = $data;
        $this->registeredAt = time();
    }

    /**
     * Gets the unique agent identifier.
     */
    public function getAgentId(): string
    {
        return $this->agentId;
    }

    /**
     * Gets the API key for trace submission.
     *
     * This key should be used when configuring the HttpExporter
     * to link traces to this agent.
     */
    public function getTraceKey(): string
    {
        return $this->traceKey;
    }

    /**
     * Gets the dashboard URL for this agent.
     *
     * Direct link to view this agent in the dashboard UI.
     */
    public function getDashboardUrl(): string
    {
        return $this->dashboardUrl;
    }

    /**
     * Gets the trace submission endpoint.
     *
     * Use this endpoint when configuring HttpExporter.
     */
    public function getTraceEndpoint(): string
    {
        return $this->traceEndpoint;
    }

    /**
     * Gets the agent schema.
     */
    public function getSchema(): AgentSchema
    {
        return $this->schema;
    }

    /**
     * Gets additional registration data.
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * Gets a specific data value.
     *
     * @param string $key Data key
     * @param mixed $default Default value
     *
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        return $this->data[$key] ?? $default;
    }

    /**
     * Gets the registration timestamp.
     */
    public function getRegisteredAt(): int
    {
        return $this->registeredAt;
    }

    /**
     * Gets the project name from registration data.
     */
    public function getProject(): ?string
    {
        return $this->data['project'] ?? null;
    }

    /**
     * Gets the environment from registration data.
     */
    public function getEnvironment(): ?string
    {
        return $this->data['environment'] ?? null;
    }

    /**
     * Gets the version from registration data.
     */
    public function getVersion(): ?string
    {
        return $this->data['version'] ?? null;
    }

    /**
     * Gets tags from registration data.
     */
    public function getTags(): array
    {
        return $this->data['tags'] ?? [];
    }

    /**
     * Checks if the registration is valid.
     */
    public function isValid(): bool
    {
        return !empty($this->agentId) && !empty($this->traceKey);
    }

    /**
     * Gets configuration for HttpExporter.
     *
     * Returns an array that can be passed directly to HttpExporter constructor.
     */
    public function toExporterConfig(array $overrides = []): array
    {
        return array_merge([
            'endpoint' => $this->traceEndpoint,
            'api_key' => $this->traceKey,
            'global_tags' => [
                'agent_id' => $this->agentId,
                'project' => $this->getProject(),
                'environment' => $this->getEnvironment(),
                'version' => $this->getVersion(),
            ],
        ], $overrides);
    }

    /**
     * Converts to array representation.
     */
    public function toArray(): array
    {
        return [
            'agent_id' => $this->agentId,
            'trace_key' => $this->traceKey,
            'dashboard_url' => $this->dashboardUrl,
            'trace_endpoint' => $this->traceEndpoint,
            'schema' => $this->schema->toArray(),
            'data' => $this->data,
            'registered_at' => $this->registeredAt,
            'registered_at_iso' => date('c', $this->registeredAt),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Converts to JSON string.
     */
    public function toJson(int $flags = JSON_PRETTY_PRINT): string
    {
        return json_encode($this->toArray(), $flags);
    }

    /**
     * Creates a string summary of the registration.
     */
    public function __toString(): string
    {
        return sprintf(
            "Agent '%s' registered\n  Dashboard: %s\n  Trace Endpoint: %s",
            $this->agentId,
            $this->dashboardUrl,
            $this->traceEndpoint
        );
    }
}

# Integracion de Tracing con Backend/Frontend

## Descripcion General

Esta guia describe como enviar trazas desde AgentPHP a un backend centralizado para visualizarlas en un dashboard. Incluye configuraciones de seguridad, autenticacion, y mejores practicas para produccion.

---

## Arquitectura de Integracion

```
+------------------+     HTTPS/WSS      +------------------+     +------------------+
|   AgentPHP SDK   |  --------------->  |   Backend API    |---->|    Dashboard     |
|   (Exportador)   |   JWT/API Key      |   (Collector)    |     |    (Frontend)    |
+------------------+                    +------------------+     +------------------+
        |                                       |
        v                                       v
   Spans + Events                         PostgreSQL/
   + Attributes                           ClickHouse/
                                          TimescaleDB
```

---

## 1. Exportador HTTP Seguro

### Configuracion Basica

```php
use AgentPHP\Tracing\Exporters\HttpExporter;

$exporter = new HttpExporter([
    'endpoint' => 'https://api.mi-dashboard.com/v1/traces',
    'api_key' => $_ENV['TRACING_API_KEY'],
    'timeout' => 30,
    'batch_size' => 50,
    'flush_interval' => 5000, // ms
]);

$tracer->addExporter($exporter);
```

### Implementacion del Exportador HTTP

```php
<?php

namespace AgentPHP\Tracing\Exporters;

use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\TraceExporter;

class HttpExporter implements TraceExporter
{
    private string $endpoint;
    private string $apiKey;
    private int $timeout;
    private int $batchSize;
    private array $buffer = [];
    private bool $isShutdown = false;

    // Headers de seguridad
    private array $headers = [];

    // Configuracion de retry
    private int $maxRetries = 3;
    private int $retryDelay = 1000; // ms

    public function __construct(array $config)
    {
        $this->endpoint = $config['endpoint'];
        $this->apiKey = $config['api_key'];
        $this->timeout = $config['timeout'] ?? 30;
        $this->batchSize = $config['batch_size'] ?? 50;

        $this->headers = [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $this->apiKey,
            'X-SDK-Version' => '1.0.0',
            'X-SDK-Language' => 'php',
        ];
    }

    public function export(Span $span): void
    {
        if ($this->isShutdown) return;

        $this->buffer[] = $this->serializeSpan($span);

        if (count($this->buffer) >= $this->batchSize) {
            $this->flush();
        }
    }

    public function exportBatch(array $spans): void
    {
        if ($this->isShutdown) return;

        foreach ($spans as $span) {
            $this->buffer[] = $this->serializeSpan($span);
        }

        if (count($this->buffer) >= $this->batchSize) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if (empty($this->buffer)) return;

        $payload = [
            'spans' => $this->buffer,
            'metadata' => [
                'sent_at' => microtime(true),
                'sdk_version' => '1.0.0',
                'php_version' => PHP_VERSION,
            ],
        ];

        $this->sendWithRetry($payload);
        $this->buffer = [];
    }

    public function shutdown(): void
    {
        $this->flush();
        $this->isShutdown = true;
    }

    private function serializeSpan(Span $span): array
    {
        return [
            'trace_id' => $span->getContext()->getTraceId(),
            'span_id' => $span->getContext()->getSpanId(),
            'parent_span_id' => $span->getContext()->getParentSpanId(),
            'name' => $span->getName(),
            'kind' => $span->getKind(),
            'start_time_ns' => (int)($span->getStartTime() * 1e9),
            'end_time_ns' => (int)(($span->getEndTime() ?? microtime(true)) * 1e9),
            'duration_ms' => $span->getDurationMs(),
            'status' => $span->getStatus(),
            'status_message' => $span->getStatusMessage(),
            'attributes' => $span->getAttributes(),
            'events' => $span->getEvents(),
            'links' => $span->getLinks(),
            // Datos LLM especificos
            'llm' => [
                'provider' => $span->getProvider(),
                'model' => $span->getModel(),
                'input_tokens' => $span->getAttribute('llm.input_tokens'),
                'output_tokens' => $span->getAttribute('llm.output_tokens'),
                'cost_usd' => $span->getCost(),
            ],
        ];
    }

    private function sendWithRetry(array $payload): bool
    {
        $attempts = 0;

        while ($attempts < $this->maxRetries) {
            try {
                $success = $this->send($payload);
                if ($success) return true;
            } catch (\Exception $e) {
                error_log("Tracing send failed: " . $e->getMessage());
            }

            $attempts++;
            if ($attempts < $this->maxRetries) {
                usleep($this->retryDelay * 1000 * $attempts);
            }
        }

        return false;
    }

    private function send(array $payload): bool
    {
        $ch = curl_init($this->endpoint);

        $headers = [];
        foreach ($this->headers as $key => $value) {
            $headers[] = "{$key}: {$value}";
        }

        // Agregar firma HMAC para integridad
        $jsonPayload = json_encode($payload);
        $signature = hash_hmac('sha256', $jsonPayload, $this->apiKey);
        $headers[] = "X-Signature: {$signature}";

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode >= 200 && $httpCode < 300;
    }
}
```

---

## 2. Exportador WebSocket (Tiempo Real)

Para visualizacion en tiempo real en el dashboard:

```php
<?php

namespace AgentPHP\Tracing\Exporters;

use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\TraceExporter;

class WebSocketExporter implements TraceExporter
{
    private string $wsEndpoint;
    private string $apiKey;
    private $connection = null;
    private bool $isShutdown = false;
    private array $buffer = [];

    public function __construct(array $config)
    {
        $this->wsEndpoint = $config['endpoint']; // wss://api.dashboard.com/ws/traces
        $this->apiKey = $config['api_key'];
    }

    public function export(Span $span): void
    {
        if ($this->isShutdown) return;

        $message = [
            'type' => 'span',
            'data' => $this->serializeSpan($span),
            'timestamp' => microtime(true),
        ];

        $this->sendRealtime($message);
    }

    public function exportBatch(array $spans): void
    {
        foreach ($spans as $span) {
            $this->export($span);
        }
    }

    public function flush(): void
    {
        // WebSocket envia en tiempo real
    }

    public function shutdown(): void
    {
        if ($this->connection) {
            // Enviar mensaje de cierre
            $this->sendRealtime(['type' => 'disconnect']);
        }
        $this->isShutdown = true;
    }

    private function sendRealtime(array $message): void
    {
        // Implementacion con libreria WebSocket
        // Ejemplo con Ratchet o similar
    }

    private function serializeSpan(Span $span): array
    {
        // Similar a HttpExporter
        return $span->toArray();
    }
}
```

---

## 3. Backend API (Collector)

### Endpoints Requeridos

```yaml
# OpenAPI spec
openapi: 3.0.0
info:
  title: Tracing Collector API
  version: 1.0.0

paths:
  /v1/traces:
    post:
      summary: Recibir batch de spans
      security:
        - bearerAuth: []
        - apiKeyAuth: []
      requestBody:
        content:
          application/json:
            schema:
              $ref: '#/components/schemas/SpanBatch'
      responses:
        '202':
          description: Accepted
        '401':
          description: Unauthorized
        '429':
          description: Rate Limited

  /v1/traces/{trace_id}:
    get:
      summary: Obtener traza completa
      parameters:
        - name: trace_id
          in: path
          required: true
          schema:
            type: string

  /v1/traces/search:
    post:
      summary: Buscar trazas
      requestBody:
        content:
          application/json:
            schema:
              $ref: '#/components/schemas/SearchQuery'

  /v1/agents/{agent_id}/traces:
    get:
      summary: Trazas por agente
      parameters:
        - name: agent_id
          in: path
          required: true

  /v1/stats:
    get:
      summary: Estadisticas agregadas
      parameters:
        - name: from
          in: query
          schema:
            type: string
            format: date-time
        - name: to
          in: query
          schema:
            type: string
            format: date-time

components:
  schemas:
    SpanBatch:
      type: object
      properties:
        spans:
          type: array
          items:
            $ref: '#/components/schemas/Span'
        metadata:
          type: object

    Span:
      type: object
      properties:
        trace_id:
          type: string
        span_id:
          type: string
        parent_span_id:
          type: string
          nullable: true
        name:
          type: string
        kind:
          type: string
          enum: [internal, agent, llm, tool, orchestrator, workflow]
        start_time_ns:
          type: integer
        end_time_ns:
          type: integer
        duration_ms:
          type: number
        status:
          type: string
          enum: [unset, ok, error]
        attributes:
          type: object
        events:
          type: array
        llm:
          $ref: '#/components/schemas/LLMData'

    LLMData:
      type: object
      properties:
        provider:
          type: string
        model:
          type: string
        input_tokens:
          type: integer
        output_tokens:
          type: integer
        cost_usd:
          type: number

  securitySchemes:
    bearerAuth:
      type: http
      scheme: bearer
      bearerFormat: JWT
    apiKeyAuth:
      type: apiKey
      in: header
      name: X-API-Key
```

### Ejemplo Backend (Node.js/Express)

```javascript
const express = require('express');
const jwt = require('jsonwebtoken');
const { createHmac } = require('crypto');

const app = express();
app.use(express.json({ limit: '10mb' }));

// Middleware de autenticacion
const authenticate = (req, res, next) => {
    const authHeader = req.headers.authorization;
    const apiKey = req.headers['x-api-key'];

    if (authHeader?.startsWith('Bearer ')) {
        const token = authHeader.slice(7);
        try {
            const decoded = jwt.verify(token, process.env.JWT_SECRET);
            req.tenant = decoded.tenant_id;
            req.permissions = decoded.permissions;
            return next();
        } catch (e) {
            return res.status(401).json({ error: 'Invalid token' });
        }
    }

    if (apiKey) {
        // Validar API key contra base de datos
        const tenant = validateApiKey(apiKey);
        if (tenant) {
            req.tenant = tenant.id;
            req.permissions = tenant.permissions;
            return next();
        }
    }

    return res.status(401).json({ error: 'Unauthorized' });
};

// Middleware de verificacion de firma
const verifySignature = (req, res, next) => {
    const signature = req.headers['x-signature'];
    const apiKey = req.headers['x-api-key'] || extractApiKey(req.headers.authorization);

    if (signature && apiKey) {
        const expectedSig = createHmac('sha256', apiKey)
            .update(JSON.stringify(req.body))
            .digest('hex');

        if (signature !== expectedSig) {
            return res.status(400).json({ error: 'Invalid signature' });
        }
    }

    next();
};

// Rate limiting por tenant
const rateLimiter = require('express-rate-limit');
const tenantLimiter = rateLimiter({
    windowMs: 60 * 1000, // 1 minuto
    max: 1000, // requests por minuto
    keyGenerator: (req) => req.tenant,
});

// Endpoint principal
app.post('/v1/traces',
    authenticate,
    verifySignature,
    tenantLimiter,
    async (req, res) => {
        const { spans, metadata } = req.body;

        try {
            // Validar y enriquecer spans
            const enrichedSpans = spans.map(span => ({
                ...span,
                tenant_id: req.tenant,
                received_at: Date.now(),
                sdk_metadata: metadata,
            }));

            // Guardar en base de datos
            await saveSpans(enrichedSpans);

            // Emitir a WebSocket para tiempo real
            broadcastToClients(req.tenant, enrichedSpans);

            res.status(202).json({
                accepted: spans.length,
                trace_ids: [...new Set(spans.map(s => s.trace_id))]
            });
        } catch (error) {
            console.error('Error saving traces:', error);
            res.status(500).json({ error: 'Internal error' });
        }
    }
);

// Busqueda de trazas
app.post('/v1/traces/search', authenticate, async (req, res) => {
    const {
        agent_name,
        status,
        min_duration_ms,
        max_duration_ms,
        from_time,
        to_time,
        has_error,
        model,
        provider,
        limit = 100,
        offset = 0
    } = req.body;

    const traces = await searchTraces({
        tenant_id: req.tenant,
        filters: {
            agent_name,
            status,
            min_duration_ms,
            max_duration_ms,
            from_time,
            to_time,
            has_error,
            model,
            provider
        },
        limit,
        offset
    });

    res.json(traces);
});

// Estadisticas agregadas
app.get('/v1/stats', authenticate, async (req, res) => {
    const { from, to, group_by = 'hour' } = req.query;

    const stats = await getAggregatedStats({
        tenant_id: req.tenant,
        from: new Date(from),
        to: new Date(to),
        group_by
    });

    res.json(stats);
});
```

---

## 4. Seguridad

### Configuracion de Autenticacion

```php
// Configuracion en el SDK
$exporter = new HttpExporter([
    'endpoint' => 'https://api.dashboard.com/v1/traces',

    // Opcion 1: API Key
    'auth' => [
        'type' => 'api_key',
        'api_key' => $_ENV['TRACING_API_KEY'],
    ],

    // Opcion 2: JWT
    'auth' => [
        'type' => 'jwt',
        'token' => $_ENV['TRACING_JWT_TOKEN'],
        'refresh_url' => 'https://api.dashboard.com/auth/refresh',
        'refresh_token' => $_ENV['TRACING_REFRESH_TOKEN'],
    ],

    // Opcion 3: OAuth2
    'auth' => [
        'type' => 'oauth2',
        'client_id' => $_ENV['OAUTH_CLIENT_ID'],
        'client_secret' => $_ENV['OAUTH_CLIENT_SECRET'],
        'token_url' => 'https://auth.dashboard.com/oauth/token',
        'scope' => 'traces:write',
    ],
]);
```

### Sanitizacion de Datos Sensibles

```php
use AgentPHP\Tracing\Tracer;

$tracer = Tracer::getInstance('my-app');

// Configurar filtros de datos sensibles
$tracer->setSensitiveDataFilter(function (array $attributes) {
    $sensitiveKeys = [
        'api_key', 'password', 'token', 'secret',
        'authorization', 'credit_card', 'ssn'
    ];

    foreach ($attributes as $key => $value) {
        foreach ($sensitiveKeys as $sensitive) {
            if (stripos($key, $sensitive) !== false) {
                $attributes[$key] = '[REDACTED]';
            }
        }
    }

    return $attributes;
});

// Los atributos sensibles seran redactados automaticamente
$span->setAttribute('user.password', 'secret123'); // -> '[REDACTED]'
$span->setAttribute('api_key', 'sk-xxx');          // -> '[REDACTED]'
$span->setAttribute('user.email', 'user@test.com'); // -> 'user@test.com'
```

### Encriptacion de Payload

```php
class EncryptedHttpExporter extends HttpExporter
{
    private string $encryptionKey;

    public function __construct(array $config)
    {
        parent::__construct($config);
        $this->encryptionKey = $config['encryption_key'];
    }

    protected function send(array $payload): bool
    {
        // Encriptar payload
        $jsonPayload = json_encode($payload);
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt(
            $jsonPayload,
            'aes-256-gcm',
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        $encryptedPayload = [
            'encrypted' => base64_encode($encrypted),
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
        ];

        // Enviar payload encriptado
        return parent::sendRaw($encryptedPayload);
    }
}
```

---

## 5. Configuracion Multi-Tenant

```php
// Configuracion por tenant/organizacion
$exporter = new HttpExporter([
    'endpoint' => 'https://api.dashboard.com/v1/traces',
    'api_key' => $_ENV['TRACING_API_KEY'],

    // Identificadores de tenant
    'tenant' => [
        'id' => 'org_123456',
        'name' => 'Mi Organizacion',
        'environment' => 'production',
        'project' => 'chatbot-principal',
    ],

    // Tags globales
    'global_tags' => [
        'region' => 'us-east-1',
        'deployment' => 'blue',
        'version' => '2.1.0',
    ],
]);

$tracer->addExporter($exporter);
```

---

## 6. Compresion y Optimizacion

```php
class OptimizedHttpExporter extends HttpExporter
{
    private bool $compress = true;
    private int $compressionLevel = 6;

    protected function send(array $payload): bool
    {
        $jsonPayload = json_encode($payload);

        // Comprimir si es grande
        if ($this->compress && strlen($jsonPayload) > 1024) {
            $compressed = gzencode($jsonPayload, $this->compressionLevel);
            $this->headers['Content-Encoding'] = 'gzip';
            return $this->sendRaw($compressed);
        }

        return $this->sendRaw($jsonPayload);
    }
}
```

---

## 7. Manejo de Fallos

```php
// Configuracion de resilencia
$exporter = new HttpExporter([
    'endpoint' => 'https://api.dashboard.com/v1/traces',
    'api_key' => $_ENV['TRACING_API_KEY'],

    // Retry configuration
    'retry' => [
        'max_attempts' => 3,
        'initial_delay_ms' => 100,
        'max_delay_ms' => 5000,
        'multiplier' => 2.0,
    ],

    // Fallback a archivo local si falla
    'fallback' => [
        'enabled' => true,
        'path' => '/var/log/traces/fallback.jsonl',
        'max_size_mb' => 100,
    ],

    // Circuit breaker
    'circuit_breaker' => [
        'enabled' => true,
        'failure_threshold' => 5,
        'reset_timeout_seconds' => 60,
    ],
]);
```

---

## 8. Eventos del Frontend (Dashboard)

### Emision de Eventos via WebSocket

```javascript
// Frontend: Escuchar trazas en tiempo real
const ws = new WebSocket('wss://api.dashboard.com/ws/traces');

ws.onopen = () => {
    // Autenticar
    ws.send(JSON.stringify({
        type: 'auth',
        token: authToken,
        filters: {
            agent_names: ['chatbot-principal'],
            environments: ['production'],
        }
    }));
};

ws.onmessage = (event) => {
    const message = JSON.parse(event.data);

    switch (message.type) {
        case 'span':
            updateDashboard(message.data);
            break;
        case 'trace_complete':
            showTraceComplete(message.trace_id);
            break;
        case 'error':
            showError(message.data);
            break;
    }
};
```

---

## 9. Variables de Entorno

```bash
# .env - Configuracion de tracing

# Endpoint del collector
TRACING_ENDPOINT=https://api.dashboard.com/v1/traces
TRACING_WS_ENDPOINT=wss://api.dashboard.com/ws/traces

# Autenticacion
TRACING_API_KEY=tk_live_xxxxxxxxxxxxxxxx
TRACING_JWT_TOKEN=eyJhbGciOiJIUzI1NiIs...

# Seguridad
TRACING_ENCRYPTION_KEY=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx

# Tenant
TRACING_TENANT_ID=org_123456
TRACING_ENVIRONMENT=production
TRACING_PROJECT=chatbot-principal

# Configuracion
TRACING_BATCH_SIZE=50
TRACING_FLUSH_INTERVAL_MS=5000
TRACING_ENABLED=true
TRACING_SAMPLE_RATE=1.0

# Fallback
TRACING_FALLBACK_PATH=/var/log/traces/fallback.jsonl
```

---

## 10. Ejemplo Completo de Integracion

```php
<?php

require_once 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\HttpExporter;
use AgentPHP\Tracing\Exporters\JsonExporter;

// Configurar tracer
$tracer = Tracer::getInstance($_ENV['TRACING_TENANT_ID']);

// Exportador principal: HTTP a backend
$httpExporter = new HttpExporter([
    'endpoint' => $_ENV['TRACING_ENDPOINT'],
    'api_key' => $_ENV['TRACING_API_KEY'],
    'batch_size' => (int)$_ENV['TRACING_BATCH_SIZE'],
    'tenant' => [
        'id' => $_ENV['TRACING_TENANT_ID'],
        'environment' => $_ENV['TRACING_ENVIRONMENT'],
        'project' => $_ENV['TRACING_PROJECT'],
    ],
    'retry' => [
        'max_attempts' => 3,
        'initial_delay_ms' => 100,
    ],
    'fallback' => [
        'enabled' => true,
        'path' => $_ENV['TRACING_FALLBACK_PATH'],
    ],
]);

// Exportador de fallback: JSON local
$jsonExporter = new JsonExporter(
    $_ENV['TRACING_FALLBACK_PATH'],
    true,
    false
);

$tracer->addExporter($httpExporter);

// Atributos globales
$tracer->setGlobalAttributes([
    'service.name' => $_ENV['TRACING_PROJECT'],
    'service.version' => '1.0.0',
    'deployment.environment' => $_ENV['TRACING_ENVIRONMENT'],
    'host.name' => gethostname(),
]);

// Crear agente con tracing
$agent = AgentBuilder::create()
    ->withOpenAI($_ENV['OPENAI_API_KEY'], 'gpt-4')
    ->withName('chatbot-principal')
    ->withTracing(true)
    ->build();

// Usar el agente - las trazas se envian automaticamente
$response = $agent->chat('Hola, necesito ayuda');

// Asegurar que se envien todas las trazas al finalizar
register_shutdown_function(function() use ($tracer) {
    $tracer->shutdown();
});
```

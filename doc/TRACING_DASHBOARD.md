# Dashboard de Tracing - Guia del Cliente

## Descripcion General

El Dashboard de Tracing proporciona visualizacion completa de todas las operaciones de tus agentes AI. Permite monitorear rendimiento, costos, errores, y comportamiento en tiempo real.

---

## Datos Disponibles

### 1. Metricas de Traces

| Metrica | Descripcion | Uso |
|---------|-------------|-----|
| `trace_id` | Identificador unico de la traza | Correlacionar operaciones |
| `span_id` | ID del span individual | Debug de operaciones |
| `parent_span_id` | ID del padre | Visualizar jerarquia |
| `duration_ms` | Duracion en milisegundos | Analisis de rendimiento |
| `status` | ok, error, unset | Monitoreo de salud |
| `kind` | agent, llm, tool, workflow | Categorizar operaciones |

### 2. Metricas LLM

| Metrica | Descripcion | Uso |
|---------|-------------|-----|
| `llm.provider` | OpenAI, Anthropic, Google... | Comparar proveedores |
| `llm.model` | gpt-4, claude-3, gemini... | Analizar modelos |
| `llm.input_tokens` | Tokens de entrada | Control de costos |
| `llm.output_tokens` | Tokens de salida | Control de costos |
| `llm.total_tokens` | Total de tokens | Metricas de uso |
| `llm.cost_usd` | Costo estimado en USD | Presupuesto |
| `llm.latency_ms` | Tiempo de respuesta | Rendimiento |
| `llm.temperature` | Temperatura usada | Configuracion |
| `llm.max_tokens` | Limite de tokens | Configuracion |

### 3. Metricas de Agente

| Metrica | Descripcion | Uso |
|---------|-------------|-----|
| `agent.name` | Nombre del agente | Identificacion |
| `agent.id` | ID unico del agente | Tracking |
| `agent.version` | Version del agente | Versionado |
| `agent.react_enabled` | Modo ReAct activo | Configuracion |
| `agent.max_steps` | Pasos maximos | Limites |
| `agent.tools_count` | Herramientas disponibles | Capacidades |

### 4. Metricas de Herramientas

| Metrica | Descripcion | Uso |
|---------|-------------|-----|
| `tool.name` | Nombre de la herramienta | Identificacion |
| `tool.duration_ms` | Tiempo de ejecucion | Rendimiento |
| `tool.success` | Exito/Fallo | Monitoreo |
| `tool.error_type` | Tipo de error | Debug |
| `tool.arguments` | Argumentos usados | Auditoria |
| `tool.result_size` | Tamano del resultado | Optimizacion |

### 5. Metricas ReAct

| Metrica | Descripcion | Uso |
|---------|-------------|-----|
| `react.step` | Numero de paso | Seguimiento |
| `react.type` | thought, action, observation | Categorizar |
| `react.total_steps` | Total de pasos | Eficiencia |
| `react.thought_count` | Cantidad de pensamientos | Analisis |
| `react.action_count` | Cantidad de acciones | Analisis |

### 6. Eventos

| Evento | Descripcion |
|--------|-------------|
| `chat.started` | Inicio de conversacion |
| `chat.completed` | Fin de conversacion |
| `tool.invoked` | Herramienta llamada |
| `tool.completed` | Herramienta finalizada |
| `exception` | Error capturado |
| `rate_limit` | Limite alcanzado |
| `retry` | Reintento de operacion |

---

## Vistas del Dashboard

### Vista General (Overview)

```
+------------------------------------------------------------------+
|                    AGENT TRACING DASHBOARD                        |
+------------------------------------------------------------------+
|                                                                    |
|  [24h] [7d] [30d] [Custom]              Refresh: [Auto] [Manual]  |
|                                                                    |
+------------------+-------------------+-------------------+---------+
|  Total Traces    |  Avg Latency      |  Error Rate      | Cost    |
|     12,453       |    1.2s           |    0.8%          | $45.67  |
|  +15% vs ayer    |  -200ms vs ayer   |  -0.2% vs ayer   | +$5.20  |
+------------------+-------------------+-------------------+---------+
|                                                                    |
|  [GRAFICO: Traces por hora - ultimas 24h]                         |
|  ████████████████████████████████████████████████████             |
|                                                                    |
+------------------------------------------------------------------+
|                                                                    |
|  TOP AGENTES                    |  TOP MODELOS                    |
|  1. chatbot-ventas    45%       |  1. gpt-4          52%          |
|  2. asistente-soporte 30%       |  2. gpt-4-turbo    28%          |
|  3. bot-interno       25%       |  3. claude-3       20%          |
|                                                                    |
+------------------------------------------------------------------+
```

### Vista de Traces

```
+------------------------------------------------------------------+
|  TRACES                                                [Filtros v] |
+------------------------------------------------------------------+
|                                                                    |
|  Buscar: [________________________]  Status: [Todos v]            |
|  Agente: [Todos v]  Modelo: [Todos v]  Duracion: [> ___ ms]       |
|                                                                    |
+------------------------------------------------------------------+
|  Trace ID          | Agente      | Duracion | Status | Tokens    |
+------------------------------------------------------------------+
|  4bf92f35...       | chatbot     | 1.2s     | OK     | 450       |
|  └─ chat-request   |             | 50ms     | OK     |           |
|  └─ llm-completion |             | 1.1s     | OK     | 450       |
|  └─ tool-weather   |             | 80ms     | OK     |           |
+------------------------------------------------------------------+
|  7ac31b28...       | asistente   | 3.5s     | ERROR  | 890       |
|  └─ chat-request   |             | 30ms     | OK     |           |
|  └─ llm-completion |             | 2.8s     | OK     | 650       |
|  └─ tool-database  |             | 700ms    | ERROR  |           |
+------------------------------------------------------------------+
```

### Vista de Detalle de Trace

```
+------------------------------------------------------------------+
|  TRACE: 4bf92f3577b34da6a3ce929d0e0e4736                          |
+------------------------------------------------------------------+
|                                                                    |
|  Status: OK          Duracion Total: 1.247s                       |
|  Inicio: 2024-01-15 10:23:45.123                                  |
|  Agente: chatbot-ventas                                           |
|                                                                    |
+------------------------------------------------------------------+
|  TIMELINE                                                          |
|                                                                    |
|  chat-request     [====]                                 45ms     |
|  llm-completion   [================================]     1.1s     |
|    └─ thinking    [======]                              200ms     |
|    └─ tool-call   [=========]                           350ms     |
|    └─ response    [================]                    550ms     |
|  tool-weather     [=====]                               80ms     |
|  format-response  [==]                                   22ms     |
|                                                                    |
+------------------------------------------------------------------+
|  ATRIBUTOS                                                         |
|                                                                    |
|  llm.provider:     openai                                         |
|  llm.model:        gpt-4                                          |
|  llm.input_tokens: 150                                            |
|  llm.output_tokens: 300                                           |
|  llm.cost_usd:     $0.0135                                        |
|  agent.name:       chatbot-ventas                                 |
|  user.id:          usr_12345                                      |
|                                                                    |
+------------------------------------------------------------------+
|  EVENTOS                                                           |
|                                                                    |
|  10:23:45.123  chat.started     input_length: 45                  |
|  10:23:45.168  llm.request      model: gpt-4                      |
|  10:23:46.285  tool.invoked     tool: weather                     |
|  10:23:46.365  tool.completed   success: true                     |
|  10:23:46.370  chat.completed   response_length: 120              |
|                                                                    |
+------------------------------------------------------------------+
```

### Vista de Costos

```
+------------------------------------------------------------------+
|  ANALISIS DE COSTOS                                                |
+------------------------------------------------------------------+
|                                                                    |
|  Periodo: [Este Mes v]              Presupuesto: $500             |
|                                                                    |
|  Gastado: $234.56 / $500           [███████████░░░░░░░] 47%       |
|                                                                    |
+------------------------------------------------------------------+
|                                                                    |
|  [GRAFICO: Costo diario]                                          |
|                                                                    |
|  $20|        ██                                                    |
|  $15|      ████  ██                                                |
|  $10|    ████████████    ██                                        |
|   $5|  ██████████████████████████                                  |
|     +------------------------------------------                    |
|       1  5   10   15   20   25   30                               |
|                                                                    |
+------------------------------------------------------------------+
|                                                                    |
|  DESGLOSE POR MODELO                    DESGLOSE POR AGENTE       |
|                                                                    |
|  gpt-4          $156.78  67%            chatbot-ventas  $120.00   |
|  gpt-4-turbo     $45.23  19%            asistente       $78.45    |
|  claude-3        $32.55  14%            bot-interno     $36.11    |
|                                                                    |
+------------------------------------------------------------------+
|                                                                    |
|  PROYECCION                                                        |
|                                                                    |
|  Al ritmo actual:  $468/mes (dentro de presupuesto)               |
|  Tendencia:        -5% vs mes anterior                            |
|                                                                    |
+------------------------------------------------------------------+
```

### Vista de Errores

```
+------------------------------------------------------------------+
|  MONITOREO DE ERRORES                                              |
+------------------------------------------------------------------+
|                                                                    |
|  Error Rate: 0.8%     Errores Hoy: 23     Resueltos: 18          |
|                                                                    |
+------------------------------------------------------------------+
|  ERRORES RECIENTES                                                 |
+------------------------------------------------------------------+
|  Timestamp       | Tipo          | Mensaje         | Trace       |
+------------------------------------------------------------------+
|  10:45:23        | RateLimit     | Too many req... | 7ac31b28    |
|  10:42:15        | ToolError     | Database con... | 8bf42c39    |
|  10:38:01        | Timeout       | Request timed...| 9cd53d40    |
|  10:35:47        | ValidationErr | Invalid param...| 0de64e51    |
+------------------------------------------------------------------+
|                                                                    |
|  ERRORES POR TIPO (ultimas 24h)                                   |
|                                                                    |
|  RateLimit      ████████████████████  45%                         |
|  ToolError      █████████████         30%                         |
|  Timeout        ██████                15%                         |
|  Validation     ████                  10%                         |
|                                                                    |
+------------------------------------------------------------------+
```

---

## Configuracion de Agentes

### Panel de Configuracion

```
+------------------------------------------------------------------+
|  CONFIGURACION DE AGENTES                                          |
+------------------------------------------------------------------+

+------------------------------------------------------------------+
|  AGENTE: chatbot-ventas                              [Editar]     |
+------------------------------------------------------------------+
|                                                                    |
|  GENERAL                                                           |
|  ├─ Nombre:           chatbot-ventas                              |
|  ├─ ID:               agent_abc123                                |
|  ├─ Version:          2.1.0                                       |
|  └─ Estado:           [Activo]                                    |
|                                                                    |
|  MODELO                                                            |
|  ├─ Provider:         [OpenAI v]                                  |
|  ├─ Modelo:           [gpt-4 v]                                   |
|  ├─ Temperature:      [0.7____]                                   |
|  ├─ Max Tokens:       [2048___]                                   |
|  └─ Top P:            [1.0____]                                   |
|                                                                    |
|  REACT MODE                                                        |
|  ├─ Habilitado:       [x] Si                                      |
|  ├─ Max Steps:        [5______]                                   |
|  └─ Timeout (s):      [30_____]                                   |
|                                                                    |
|  HERRAMIENTAS                                                      |
|  ├─ [x] calculator                                                |
|  ├─ [x] weather                                                   |
|  ├─ [x] database_query                                            |
|  └─ [ ] send_email                                                |
|                                                                    |
|  TRACING                                                           |
|  ├─ Habilitado:       [x] Si                                      |
|  ├─ Sample Rate:      [1.0____] (100%)                            |
|  ├─ Log Level:        [Info v]                                    |
|  └─ Exporters:        [x] HTTP [x] Console [ ] File               |
|                                                                    |
|  LIMITES                                                           |
|  ├─ Rate Limit:       [100____] req/min                           |
|  ├─ Max Tokens/día:   [100000_]                                   |
|  └─ Budget/día:       [$10.00_]                                   |
|                                                                    |
|                                     [Cancelar] [Guardar]          |
+------------------------------------------------------------------+
```

### Configuracion via API

```php
// Configurar agente desde el SDK
$agent = AgentBuilder::create()
    ->withName('chatbot-ventas')
    ->withOpenAI($apiKey, 'gpt-4')

    // Configuracion de modelo
    ->withTemperature(0.7)
    ->withMaxTokens(2048)

    // Modo ReAct
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)

    // Herramientas
    ->withTools([
        new CalculatorTool(),
        new WeatherTool(),
        new DatabaseQueryTool(),
    ])

    // Tracing
    ->withTracing(true)
    ->withTracingSampleRate(1.0)

    // Limites
    ->withRateLimit(100)         // req/min
    ->withDailyTokenLimit(100000)
    ->withDailyBudget(10.00)     // USD

    ->build();
```

### Configuracion via Dashboard API

```bash
# Actualizar configuracion de agente
curl -X PATCH https://api.dashboard.com/v1/agents/agent_abc123/config \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "model": {
      "provider": "openai",
      "name": "gpt-4",
      "temperature": 0.7,
      "max_tokens": 2048
    },
    "react": {
      "enabled": true,
      "max_steps": 5,
      "timeout_seconds": 30
    },
    "tools": ["calculator", "weather", "database_query"],
    "tracing": {
      "enabled": true,
      "sample_rate": 1.0,
      "log_level": "info"
    },
    "limits": {
      "rate_limit_per_minute": 100,
      "daily_token_limit": 100000,
      "daily_budget_usd": 10.00
    }
  }'
```

---

## Alertas y Notificaciones

### Configuracion de Alertas

```
+------------------------------------------------------------------+
|  CONFIGURACION DE ALERTAS                                          |
+------------------------------------------------------------------+
|                                                                    |
|  REGLAS DE ALERTA                                    [+ Nueva]    |
|                                                                    |
+------------------------------------------------------------------+
|  Nombre            | Condicion              | Accion    | Estado  |
+------------------------------------------------------------------+
|  Error Rate Alto   | error_rate > 5%        | Slack     | Activa  |
|  Latencia Alta     | avg_latency > 5s       | Email     | Activa  |
|  Presupuesto 80%   | daily_cost > $8        | Slack     | Activa  |
|  Rate Limit        | rate_limit_hits > 10   | PagerDuty | Activa  |
+------------------------------------------------------------------+

+------------------------------------------------------------------+
|  NUEVA ALERTA                                                      |
+------------------------------------------------------------------+
|                                                                    |
|  Nombre: [_________________________]                              |
|                                                                    |
|  Condicion:                                                        |
|  [Metrica v]  [Operador v]  [Valor____]                           |
|                                                                    |
|  Metricas disponibles:                                             |
|  - error_rate (%)                                                  |
|  - avg_latency_ms                                                  |
|  - p95_latency_ms                                                  |
|  - p99_latency_ms                                                  |
|  - daily_cost_usd                                                  |
|  - hourly_requests                                                 |
|  - token_usage                                                     |
|  - rate_limit_hits                                                 |
|                                                                    |
|  Canales de notificacion:                                          |
|  [x] Slack: #alertas-agentes                                      |
|  [x] Email: team@empresa.com                                       |
|  [ ] PagerDuty                                                     |
|  [ ] Webhook: ___________________                                  |
|                                                                    |
|  Cooldown: [5] minutos                                             |
|                                                                    |
|                                     [Cancelar] [Crear Alerta]     |
+------------------------------------------------------------------+
```

### Webhooks para Integracion

```php
// Configurar webhook de alertas
$dashboardClient->configureWebhook([
    'url' => 'https://mi-app.com/webhooks/tracing-alerts',
    'secret' => 'webhook_secret_key',
    'events' => [
        'alert.triggered',
        'alert.resolved',
        'budget.threshold',
        'agent.error',
        'trace.anomaly',
    ],
]);
```

Payload del webhook:
```json
{
    "event": "alert.triggered",
    "timestamp": "2024-01-15T10:23:45Z",
    "alert": {
        "id": "alert_xyz789",
        "name": "Error Rate Alto",
        "condition": "error_rate > 5%",
        "current_value": 7.2,
        "threshold": 5.0
    },
    "context": {
        "agent_id": "agent_abc123",
        "agent_name": "chatbot-ventas",
        "environment": "production",
        "time_window": "5m"
    },
    "signature": "sha256=xxxxxxxxxx"
}
```

---

## Reportes

### Reporte de Uso

```
+------------------------------------------------------------------+
|  REPORTE DE USO - Enero 2024                                       |
+------------------------------------------------------------------+
|                                                                    |
|  RESUMEN EJECUTIVO                                                 |
|  ─────────────────────────────────────────────────────────────    |
|  Total Requests:        45,678                                     |
|  Total Tokens:          12,456,789                                 |
|  Costo Total:           $234.56                                    |
|  Uptime:                99.8%                                      |
|  Avg Response Time:     1.2s                                       |
|                                                                    |
+------------------------------------------------------------------+
|                                                                    |
|  USO POR AGENTE                                                    |
|  ─────────────────────────────────────────────────────────────    |
|  Agente              | Requests | Tokens    | Costo   | Latencia  |
|  ─────────────────────────────────────────────────────────────    |
|  chatbot-ventas      | 20,456   | 5,234,567 | $120.45 | 1.1s      |
|  asistente-soporte   | 15,234   | 4,123,456 | $78.90  | 1.4s      |
|  bot-interno         | 9,988    | 3,098,766 | $35.21  | 0.9s      |
|                                                                    |
+------------------------------------------------------------------+
|                                                                    |
|  USO POR MODELO                                                    |
|  ─────────────────────────────────────────────────────────────    |
|  Modelo         | Requests | Tokens    | Costo   | % Total        |
|  ─────────────────────────────────────────────────────────────    |
|  gpt-4          | 25,000   | 7,500,000 | $180.00 | 77%            |
|  gpt-4-turbo    | 15,000   | 3,500,000 | $35.00  | 15%            |
|  claude-3       | 5,678    | 1,456,789 | $19.56  | 8%             |
|                                                                    |
+------------------------------------------------------------------+
|                                                                    |
|  TENDENCIAS                                                        |
|  ─────────────────────────────────────────────────────────────    |
|  vs Mes Anterior:                                                  |
|  - Requests:    +15% ▲                                            |
|  - Costo:       +8% ▲                                             |
|  - Latencia:    -12% ▼ (mejora)                                   |
|  - Error Rate:  -25% ▼ (mejora)                                   |
|                                                                    |
+------------------------------------------------------------------+
```

### Exportar Datos

```php
// Exportar datos del dashboard
$dashboardClient->export([
    'format' => 'csv',  // csv, json, xlsx
    'date_range' => [
        'from' => '2024-01-01',
        'to' => '2024-01-31',
    ],
    'include' => [
        'traces',
        'metrics',
        'costs',
        'errors',
    ],
    'filters' => [
        'agents' => ['chatbot-ventas', 'asistente'],
        'environments' => ['production'],
    ],
]);
```

---

## SDK del Dashboard

### Instalacion

```bash
composer require agentphp/dashboard-client
```

### Uso Basico

```php
use AgentPHP\Dashboard\DashboardClient;

$client = new DashboardClient([
    'api_key' => $_ENV['DASHBOARD_API_KEY'],
    'base_url' => 'https://api.dashboard.com',
]);

// Obtener estadisticas
$stats = $client->getStats([
    'from' => '-24hours',
    'to' => 'now',
    'group_by' => 'hour',
]);

// Buscar trazas
$traces = $client->searchTraces([
    'agent_name' => 'chatbot-ventas',
    'status' => 'error',
    'min_duration_ms' => 5000,
    'limit' => 100,
]);

// Obtener detalle de traza
$trace = $client->getTrace('4bf92f3577b34da6a3ce929d0e0e4736');

// Obtener metricas de costos
$costs = $client->getCosts([
    'period' => 'this_month',
    'group_by' => 'agent',
]);

// Configurar agente
$client->updateAgentConfig('agent_abc123', [
    'model' => ['temperature' => 0.8],
    'limits' => ['daily_budget_usd' => 15.00],
]);

// Crear alerta
$client->createAlert([
    'name' => 'Latencia Critica',
    'condition' => 'p99_latency_ms > 10000',
    'channels' => ['slack', 'email'],
]);
```

### Streaming de Eventos

```php
// Escuchar eventos en tiempo real
$client->streamEvents(function ($event) {
    switch ($event['type']) {
        case 'span.created':
            echo "Nuevo span: {$event['data']['name']}\n";
            break;
        case 'trace.completed':
            echo "Traza completada: {$event['trace_id']}\n";
            break;
        case 'alert.triggered':
            echo "ALERTA: {$event['alert']['name']}\n";
            break;
    }
}, [
    'agents' => ['chatbot-ventas'],
    'environments' => ['production'],
]);
```

---

## Integraciones

### Grafana

```yaml
# grafana-datasource.yaml
apiVersion: 1
datasources:
  - name: AgentPHP-Tracing
    type: prometheus
    url: https://api.dashboard.com/prometheus
    access: proxy
    basicAuth: true
    basicAuthUser: $DASHBOARD_API_KEY
    jsonData:
      httpMethod: POST
```

### Prometheus Metrics

```
# Metricas disponibles

# Requests totales
agent_requests_total{agent="chatbot", status="ok"}

# Latencia
agent_request_duration_seconds{agent="chatbot", quantile="0.95"}

# Tokens
agent_tokens_total{agent="chatbot", type="input"}
agent_tokens_total{agent="chatbot", type="output"}

# Costos
agent_cost_usd_total{agent="chatbot", model="gpt-4"}

# Errores
agent_errors_total{agent="chatbot", error_type="rate_limit"}
```

### Slack Integration

```php
$client->configureSlackIntegration([
    'webhook_url' => 'https://hooks.slack.com/services/xxx/yyy/zzz',
    'channel' => '#agentes-alertas',
    'events' => [
        'alert.triggered' => true,
        'alert.resolved' => true,
        'daily_summary' => true,
    ],
    'daily_summary_time' => '09:00',
]);
```

---

## Preguntas Frecuentes

### Como reducir costos?

1. **Revisar modelos**: Usar modelos mas economicos cuando sea posible
2. **Optimizar prompts**: Reducir tokens de entrada
3. **Cachear respuestas**: Evitar llamadas repetitivas
4. **Ajustar temperature**: Lower temperature = menos tokens de salida
5. **Configurar limites**: Establecer budgets diarios

### Como mejorar latencia?

1. **Revisar herramientas**: Identificar herramientas lentas
2. **Paralelizar**: Ejecutar herramientas en paralelo
3. **Reducir pasos ReAct**: Menos iteraciones = mas rapido
4. **Seleccionar modelo**: Modelos mas rapidos (gpt-4-turbo vs gpt-4)
5. **Optimizar red**: Usar regiones cercanas

### Como debuggear errores?

1. **Filtrar por status=error**: Ver todas las trazas con error
2. **Revisar eventos**: Los eventos muestran el punto de fallo
3. **Examinar atributos**: Parametros y contexto del error
4. **Correlacionar**: Buscar patrones en errores similares
5. **Configurar alertas**: Notificacion inmediata de errores

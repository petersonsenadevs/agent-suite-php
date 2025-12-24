# AgentPHP SDK - Dashboard API Format

Este documento describe el formato exacto de los datos que el SDK envía al dashboard.

## Endpoints

### 1. Registro de Agente
**POST** `/api/v1/agents/register`

Registra o actualiza un agente en el dashboard.

### 2. Ingesta de Trazas
**POST** `/api/v1/traces/ingest`

Envía las trazas de ejecución del agente.

---

## 1. Registro de Agente

### Headers
```
Content-Type: application/json
Accept: application/json
Authorization: Bearer <API_KEY>
```

### Payload
```json
{
    "agent_id": "agent_eed20696037110c4",
    "name": "CustomerSupportBot",
    "description": "Customer support agent with knowledge base, order management, and refund processing.",
    "project": "e-commerce-support",
    "environment": "development",
    "version": "2.1.0",
    "sdk_version": "1.5.0",
    "tags": ["customer-support", "e-commerce", "react-mode"],
    "schema": {
        "nodes": [...],
        "edges": [...]
    },
    "visualization": {
        "nodes": [...],
        "edges": [...]
    }
}
```

### Campos

| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `agent_id` | string | Sí | ID único del agente (generado por hash de la config) |
| `name` | string | Sí | Nombre del agente |
| `description` | string | No | Descripción del agente |
| `project` | string | No | Nombre del proyecto |
| `environment` | string | No | Entorno (development, staging, production) |
| `version` | string | No | Versión del agente |
| `sdk_version` | string | Sí | Versión del SDK (ej: "1.5.0") |
| `tags` | string[] | No | Tags para categorización |
| `schema` | object | Sí | Estructura del agente (nodes + edges) |
| `visualization` | object | No | Datos de visualización para grafos |

---

## 2. Schema (Estructura del Agente)

El schema representa la arquitectura del agente como un grafo dirigido.

### schema.nodes

Array de nodos que representan los componentes del agente.

```json
{
    "nodes": [
        {
            "id": "input",
            "type": "input",
            "label": "User Input"
        },
        {
            "id": "agent",
            "type": "agent",
            "label": "CustomerSupportBot",
            "data": {
                "name": "CustomerSupportBot",
                "max_iterations": 10,
                "react_mode": true
            }
        },
        {
            "id": "llm",
            "type": "llm",
            "label": "openai",
            "data": {
                "provider": "openai",
                "model": "gpt-4",
                "supports_tools": true,
                "supports_function_calling": true,
                "temperature": 0.7,
                "max_tokens": 2000
            }
        },
        {
            "id": "memory",
            "type": "memory",
            "label": "ConversationMemory",
            "data": {
                "type": "conversation",
                "max_messages": null
            }
        },
        {
            "id": "react",
            "type": "react",
            "label": "ReAct Loop",
            "data": {
                "max_steps": 7,
                "require_thought": true
            }
        },
        {
            "id": "tool_search_knowledge_base",
            "type": "tool",
            "label": "search_knowledge_base",
            "data": {
                "name": "search_knowledge_base",
                "description": "Search the company knowledge base...",
                "requires_approval": false,
                "parameters": {...}
            }
        },
        {
            "id": "middleware_RetryMiddleware",
            "type": "middleware",
            "label": "RetryMiddleware",
            "data": {
                "class": "RetryMiddleware",
                "order": 0
            }
        },
        {
            "id": "output",
            "type": "output",
            "label": "Response"
        }
    ]
}
```

### Tipos de Nodos

| Tipo | Descripción | Campos en `data` |
|------|-------------|------------------|
| `input` | Entrada del usuario | - |
| `output` | Respuesta del agente | - |
| `agent` | Orquestador principal | `name`, `max_iterations`, `react_mode` |
| `llm` | Proveedor LLM | `provider`, `model`, `supports_tools`, `temperature`, `max_tokens` |
| `memory` | Sistema de memoria | `type`, `max_messages` |
| `tool` | Herramienta disponible | `name`, `description`, `requires_approval`, `parameters` |
| `middleware` | Middleware | `class`, `order` |
| `react` | Loop ReAct (si habilitado) | `max_steps`, `require_thought` |

### schema.edges

Array de conexiones entre nodos.

```json
{
    "edges": [
        {
            "id": "e_0",
            "source": "input",
            "target": "agent",
            "type": "flow"
        },
        {
            "id": "e_1",
            "source": "agent",
            "target": "llm",
            "type": "flow"
        },
        {
            "id": "e_2",
            "source": "agent",
            "target": "memory",
            "type": "context"
        },
        {
            "id": "e_3",
            "source": "agent",
            "target": "react",
            "type": "flow"
        },
        {
            "id": "e_4",
            "source": "react",
            "target": "tool_search_knowledge_base",
            "type": "tool_call"
        },
        {
            "id": "e_5",
            "source": "agent",
            "target": "middleware_RetryMiddleware",
            "type": "middleware"
        },
        {
            "id": "e_6",
            "source": "agent",
            "target": "output",
            "type": "flow"
        }
    ]
}
```

### Tipos de Edges

| Tipo | Descripción |
|------|-------------|
| `flow` | Flujo principal de datos |
| `tool_call` | Llamada a herramienta |
| `context` | Conexión de contexto (memoria) |
| `middleware` | Procesamiento de middleware |

---

## 3. Visualization (Para Grafos UI)

Formato listo para librerías de grafos como React Flow, Svelvet, D3.

```json
{
    "nodes": [
        {
            "id": "llm",
            "type": "llm",
            "data": {
                "label": "openai",
                "provider": "openai",
                "model": "gpt-4"
            },
            "position": {
                "x": 300,
                "y": 200
            },
            "style": {
                "background": "#f59e0b",
                "color": "#ffffff"
            }
        }
    ],
    "edges": [
        {
            "id": "e_0",
            "source": "input",
            "target": "agent",
            "type": "flow",
            "animated": false,
            "style": {
                "stroke": "#9ca3af"
            }
        }
    ]
}
```

### Colores por Tipo de Nodo

| Tipo | Background | Color |
|------|------------|-------|
| `input` | #22c55e (verde) | #ffffff |
| `output` | #3b82f6 (azul) | #ffffff |
| `agent` | #8b5cf6 (violeta) | #ffffff |
| `llm` | #f59e0b (naranja) | #ffffff |
| `tool` | #ec4899 (rosa) | #ffffff |
| `memory` | #06b6d4 (cyan) | #ffffff |
| `middleware` | #6b7280 (gris) | #ffffff |
| `react` | #10b981 (esmeralda) | #ffffff |

### Posiciones Sugeridas

El SDK calcula posiciones automáticas basadas en el tipo:

| Tipo | X | Y base |
|------|---|--------|
| `input` | 100 | 300 |
| `agent` | 300 | 300 |
| `llm` | 300 | 100 |
| `memory` | 500 | 100 |
| `react` | 300 | 500 |
| `tool` | 500 | 300 + (index * 80) |
| `middleware` | 100 | 100 + (index * 80) |
| `output` | 700 | 300 |

---

## 4. Ingesta de Trazas

### Headers
```
Content-Type: application/json
Authorization: Bearer <API_KEY>
```

### Payload
```json
{
    "agent_id": "agent_eed20696037110c4",
    "trace_id": "abc123def456",
    "name": "agent.chat.CustomerSupportBot",
    "spans": [
        {
            "id": "span_001",
            "trace_id": "abc123def456",
            "parent_span_id": null,
            "name": "agent.chat.CustomerSupportBot",
            "kind": "agent",
            "start_time_ns": 1703001234567890000,
            "end_time_ns": 1703001234789012000,
            "status": "ok",
            "attributes": {
                "user_prompt": "Hi, I need help with my order",
                "agent.name": "CustomerSupportBot",
                "agent.max_iterations": 10
            },
            "llm": {
                "provider": "openai",
                "model": "gpt-4",
                "input_tokens": 150,
                "output_tokens": 80,
                "cost_usd": 0.0034
            }
        },
        {
            "id": "span_002",
            "trace_id": "abc123def456",
            "parent_span_id": "span_001",
            "name": "tool.search_knowledge_base",
            "kind": "tool",
            "start_time_ns": 1703001234600000000,
            "end_time_ns": 1703001234650000000,
            "status": "ok",
            "attributes": {
                "tool.name": "search_knowledge_base",
                "tool.arguments": "{\"query\": \"order help\"}",
                "tool.result": "{\"results\": [...]}"
            }
        }
    ]
}
```

### Campos del Payload Principal

| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `agent_id` | string | Sí | ID del agente registrado |
| `trace_id` | string | Sí | ID único de la traza |
| `name` | string | Sí | Nombre de la traza (del span raíz) |
| `spans` | array | Sí | Array de spans |

### Campos de cada Span

| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `id` | string | Sí | ID único del span |
| `trace_id` | string | Sí | ID de la traza padre |
| `parent_span_id` | string\|null | Sí | ID del span padre (null si es raíz) |
| `name` | string | Sí | Nombre del span |
| `kind` | string | Sí | Tipo de span (ver abajo) |
| `start_time_ns` | number | Sí | Tiempo inicio en nanosegundos |
| `end_time_ns` | number | Sí | Tiempo fin en nanosegundos |
| `status` | string | Sí | Estado: "ok", "error", "unset" |
| `attributes` | object | No | Atributos libres |
| `events` | array | No | Eventos que ocurrieron durante el span |
| `llm` | object | No | Datos LLM (si aplica) |

### Atributos Importantes (en `attributes`)

Para spans de tipo `agent`:

| Atributo | Tipo | Descripción |
|----------|------|-------------|
| `user_prompt` | string | Mensaje/pregunta del usuario |
| `user_prompt_length` | number | Longitud del mensaje del usuario |
| `assistant_response` | string | Respuesta del asistente |
| `assistant_response_length` | number | Longitud de la respuesta |
| `finish_reason` | string | Razón de finalización (stop, tool_calls, etc.) |
| `conversation.message_count` | number | Número de mensajes en la conversación |
| `conversation.history` | array | Historial de la conversación |
| `agent.name` | string | Nombre del agente |
| `agent.has_tools` | boolean | Si tiene herramientas |
| `agent.tool_count` | number | Número de herramientas |
| `agent.react_enabled` | boolean | Si ReAct está habilitado |
| `llm.provider` | string | Proveedor LLM |
| `llm.model` | string | Modelo LLM |
| `llm.input_tokens` | number | Tokens de entrada |
| `llm.output_tokens` | number | Tokens de salida |
| `llm.tokens.total` | number | Total de tokens |

Para spans de tipo `tool`:

| Atributo | Tipo | Descripción |
|----------|------|-------------|
| `tool.id` | string | ID del tool call |
| `tool.name` | string | Nombre de la herramienta |
| `tool.arguments` | string | Argumentos (JSON) |
| `tool.arguments.count` | number | Número de argumentos |
| `tool.result` | string | Resultado de la herramienta |
| `tool.result.length` | number | Longitud del resultado |
| `tool.success` | boolean | Si la ejecución fue exitosa |

### Tipos de Span (kind)

| Kind | Descripción |
|------|-------------|
| `agent` | Operación principal del agente |
| `llm` | Llamada al LLM |
| `tool` | Ejecución de herramienta |
| `memory` | Operación de memoria |
| `middleware` | Procesamiento de middleware |
| `react` | Paso de razonamiento ReAct |
| `workflow` | Flujo de trabajo completo |

### Objeto LLM (opcional)

Solo se incluye cuando el span involucra una llamada al LLM.

```json
{
    "llm": {
        "provider": "openai",
        "model": "gpt-4",
        "input_tokens": 150,
        "output_tokens": 80,
        "cost_usd": 0.0034
    }
}
```

| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `provider` | string | Sí | Proveedor (openai, anthropic, google, etc.) |
| `model` | string | Sí | Modelo usado |
| `input_tokens` | number | Sí | Tokens de entrada (0 si no disponible) |
| `output_tokens` | number | Sí | Tokens de salida (0 si no disponible) |
| `cost_usd` | number | No | Costo estimado en USD |

---

## 5. Tiempos en Nanosegundos

El SDK envía tiempos en nanosegundos (ns). Para convertir:

```javascript
// PHP -> Nanosegundos
const ns = Math.floor(microtime_float * 1e9);

// Nanosegundos -> JavaScript Date
const date = new Date(ns / 1e6);

// Nanosegundos -> Segundos
const seconds = ns / 1e9;

// Duración en millisegundos
const durationMs = (end_time_ns - start_time_ns) / 1e6;
```

---

## 6. Ejemplo Completo de Flujo

### 1. Al hacer build() del agente:
```
POST /api/v1/agents/register
{
    "agent_id": "agent_eed20696037110c4",
    "name": "CustomerSupportBot",
    "schema": {...},
    ...
}
```

### 2. Al ejecutar agent->chat():
```
POST /api/v1/traces/ingest
{
    "agent_id": "agent_eed20696037110c4",
    "trace_id": "trace_abc123",
    "name": "agent.chat.CustomerSupportBot",
    "spans": [
        { span raíz del chat },
        { span de llamada LLM },
        { span de tool call si hubo },
        ...
    ]
}
```

---

## 7. Validación Backend

El backend debe validar:

1. **agent_id**: String no vacío
2. **trace_id**: String no vacío
3. **spans**: Array no vacío
4. **Cada span**:
   - `id`: String no vacío
   - `trace_id`: String no vacío
   - `name`: String no vacío
   - `kind`: Uno de los valores válidos
   - `start_time_ns`: Number entero positivo
   - `end_time_ns`: Number entero positivo >= start_time_ns
   - `status`: "ok" | "error" | "unset"
5. **llm** (si presente):
   - `provider`: String no vacío
   - `model`: String no vacío
   - `input_tokens`: Number >= 0
   - `output_tokens`: Number >= 0

---

## 8. Respuestas Esperadas

### Éxito (200)
```json
{
    "success": true,
    "agent_id": "agent_eed20696037110c4",
    "message": "Agent registered successfully"
}
```

### Error de Validación (400)
```json
{
    "error": {
        "formErrors": [],
        "fieldErrors": {
            "spans": ["Invalid input: expected number, received null"]
        }
    }
}
```

### No Autorizado (401)
```json
{
    "error": "Invalid API key"
}
```

### Agente No Encontrado (404)
```json
{
    "error": "Agent not found"
}
```

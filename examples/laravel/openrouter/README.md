# OpenRouter + AgentPHP - Ejemplos Completos para Laravel

Ejemplos completos que muestran cómo usar AgentPHP con OpenRouter en Laravel, incluyendo:

- **Modo Normal**: Chat simple y consultas a base de datos
- **Modo ReAct**: Razonamiento paso a paso + actuación (mejor para análisis complejos)
- **Herramienta SQL Dinámica**: Lectura segura de cualquier base de datos configurada

## Contenidos

### Archivos principales

1. **DynamicSQLReadTool.php** - Herramienta de lectura SQL segura
2. **OpenRouterNormalModeController.php** - Controlador para modo normal
3. **OpenRouterReActModeController.php** - Controlador para modo ReAct
4. **routes-api.php** - Definición de rutas
5. **config-services.php** - Configuración de servicios

## Instalación

### 1. Copiar archivos

```bash
# Herramienta
cp DynamicSQLReadTool.php app/Tools/

# Controladores
cp OpenRouterNormalModeController.php app/Http/Controllers/
cp OpenRouterReActModeController.php app/Http/Controllers/
```

### 2. Agregar rutas

En `routes/api.php`:

```php
use App\Http\Controllers\OpenRouterNormalModeController;
use App\Http\Controllers\OpenRouterReActModeController;

// Modo Normal
Route::prefix('openrouter/normal')->group(function () {
    Route::post('/chat', [OpenRouterNormalModeController::class, 'chat']);
    Route::post('/database-query', [OpenRouterNormalModeController::class, 'databaseQuery']);
    Route::post('/data-analysis', [OpenRouterNormalModeController::class, 'dataAnalysis']);
});

// Modo ReAct
Route::prefix('openrouter/react')->group(function () {
    Route::post('/database-query', [OpenRouterReActModeController::class, 'databaseQuery']);
    Route::post('/analysis', [OpenRouterReActModeController::class, 'analysis']);
    Route::post('/reasoning', [OpenRouterReActModeController::class, 'reasoning']);
});
```

### 3. Configurar variables de entorno

En `.env`:

```env
# OpenRouter
OPENROUTER_API_KEY=sk-or-v1-xxxxx
OPENROUTER_MODEL=meta-llama/llama-2-70b-chat:free
```

En `config/services.php`:

```php
'openrouter' => [
    'key' => env('OPENROUTER_API_KEY'),
    'model' => env('OPENROUTER_MODEL', 'meta-llama/llama-2-70b-chat:free'),
],
```

## Modos de operación

### Modo Normal

Ideal para:
- Conversaciones generales
- Búsqueda de información
- Consultas simples a BD
- Análisis rápido

**Características**:
- Respuestas rápidas
- Menor costo de tokens
- Sin razonamiento explícito
- Bueno para operaciones simples

### Modo ReAct (Reasoning + Acting)

Ideal para:
- Análisis complejos
- Decisiones importantes
- Investigaciones multi-paso
- Debugging

**Características**:
- Razonamiento paso a paso
- Transparencia en el proceso
- Mejor para problemas complejos
- Mayor uso de tokens pero más precisión

## Ejemplo de uso

### Modo Normal - Chat Simple

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/chat \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuáles son los mejores frameworks PHP?"
  }'
```

Respuesta:
```json
{
  "success": true,
  "message": "Los mejores frameworks PHP son...",
  "model": "meta-llama/llama-2-70b-chat:free",
  "usage": {
    "input_tokens": 10,
    "output_tokens": 150,
    "total_tokens": 160
  },
  "duration_ms": 2500
}
```

### Modo Normal - Consulta a BD

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/database-query \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuántos usuarios hay registrados?",
    "allowed_databases": ["mysql"]
  }'
```

Respuesta:
```json
{
  "success": true,
  "message": "Hay 245 usuarios registrados...",
  "tool_calls": [
    {
      "step": 1,
      "tool": "sql_read",
      "operation": "count",
      "table": "users"
    }
  ],
  "duration_ms": 1200
}
```

### Modo ReAct - Consulta con Razonamiento

```bash
curl -X POST http://localhost:8000/api/openrouter/react/database-query \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuáles son los top 5 productos más vendidos?",
    "database": "mysql",
    "verbose": true
  }'
```

Respuesta:
```json
{
  "success": true,
  "answer": "Los top 5 productos más vendidos son...",
  "reasoning_steps": [
    {
      "step": 1,
      "type": "thought",
      "content": "Para encontrar los top 5 productos..."
    },
    {
      "step": 1,
      "type": "action",
      "tools": ["sql_read"]
    },
    {
      "step": 1,
      "type": "observation",
      "observations": 1
    }
  ],
  "total_steps": 5,
  "react_iterations": 3,
  "duration_ms": 3500
}
```

### Modo ReAct - Ver Proceso de Razonamiento

```bash
curl -X POST http://localhost:8000/api/openrouter/react/reasoning \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuál es el cliente que más ha gastado?",
    "database": "mysql",
    "show_details": true
  }'
```

Respuesta muestra el trace completo:
```json
{
  "success": true,
  "complete_reasoning_trace": [
    {
      "step": 1,
      "type": "THOUGHT",
      "content": "Para encontrar el cliente que más ha gastado...",
      "timestamp": "2024-01-02T10:30:00+00:00"
    },
    {
      "step": 1,
      "type": "ACTION",
      "tools": [
        {
          "tool": "sql_read",
          "arguments": {
            "operation": "aggregate",
            "table": "orders",
            "aggregate_function": "SUM",
            "aggregate_column": "total"
          }
        }
      ]
    },
    {
      "step": 1,
      "type": "OBSERVATION",
      "results": [
        {
          "tool": "sql_read",
          "success": true,
          "summary": "..."
        }
      ]
    },
    {
      "step": 4,
      "type": "FINAL_ANSWER",
      "content": "El cliente que más ha gastado es...",
      "timestamp": "2024-01-02T10:30:05+00:00"
    }
  ],
  "total_steps": 4,
  "duration_ms": 5200
}
```

## Herramienta DynamicSQLReadTool

Lee datos de cualquier base de datos configurada de forma segura.

### Operaciones soportadas

| Operación | Descripción | Parámetros |
|-----------|-------------|-----------|
| `list` | Listar registros | table, columns, limit, offset, order_by |
| `count` | Contar registros | table, where_column, where_value |
| `find` | Buscar por valor | table, where_column, where_value, columns |
| `search` | Búsqueda de texto (LIKE) | table, where_column, where_value, columns, limit |
| `aggregate` | Agregaciones | table, aggregate_function, aggregate_column |

### Funciones de agregación

- `COUNT` - Contar registros
- `SUM` - Suma total
- `AVG` - Promedio
- `MIN` - Valor mínimo
- `MAX` - Valor máximo

### Operadores de filtro

- `=` - Igual a
- `>` - Mayor que
- `<` - Menor que
- `>=` - Mayor o igual
- `<=` - Menor o igual
- `LIKE` - Búsqueda de texto
- `IN` - En lista de valores

### Ejemplos

```php
// Usar la herramienta directamente
$tool = new DynamicSQLReadTool(['mysql', 'pgsql']);

// Listar usuarios
$tool->handle([
    'database' => 'mysql',
    'operation' => 'list',
    'table' => 'users',
    'columns' => ['id', 'name', 'email'],
    'limit' => 20,
]);

// Contar registros
$tool->handle([
    'database' => 'mysql',
    'operation' => 'count',
    'table' => 'users',
]);

// Búsqueda
$tool->handle([
    'database' => 'mysql',
    'operation' => 'search',
    'table' => 'users',
    'where_column' => 'email',
    'where_value' => '@example.com',
    'limit' => 10,
]);

// Agregación
$tool->handle([
    'database' => 'mysql',
    'operation' => 'aggregate',
    'table' => 'orders',
    'aggregate_function' => 'SUM',
    'aggregate_column' => 'total',
]);
```

## Prompts optimizados

### Modo Normal - Sistema

```
Eres un asistente inteligente y útil.

Características:
- Respondes en español a menos que se indique otro idioma
- Eres conciso pero completo en tus respuestas
- Explicas conceptos técnicos de forma clara
- Proporcionas ejemplos cuando es relevante
- Si no sabes algo, lo dices honestamente
- Eres siempre profesional y cortés
```

### Modo ReAct - Sistema

```
Eres un agente especializado que usa el patrón ReAct.

Tu proceso:
1. PIENSA: Entiende el problema, planifica acciones
2. ACTÚA: Ejecuta herramientas
3. OBSERVA: Analiza resultados
4. REPITE: Si necesitas más datos
5. RESPONDE: Proporciona respuesta final

Sé metódico y explica tu razonamiento en cada paso.
```

## Seguridad

### Validación en DynamicSQLReadTool

- Solo operaciones de lectura (SELECT)
- Validación de tablas contra inyección SQL
- Validación de columnas contra inyección SQL
- Límite máximo de 100 registros por consulta
- Bases de datos permitidas configurables
- Operadores de filtro validados

### Best Practices

1. **Configurar BD permitidas**:
```php
$tool = new DynamicSQLReadTool(['mysql', 'pgsql']);
```

2. **Usar en controladores autenticados**:
```php
Route::middleware('auth')->post('/api/openrouter/react/analysis', ...);
```

3. **Registrar accesos**:
```php
$agent->onAction(function(int $step, $response) {
    \Log::info('SQL Tool used', ['step' => $step]);
});
```

## Performance

### Modo Normal vs ReAct

| Aspecto | Normal | ReAct |
|---------|--------|-------|
| Velocidad | ⚡⚡⚡ Rápido | ⚡⚡ Más lento |
| Tokens | Menos | Más |
| Precisión | Buena | Muy buena |
| Transparencia | Media | Alta |
| Uso ideal | Consultas simples | Análisis complejos |

### Optimizaciones

1. **Cache de resultados**:
```php
$cacheKey = 'sql_result_' . md5($message);
if (Cache::has($cacheKey)) {
    return Cache::get($cacheKey);
}
```

2. **Limitar tokens**:
```php
->withMaxTokens(2000)  // Modo normal
->withMaxTokens(3000)  // ReAct
```

3. **Timeout apropiado**:
```php
->withTimeout(30)   // Modo normal
->withTimeout(60)   // ReAct
```

## Troubleshooting

### Error: "Api key not provided"
- Verificar que `OPENROUTER_API_KEY` está en `.env`
- Que `config('services.openrouter.key')` retorna la clave

### Error: "Model not found"
- Verificar modelo de OpenRouter válido
- Usar `/api/models` de OpenRouter para lista actualizada

### Consultas lentes
- Aumentar `max_tokens` puede ralentizar
- Para análisis complejos, usar ReAct
- Verificar índices de BD

### Respuestas inconsistentes
- Reducir temperatura para más consistencia
- Usar ReAct para mejor razonamiento
- Verificar que prompts son claros

## Recursos

- [Documentación AgentPHP](../../README.md)
- [Documentación OpenRouter](https://openrouter.ai/docs)
- [Modelos disponibles en OpenRouter](https://openrouter.ai/docs/models)

## Ejemplos adicionales

Ver carpeta `examples/` para más ejemplos de:
- Multi-agentes
- Streaming
- Human-in-the-loop
- Middleware personalizado
- Herramientas personalizadas

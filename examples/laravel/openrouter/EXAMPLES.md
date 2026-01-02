# Ejemplos de Uso - Modo Normal y ReAct

## Tabla de Contenidos

1. [Modo Normal - Ejemplos](#modo-normal---ejemplos)
2. [Modo ReAct - Ejemplos](#modo-react---ejemplos)
3. [Casos de Uso Reales](#casos-de-uso-reales)
4. [Interpretación de Respuestas](#interpretación-de-respuestas)

---

## Modo Normal - Ejemplos

El modo normal es ideal para consultas simples y conversaciones rápidas.

### 1. Chat Simple

**Descripción**: Conversación general sin herramientas.

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/chat \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuáles son los mejores frameworks PHP actuales?"
  }'
```

**Respuesta**:
```json
{
  "success": true,
  "message": "En 2024, los mejores frameworks PHP son:\n\n1. Laravel - Framework más popular...",
  "model": "meta-llama/llama-2-70b-chat:free",
  "finish_reason": "stop",
  "usage": {
    "input_tokens": 18,
    "output_tokens": 156,
    "total_tokens": 174
  },
  "duration_ms": 2341
}
```

### 2. Consulta Simple a Base de Datos

**Descripción**: Preguntar cuántos registros hay en una tabla.

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/database-query \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuántos usuarios están registrados en la base de datos?",
    "allowed_databases": ["mysql"]
  }'
```

**Respuesta**:
```json
{
  "success": true,
  "message": "Según los datos de la base de datos, hay 1,245 usuarios registrados. Este es un número significativo que indica una comunidad de usuarios establecida.",
  "tool_calls": [
    {
      "step": 1,
      "tool": "sql_read",
      "operation": "count",
      "table": "users"
    }
  ],
  "tool_count": 1,
  "usage": {
    "total_tokens": 287
  },
  "duration_ms": 1847
}
```

### 3. Búsqueda de Datos Específicos

**Descripción**: Buscar usuarios por dominio de email.

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/database-query \
  -H "Content-Type: application/json" \
  -d '{
    "message": "Muéstrame todos los usuarios de ejemplo.com",
    "allowed_databases": ["mysql"]
  }'
```

**Flujo del agente**:
1. Entiende que necesita buscar en tabla `users`
2. Filtra por email que contiene "@example.com"
3. Ejecuta `sql_read` con operation: "search"
4. Retorna resultados en lenguaje natural

**Respuesta esperada**:
```json
{
  "success": true,
  "message": "Encontré 23 usuarios del dominio example.com. Los principales son:\n- usuario1@example.com\n- usuario2@example.com\n...",
  "tool_calls": [
    {
      "step": 1,
      "tool": "sql_read",
      "operation": "search",
      "table": "users"
    }
  ]
}
```

### 4. Análisis Rápido de Datos

**Descripción**: Obtener estadísticas básicas.

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/data-analysis \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuál es el precio promedio de nuestros productos?",
    "database": "mysql"
  }'
```

**Respuesta esperada**:
```json
{
  "success": true,
  "analysis": "El precio promedio de los productos es $45.99. Esto indica un catálogo de precios moderados. La distribución va desde $9.99 hasta $199.99, mostrando una buena variedad.",
  "duration_ms": 3100
}
```

---

## Modo ReAct - Ejemplos

El modo ReAct es ideal para análisis complejos donde queremos ver el razonamiento.

### 1. Consulta con Razonamiento Visible

**Descripción**: El agente razona antes de actuar.

```bash
curl -X POST http://localhost:8000/api/openrouter/react/database-query \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuáles son los top 5 clientes por gastos totales?",
    "database": "mysql",
    "verbose": true
  }'
```

**Respuesta**:
```json
{
  "success": true,
  "answer": "Los top 5 clientes por gastos totales son:\n1. Juan García - $8,450\n2. María López - $7,230\n...",
  "reasoning_steps": [
    {
      "step": 1,
      "type": "thought",
      "content": "Para encontrar los top 5 clientes por gastos, necesito:\n1. Sumar los gastos por cliente (SUM en tabla orders)\n2. Ordenar de mayor a menor\n3. Limitar a los primeros 5\nVoy a usar agregación en la tabla orders con GROUP BY cliente_id."
    },
    {
      "step": 1,
      "type": "action",
      "actions": [
        {
          "tool": "sql_read",
          "arguments": {
            "operation": "aggregate",
            "table": "orders",
            "aggregate_function": "SUM",
            "aggregate_column": "total",
            "order_by": {
              "column": "total",
              "direction": "desc"
            },
            "limit": 5
          }
        }
      ]
    },
    {
      "step": 1,
      "type": "observation",
      "observations": 1
    }
  ],
  "total_steps": 3,
  "react_iterations": 1,
  "duration_ms": 3456
}
```

### 2. Análisis Multi-Paso

**Descripción**: Análisis complejo que requiere múltiples consultas.

```bash
curl -X POST http://localhost:8000/api/openrouter/react/analysis \
  -H "Content-Type: application/json" \
  -d '{
    "message": "Analiza las ventas: ¿cuáles son los productos más vendidos?, ¿cuál es el ingreso promedio por orden?, ¿hay tendencias por mes?",
    "database": "mysql"
  }'
```

**Respuesta esperada** (simplificada):
```json
{
  "success": true,
  "analysis": "Análisis completo de ventas:\n\n1. PRODUCTOS MÁS VENDIDOS:\n   - Producto A: 450 unidades ($22,500)\n   - Producto B: 380 unidades ($19,000)\n   ...\n\n2. INGRESO PROMEDIO:\n   - Por orden: $125.50\n   - Por cliente: $1,245\n   ...\n\n3. TENDENCIAS:\n   - Enero: 50% aumento\n   - Febrero: 30% aumento\n   ...",
  "queries_executed": 6,
  "tool_calls": [
    {
      "step": 1,
      "tool": "sql_read",
      "operation": "aggregate"
    },
    {
      "step": 2,
      "tool": "sql_read",
      "operation": "aggregate"
    }
    // ... más consultas
  ],
  "duration_ms": 5832
}
```

### 3. Ver Proceso de Razonamiento Completo

**Descripción**: Endpoint especial para debugging que muestra cada paso.

```bash
curl -X POST http://localhost:8000/api/openrouter/react/reasoning \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Qué productos tienen margen de ganancia inferior al 20%?",
    "database": "mysql",
    "show_details": true
  }'
```

**Respuesta** (trace completo):
```json
{
  "success": true,
  "query": "¿Qué productos tienen margen de ganancia inferior al 20%?",
  "complete_reasoning_trace": [
    {
      "step": 1,
      "type": "THOUGHT",
      "content": "Para responder esta pregunta necesito:\n1. Obtener lista de productos con sus costos\n2. Calcular el margen: (precio - costo) / precio * 100\n3. Filtrar donde margen < 20%\n\nVoy a hacer dos consultas:\nPrimero listar productos con columnas relevantes",
      "timestamp": "2024-01-02T10:30:00+00:00"
    },
    {
      "step": 1,
      "type": "ACTION",
      "tools": [
        {
          "tool": "sql_read",
          "arguments": {
            "operation": "list",
            "table": "products",
            "columns": ["id", "name", "price", "cost"]
          }
        }
      ],
      "timestamp": "2024-01-02T10:30:01+00:00"
    },
    {
      "step": 1,
      "type": "OBSERVATION",
      "results": [
        {
          "tool": "sql_read",
          "success": true,
          "summary": "Obtuve 156 productos con sus precios y costos..."
        }
      ],
      "timestamp": "2024-01-02T10:30:02+00:00"
    },
    {
      "step": 2,
      "type": "THOUGHT",
      "content": "Analizando los datos, encontré que los productos con margen < 20% son:\n- Producto X: margen 15.5%\n- Producto Y: margen 18.2%\n\nEstos requieren revisión de precios.",
      "timestamp": "2024-01-02T10:30:03+00:00"
    },
    {
      "step": 3,
      "type": "FINAL_ANSWER",
      "content": "Encontré 12 productos con margen de ganancia inferior al 20%:\n1. Producto X - 15.5% de margen\n2. Producto Y - 18.2% de margen\n...\n\nRecomendación: Revisar los costos de estos productos o aumentar sus precios.",
      "timestamp": "2024-01-02T10:30:04+00:00"
    }
  ],
  "total_steps": 4,
  "final_answer": "Encontré 12 productos...",
  "duration_ms": 4234
}
```

---

## Casos de Uso Reales

### Caso 1: Reportería Mensual

**Modo Recomendado**: ReAct (para análisis profundo)

```bash
curl -X POST http://localhost:8000/api/openrouter/react/analysis \
  -H "Content-Type: application/json" \
  -d '{
    "message": "Genera un reporte de ventas mensual para enero: ingresos totales, productos top 5, clientes top 10, y comparación con diciembre"
  }'
```

### Caso 2: Búsqueda de Cliente

**Modo Recomendado**: Normal (es simple y rápido)

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/database-query \
  -H "Content-Type: application/json" \
  -d '{
    "message": "Busca el perfil del cliente con email maria@empresa.com"
  }'
```

### Caso 3: Investigación de Problema

**Modo Recomendado**: ReAct + Reasoning

```bash
curl -X POST http://localhost:8000/api/openrouter/react/reasoning \
  -H "Content-Type: application/json" \
  -d '{
    "message": "Investiga por qué las órdenes del cliente Juan García están retrasadas",
    "show_details": true
  }'
```

### Caso 4: Consulta Rápida

**Modo Recomendado**: Normal

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/chat \
  -H "Content-Type: application/json" \
  -d '{
    "message": "¿Cuál es la diferencia entre INNER JOIN y LEFT JOIN en SQL?"
  }'
```

---

## Interpretación de Respuestas

### Estructura de Respuesta - Modo Normal

```json
{
  "success": true,                    // Indica si fue exitoso
  "message": "Respuesta del agente", // La respuesta en lenguaje natural
  "tool_calls": [                    // Herramientas ejecutadas
    {
      "step": 1,
      "tool": "sql_read",
      "operation": "count",
      "table": "users"
    }
  ],
  "tool_count": 1,                   // Número total de herramientas
  "usage": {                         // Tokens utilizados
    "total_tokens": 287
  },
  "duration_ms": 1847                // Tiempo en milisegundos
}
```

### Estructura de Respuesta - Modo ReAct

```json
{
  "success": true,
  "answer": "Respuesta final",        // La respuesta después del razonamiento
  "reasoning_steps": [               // Cada paso de ReAct
    {
      "step": 1,
      "type": "thought",             // THOUGHT, ACTION, OBSERVATION
      "content": "..."               // Contenido del paso
    }
  ],
  "total_steps": 5,                  // Pasos totales
  "react_iterations": 3,             // Iteraciones ReAct
  "duration_ms": 3456                // Tiempo en ms
}
```

### Interpretación de Timestamps

```json
"complete_reasoning_trace": [
  {
    "timestamp": "2024-01-02T10:30:00+00:00",  // ISO 8601 format
    "type": "THOUGHT"                           // Evento ocurrió aquí
  }
]
```

### Verificar Éxito

```bash
# Verificar que la respuesta fue exitosa
jq '.success' response.json

# Ver herramientas utilizadas
jq '.tool_calls' response.json

# Ver tiempo de respuesta
jq '.duration_ms' response.json
```

---

## Comparación: Modo Normal vs ReAct

| Aspecto | Normal | ReAct |
|---------|--------|-------|
| Velocidad | ⚡ Rápido | ⚡⚡ Más lento |
| Tokens | Menos | Más |
| Cuando usar | Consultas simples | Análisis complejos |
| Transparencia | Baja | Alta |
| Costo | Menor | Mayor |
| Precisión | Buena | Muy buena |

**Elección práctica**:
- **Normal**: Si la respuesta debe ser rápida
- **ReAct**: Si es importante ver cómo llegó a la respuesta

---

## Tips y Mejores Prácticas

### 1. Validar Entrada

```bash
# Mensaje demasiado largo
curl -X POST http://localhost:8000/api/openrouter/normal/chat \
  -d '{
    "message": "'$(printf 'a%.0s' {1..5000})''"
  }'
# Error: 422 - Message exceeds 4000 characters
```

### 2. Usar Base de Datos Correcta

```bash
# Especificar BD explícitamente
curl -X POST http://localhost:8000/api/openrouter/react/database-query \
  -d '{
    "message": "...",
    "database": "pgsql"  # En lugar de mysql
  }'
```

### 3. Monitorear Performance

```bash
# Agregar verbose para ver logs
curl -X POST http://localhost:8000/api/openrouter/react/database-query \
  -d '{
    "message": "...",
    "verbose": true  # Más logging
  }'
```

### 4. Manejar Errores

```bash
# Respuesta de error
{
  "success": false,
  "error": "Api key not provided",
  "error_type": "ProviderException"
}

# Verificar en código
if ($response['success'] === false) {
    echo "Error: " . $response['error'];
}
```

### 5. Cache para Consultas Repetidas

```php
// En tu controlador
$cacheKey = 'agent_' . md5($message);
if (Cache::has($cacheKey)) {
    return Cache::get($cacheKey);
}

$response = $agent->chat($message);
Cache::put($cacheKey, $response, now()->addHours(1));

return $response;
```

---

## Debugging

### Verificar Configuración

```bash
php artisan tinker
>>> config('services.openrouter.key')
>>> config('services.openrouter.model')
```

### Logs

```bash
# Ver logs en tiempo real
tail -f storage/logs/laravel.log

# Filtrar por agente
tail -f storage/logs/laravel.log | grep -i agent
```

### Test Manual

```bash
# Verificar conectividad a OpenRouter
curl https://openrouter.ai/api/v1/models \
  -H "Authorization: Bearer sk-or-v1-xxxxx"
```

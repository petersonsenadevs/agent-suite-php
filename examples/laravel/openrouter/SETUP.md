# Guía de Instalación y Configuración

## Paso 1: Obtener API Key de OpenRouter

1. Ir a [openrouter.ai](https://openrouter.ai)
2. Registrarse o iniciar sesión
3. Navegar a **Keys** en el dashboard
4. Crear una nueva clave API
5. Copiar la clave (formato: `sk-or-v1-xxxxx...`)

## Paso 2: Configurar Variables de Entorno

### Opción A: Variables simples (recomendado para empezar)

En tu archivo `.env`:

```env
OPENROUTER_API_KEY=sk-or-v1-tu-clave-api-aqui
OPENROUTER_MODEL=meta-llama/llama-2-70b-chat:free
```

### Opción B: Configuración avanzada (múltiples modelos)

```env
# OpenRouter
OPENROUTER_API_KEY=sk-or-v1-tu-clave-api-aqui

# Modelos (elegir uno)
OPENROUTER_MODEL=meta-llama/llama-2-70b-chat:free        # Rápido y gratuito
OPENROUTER_MODEL=mistralai/mistral-7b-instruct:free      # Mejor razonamiento
OPENROUTER_MODEL=anthropic/claude-3-sonnet:beta          # Alta calidad (pagado)
OPENROUTER_MODEL=openai/gpt-4                            # Mejor de lo mejor (pagado)
```

## Paso 3: Copiar Archivos

```bash
# Desde la raíz del proyecto
cd your-laravel-project

# Copiar herramienta
cp vendor/agentphp/sdk/examples/laravel/openrouter/DynamicSQLReadTool.php app/Tools/

# Copiar controladores
cp vendor/agentphp/sdk/examples/laravel/openrouter/OpenRouterNormalModeController.php app/Http/Controllers/
cp vendor/agentphp/sdk/examples/laravel/openrouter/OpenRouterReActModeController.php app/Http/Controllers/
```

## Paso 4: Agregar Rutas

En `routes/api.php`:

```php
<?php

use App\Http\Controllers\OpenRouterNormalModeController;
use App\Http\Controllers\OpenRouterReActModeController;
use Illuminate\Support\Facades\Route;

// ============================================================================
// OpenRouter - Modo Normal
// ============================================================================

Route::prefix('openrouter/normal')->group(function () {
    Route::post('/chat', [OpenRouterNormalModeController::class, 'chat']);
    Route::post('/database-query', [OpenRouterNormalModeController::class, 'databaseQuery']);
    Route::post('/data-analysis', [OpenRouterNormalModeController::class, 'dataAnalysis']);
});

// ============================================================================
// OpenRouter - Modo ReAct
// ============================================================================

Route::prefix('openrouter/react')->group(function () {
    Route::post('/database-query', [OpenRouterReActModeController::class, 'databaseQuery']);
    Route::post('/analysis', [OpenRouterReActModeController::class, 'analysis']);
    Route::post('/reasoning', [OpenRouterReActModeController::class, 'reasoning']);
});
```

## Paso 5: Configurar Servicios (Opcional)

Si quieres una configuración más centralizada, en `config/services.php`:

```php
<?php

return [
    // ... otros servicios ...

    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL', 'meta-llama/llama-2-70b-chat:free'),
    ],
];
```

## Paso 6: Probar la Instalación

### Prueba 1: Chat Simple

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/chat \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "message": "Hola, ¿cómo estás?"
  }'
```

Respuesta esperada:
```json
{
  "success": true,
  "message": "Hola! Estoy bien, gracias por preguntar...",
  "model": "meta-llama/llama-2-70b-chat:free",
  "duration_ms": 2500
}
```

### Prueba 2: Consulta a BD

Primero, asegúrate de tener una tabla y datos:

```bash
# Crear tabla de ejemplo
php artisan tinker
>>> DB::table('users')->insert(['name' => 'Juan', 'email' => 'juan@example.com']);
>>> exit
```

Luego:

```bash
curl -X POST http://localhost:8000/api/openrouter/normal/database-query \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "message": "¿Cuántos usuarios hay?",
    "allowed_databases": ["mysql"]
  }'
```

Respuesta esperada:
```json
{
  "success": true,
  "message": "Hay 1 usuario registrado...",
  "tool_calls": [
    {
      "step": 1,
      "tool": "sql_read",
      "operation": "count",
      "table": "users"
    }
  ]
}
```

### Prueba 3: Modo ReAct

```bash
curl -X POST http://localhost:8000/api/openrouter/react/database-query \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "message": "¿Cuántos usuarios hay registrados?",
    "database": "mysql",
    "verbose": false
  }'
```

Respuesta esperada (muestra el proceso de razonamiento):
```json
{
  "success": true,
  "answer": "Hay 1 usuario registrado en la base de datos...",
  "reasoning_steps": [
    {
      "step": 1,
      "type": "thought",
      "content": "Para responder esta pregunta..."
    },
    {
      "step": 1,
      "type": "action",
      "actions": [...]
    }
  ],
  "total_steps": 3
}
```

## Configurar con Docker

Si usas Docker, agregar a `docker-compose.yml`:

```yaml
services:
  app:
    environment:
      - OPENROUTER_API_KEY=${OPENROUTER_API_KEY}
      - OPENROUTER_MODEL=${OPENROUTER_MODEL:-meta-llama/llama-2-70b-chat:free}
```

Y en `.env.docker`:

```env
OPENROUTER_API_KEY=sk-or-v1-xxxxx
OPENROUTER_MODEL=meta-llama/llama-2-70b-chat:free
```

## Modelos Recomendados por Caso de Uso

### Para Empezar (Gratuitos)
```
meta-llama/llama-2-70b-chat:free
```

### Análisis de Datos
```
mistralai/mistral-7b-instruct:free     # Rápido y bueno
intel/neural-chat-7b:free              # Especializado en chat
```

### Modo ReAct (Mejor Razonamiento)
```
anthropic/claude-3-sonnet:beta         # Excelente (pagado)
openai/gpt-4                           # Mejor de todo (pagado)
```

### Producción (Alta Carga)
```
anthropic/claude-3-5-sonnet-20241022   # Balance precio/calidad
openai/gpt-4-turbo                     # Velocidad + calidad
```

## Troubleshooting

### Error: "OPENROUTER_API_KEY not found"

```bash
# Verificar que .env tiene la clave
grep OPENROUTER_API_KEY .env

# Verificar que config/services.php la lee
php artisan tinker
>>> config('services.openrouter.key')
```

### Error: "Model not available"

```bash
# Verificar modelo válido en OpenRouter
curl https://openrouter.ai/api/v1/models \
  -H "Authorization: Bearer sk-or-v1-xxxxx"
```

### Respuestas lentas

1. Cambiar a modelo más rápido:
```
OPENROUTER_MODEL=meta-llama/llama-2-70b-chat:free
```

2. Reducir max_tokens en controlador
3. Usar modo normal en lugar de ReAct

### Errores de autenticación

1. Verificar que API key es válida
2. Verificar que no hay espacios en blanco en `.env`
3. Limpiar cache de config: `php artisan config:clear`

## Siguiente Paso

Una vez configurado, consulta la documentación en `README.md` para ejemplos de uso detallados.

## Recursos Útiles

- [OpenRouter API Docs](https://openrouter.ai/docs/quick-start)
- [Lista de Modelos](https://openrouter.ai/docs/models)
- [Pricing](https://openrouter.ai/docs/pricing)
- [AgentPHP Docs](../../README.md)

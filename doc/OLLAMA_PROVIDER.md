# Ollama Provider

El `OllamaProvider` permite ejecutar modelos de lenguaje localmente sin necesidad de API keys usando [Ollama](https://ollama.ai/).

## Requisitos

1. **Instalar Ollama**: https://ollama.ai/download
2. **Descargar un modelo**:
   ```bash
   ollama pull llama3.1
   ```
3. **Iniciar el servidor**:
   ```bash
   ollama serve
   ```

## Uso Básico

### Con AgentBuilder

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOllama('llama3.1')  // modelo por defecto
    ->withSystemPrompt('Eres un asistente útil.')
    ->withMaxTokens(1000)
    ->withTemperature(0.7)
    ->build();

$response = $agent->chat('¿Cuál es la capital de España?');
echo $response->getContent();
```

### Con OllamaProvider directamente

```php
use AgentPHP\Providers\OllamaProvider;

$provider = OllamaProvider::create('llama3.1', 'http://localhost:11434');

// Verificar disponibilidad
if (!$provider->isAvailable()) {
    die('Ollama no está corriendo');
}

// Chat directo
$response = $provider->chat([
    ['role' => 'user', 'content' => 'Hola'],
]);
```

## Modelos Soportados

### Modelos Generales
| Modelo | Tamaño | Descripción |
|--------|--------|-------------|
| `llama3.1` | 8B | General purpose, buen balance |
| `llama3.1:70b` | 70B | Más capaz, requiere más RAM |
| `mistral` | 7B | Rápido y eficiente |
| `mixtral` | 8x7B | Mixture of Experts |

### Modelos Especializados
| Modelo | Uso |
|--------|-----|
| `codellama` | Generación de código |
| `llava` | Multimodal (visión) |
| `nomic-embed-text` | Embeddings |
| `sqlcoder` | SQL |

## Funcionalidades

### 1. Chat Conversacional

```php
$agent = AgentBuilder::create()
    ->withOllama('llama3.1')
    ->withConversationMemory()
    ->build();

$agent->chat('Me llamo Juan');
$response = $agent->chat('¿Cómo me llamo?');
// "Tu nombre es Juan"
```

### 2. Tool Calling (Function Calling)

Solo modelos compatibles: `llama3.1+`, `mistral`, `mixtral`

```php
use AgentPHP\Tools\AbstractTool;

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza cálculos matemáticos';

    public function __construct()
    {
        $this->parameters = [
            'type' => 'object',
            'properties' => [
                'expression' => [
                    'type' => 'string',
                    'description' => 'La expresión a calcular',
                ],
            ],
            'required' => ['expression'],
        ];
    }

    protected function handle(array $arguments): mixed
    {
        return eval("return {$arguments['expression']};");
    }
}

$agent = AgentBuilder::create()
    ->withOllama('llama3.1')
    ->withTool(new CalculatorTool())
    ->build();

$response = $agent->chat('¿Cuánto es 25 * 4?');
```

### 3. Embeddings

```php
$provider = OllamaProvider::create('nomic-embed-text');

$embedding = $provider->embeddings('Texto a embeder');
// Array de floats [0.123, -0.456, ...]

echo "Dimensiones: " . count($embedding);
```

### 4. Gestión de Modelos

```php
$provider = OllamaProvider::create();

// Listar modelos instalados
$models = $provider->listModels();
foreach ($models as $model) {
    echo $model['name'] . "\n";
}

// Información de un modelo
$info = $provider->showModel('llama3.1');

// Descargar un modelo
$provider->pullModel('mistral');
```

### 5. Verificar Disponibilidad

```php
$provider = OllamaProvider::create();

if ($provider->isAvailable()) {
    echo "Ollama está listo";
} else {
    echo "Inicia Ollama: ollama serve";
}
```

## Opciones de Configuración

### Parámetros de Chat

```php
$response = $agent->chat('Pregunta', [
    'temperature' => 0.7,      // Creatividad (0-2)
    'max_tokens' => 1000,      // Límite de tokens
    'top_p' => 0.9,            // Nucleus sampling
    'top_k' => 40,             // Top-k sampling
    'seed' => 42,              // Reproducibilidad
    'format' => 'json',        // Forzar respuesta JSON
    'keep_alive' => '5m',      // Mantener modelo en memoria
]);
```

### URL Base Personalizada

```php
// Servidor remoto
$agent = AgentBuilder::create()
    ->withOllama('llama3.1', 'http://192.168.1.100:11434')
    ->build();
```

## Integración Laravel

### Configuración

```php
// config/agent.php
'providers' => [
    'ollama' => [
        'model' => env('OLLAMA_MODEL', 'llama3.1'),
        'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
    ],
],
```

### .env

```env
AGENT_PROVIDER=ollama
OLLAMA_MODEL=llama3.1
OLLAMA_BASE_URL=http://localhost:11434
```

### Controller

```php
use AgentPHP\Core\AgentBuilder;

class ChatController extends Controller
{
    public function chat(Request $request)
    {
        $agent = AgentBuilder::create()
            ->withOllama(
                config('agent.providers.ollama.model'),
                config('agent.providers.ollama.base_url')
            )
            ->build();

        $response = $agent->chat($request->input('message'));

        return response()->json([
            'content' => $response->getContent(),
        ]);
    }
}
```

### Rutas API

```php
// routes/api.php
Route::prefix('ollama')->group(function () {
    Route::get('/status', [OllamaController::class, 'status']);
    Route::get('/models', [OllamaController::class, 'models']);
    Route::post('/chat', [OllamaController::class, 'chat']);
    Route::post('/embeddings', [OllamaController::class, 'embeddings']);
});
```

## Ejemplos

### Chat Simple

```php
// examples/legacy/basic/ollama-agent.php
$agent = AgentBuilder::create()
    ->withOllama('llama3.1')
    ->withSystemPrompt('Responde de forma concisa.')
    ->build();

$response = $agent->chat('¿Qué es PHP?');
echo $response->getContent();
```

### Con Herramientas

```php
// examples/legacy/basic/ollama-with-tools.php
$agent = AgentBuilder::create()
    ->withOllama('llama3.1')
    ->withTools([new WeatherTool(), new CalculatorTool()])
    ->build();
```

### Embeddings para Búsqueda Semántica

```php
// examples/legacy/basic/ollama-embeddings.php
$provider = OllamaProvider::create('nomic-embed-text');

$texts = ['Texto 1', 'Texto 2', 'Texto 3'];
$embeddings = array_map(fn($t) => $provider->embeddings($t), $texts);

// Calcular similitud coseno entre embeddings
```

## Solución de Problemas

### Ollama no está disponible

```
Error: Ollama is not running
```

**Solución**: Inicia Ollama
```bash
ollama serve
```

### Modelo no encontrado

```
Error: model 'llama3.1' not found
```

**Solución**: Descarga el modelo
```bash
ollama pull llama3.1
```

### Sin soporte para tools

Verifica que usas un modelo compatible:
```php
if (!$provider->supportsTools()) {
    echo "Este modelo no soporta tool calling";
}
```

### Memoria insuficiente

Modelos grandes requieren más RAM:
- 7B: ~8GB RAM
- 13B: ~16GB RAM
- 70B: ~48GB RAM

Usa modelos más pequeños o cuantizados:
```bash
ollama pull llama3.1:8b-q4_0  # Cuantizado 4-bit
```

## Comparación con APIs Cloud

| Aspecto | Ollama | OpenAI/Anthropic |
|---------|--------|------------------|
| Costo | Gratis | Por token |
| Privacidad | Local | Cloud |
| Latencia | Depende de hardware | ~200-500ms |
| Modelos | Open source | Propietarios |
| API Key | No requerida | Requerida |
| Offline | Sí | No |

## Recursos

- [Ollama Documentation](https://ollama.ai/docs)
- [Ollama Models Library](https://ollama.ai/library)
- [Ollama GitHub](https://github.com/ollama/ollama)

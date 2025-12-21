# AgentPHP SDK

[![CI](https://github.com/agentphp/sdk/actions/workflows/ci.yml/badge.svg)](https://github.com/agentphp/sdk/actions/workflows/ci.yml)
[![Ultima Version Estable](https://poser.pugx.org/agentphp/sdk/v/stable)](https://packagist.org/packages/agentphp/sdk)
[![Descargas Totales](https://poser.pugx.org/agentphp/sdk/downloads)](https://packagist.org/packages/agentphp/sdk)
[![Licencia](https://poser.pugx.org/agentphp/sdk/license)](https://packagist.org/packages/agentphp/sdk)
[![Version PHP](https://img.shields.io/packagist/php-v/agentphp/sdk)](https://packagist.org/packages/agentphp/sdk)

Un SDK completo para PHP para construir agentes conversacionales de IA con soporte para multiples proveedores LLM (OpenAI, Anthropic, Google), herramientas, streaming y flujos de trabajo con intervencion humana.

## Caracteristicas

- **Multiples Proveedores LLM**: OpenAI (GPT-4), Anthropic (Claude), Google (Gemini)
- **Sistema de Herramientas**: Define y ejecuta herramientas personalizadas con validacion automatica
- **Streaming**: Transmision de tokens en tiempo real para interfaces responsivas
- **Pipeline de Middleware**: Logging, reintentos, limitacion de tasa, cache
- **Gestion de Memoria**: Memoria de conversacion y ventana deslizante
- **Intervencion Humana**: Flujos de aprobacion para operaciones sensibles
- **Integracion con Frameworks**: Soporte para Laravel y Symfony

## Requisitos

- PHP 8.0 o superior
- Composer
- Cliente HTTP Guzzle

## Instalacion

```bash
composer require agentphp/sdk
```

## Inicio Rapido

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withSystemPrompt('Eres un asistente util.')
    ->build();

$response = $agent->chat('Hola, como estas?');
echo $response->getContent();
```

## Tabla de Contenidos

- [Uso Independiente (PHP Legacy)](#uso-independiente-php-legacy)
- [Integracion con Laravel](#integracion-con-laravel)
- [Integracion con Symfony](#integracion-con-symfony)
- [Proveedores](#proveedores)
- [Prompts del Sistema](#prompts-del-sistema)
- [Herramientas](#herramientas)
- [Streaming](#streaming)
- [Middleware](#middleware)
- [Intervencion Humana](#intervencion-humana)
- [Manejo de Errores](#manejo-de-errores)

---

## Uso Independiente (PHP Legacy)

### Chat Basico

```php
<?php

require 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;

// Crear un agente con OpenAI
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key-openai', 'gpt-4')
    ->withSystemPrompt('Eres un asistente util.')
    ->withName('MiAgente')
    ->build();

// Chat simple
$response = $agent->chat('Cual es la capital de Francia?');
echo $response->getContent(); // "La capital de Francia es Paris."

// Obtener informacion de uso
$usage = $response->getUsage();
echo "Tokens usados: " . $usage->getTotalTokens();
```

### Memoria de Conversacion

```php
use AgentPHP\Core\AgentBuilder;

// Con memoria de conversacion (por defecto)
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withConversationMemory()
    ->build();

// El agente recuerda mensajes anteriores
$agent->chat('Mi nombre es Juan');
$response = $agent->chat('Cual es mi nombre?');
echo $response->getContent(); // "Tu nombre es Juan."

// Con memoria de ventana deslizante (limita el tamaño del contexto)
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withSlidingWindowMemory(4000) // Maximo 4000 tokens
    ->build();
```

### Opciones de Configuracion

```php
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentConfig;

// Usando AgentBuilder (recomendado)
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key', 'gpt-4')
    ->withName('MiAsistente')
    ->withSystemPrompt('Eres un experto en programacion.')
    ->withTemperature(0.7)
    ->withMaxTokens(2000)
    ->withMaxIterations(10)
    ->withTimeout(30)
    ->withStreaming(false)
    ->build();

// Usando AgentConfig directamente
$config = AgentConfig::fromArray([
    'name' => 'MiAsistente',
    'system_prompt' => 'Eres un experto en programacion.',
    'temperature' => 0.7,
    'max_tokens' => 2000,
    'max_iterations' => 10,
    'timeout' => 30,
    'streaming' => false,
]);

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withConfig($config)
    ->build();
```

### Ejemplo Completo Independiente

```php
<?php

require 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

// Definir una herramienta personalizada
class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Obtiene el clima actual para una ubicacion';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('location', 'Nombre de la ciudad', required: true)
            ->build();
    }

    protected function handle(array $arguments)
    {
        $location = $arguments['location'];
        // Simular API del clima
        return [
            'temperature' => 22,
            'condition' => 'soleado'
        ];
    }
}

// Crear agente con herramientas y middleware
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->withSystemPrompt('Eres un asistente util con capacidades de clima.')
    ->withTool(new WeatherTool())
    ->withRetry(3, 1000, 2.0)
    ->withConversationMemory()
    ->build();

// Chat
$response = $agent->chat('Como esta el clima en Paris?');
echo $response->getContent();
```

---

## Integracion con Laravel

### Instalacion

```bash
composer require agentphp/sdk
```

El service provider se autodescubre. Para registro manual:

```php
// config/app.php
'providers' => [
    AgentPHP\Framework\Laravel\AgentServiceProvider::class,
],

'aliases' => [
    'Agent' => AgentPHP\Framework\Laravel\Facades\Agent::class,
],
```

### Publicar Configuracion

```bash
php artisan vendor:publish --tag=agent-config
```

### Configuracion

```php
// config/agent.php
return [
    'default' => env('AGENT_PROVIDER', 'openai'),

    'name' => env('AGENT_NAME', 'AgentPHP'),
    'system_prompt' => env('AGENT_SYSTEM_PROMPT', 'Eres un asistente util.'),

    'providers' => [
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_MODEL', 'gpt-4'),
            'timeout' => 30,
        ],
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ANTHROPIC_MODEL', 'claude-3-sonnet-20240229'),
        ],
        'google' => [
            'api_key' => env('GOOGLE_API_KEY'),
            'model' => env('GOOGLE_MODEL', 'gemini-pro'),
        ],
    ],

    'memory' => [
        'driver' => 'conversation', // o 'sliding_window'
        'max_tokens' => 4000,
    ],

    'middleware' => [
        'logging' => ['enabled' => true, 'level' => 'debug'],
        'retry' => ['enabled' => true, 'max_retries' => 3],
        'rate_limit' => ['enabled' => false, 'max_requests' => 60],
    ],

    'human_loop' => [
        'enabled' => false,
        'timeout' => 300,
    ],

    'tools' => [
        // \App\Tools\SearchTool::class,
    ],
];
```

### Variables de Entorno

```env
AGENT_PROVIDER=openai
AGENT_NAME=MiAgente
OPENAI_API_KEY=tu-api-key-openai
OPENAI_MODEL=gpt-4
```

### Usando el Facade

```php
use AgentPHP\Framework\Laravel\Facades\Agent;

// Chat simple
$response = Agent::chat('Hola!');
echo $response->getContent();

// Con streaming
$stream = Agent::chatStream('Cuentame una historia');
foreach ($stream->getChunks() as $chunk) {
    echo $chunk->getContent();
}

// Obtener historial de conversacion
$history = Agent::getHistory();

// Reiniciar conversacion
Agent::reset();
```

### Usando Inyeccion de Dependencias

```php
use AgentPHP\Core\Agent;

class ChatController extends Controller
{
    public function __construct(
        private Agent $agent
    ) {}

    public function chat(Request $request)
    {
        $response = $this->agent->chat($request->input('message'));

        return response()->json([
            'message' => $response->getContent(),
            'usage' => $response->getUsage()->toArray(),
        ]);
    }
}
```

### Usando AgentBuilder en Laravel

```php
use AgentPHP\Core\AgentBuilder;

class CustomAgentController extends Controller
{
    public function chat(Request $request)
    {
        // Crear una instancia de agente personalizada
        $agent = AgentBuilder::create()
            ->withOpenAI(config('agent.providers.openai.api_key'))
            ->withSystemPrompt('Eres un agente de servicio al cliente.')
            ->withTemperature(0.5)
            ->withTool(new SearchTool())
            ->withLogging(app('log'))
            ->build();

        return response()->json([
            'response' => $agent->chat($request->input('message'))->getContent(),
        ]);
    }
}
```

### Registrar Herramientas en Laravel

Puedes registrar herramientas directamente en la instancia del Agent:

```php
use AgentPHP\Core\Agent;

class ChatController extends Controller
{
    public function __construct(
        private Agent $agent
    ) {
        // Registrar herramientas directamente en el agente
        $this->agent->addTools([
            new \App\Tools\WeatherTool(),
            new \App\Tools\CalculatorTool(),
            new \App\Tools\SearchTool(),
        ]);
    }

    public function chat(Request $request)
    {
        $response = $this->agent->chat($request->input('message'));
        return response()->json(['message' => $response->getContent()]);
    }
}
```

O registrar una sola herramienta:

```php
$this->agent->addTool(new WeatherTool());
```

Alternativamente, puedes registrar herramientas globalmente en el ServiceProvider (menos recomendado):

```php
// En AppServiceProvider
use AgentPHP\Tools\ToolRegistry;

public function boot(ToolRegistry $registry)
{
    $registry->register(new \App\Tools\SearchTool());
}
```

### Respuesta Streaming en Laravel

```php
use AgentPHP\Core\Agent;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

public function stream(Request $request): StreamedResponse
{
    $message = $request->input('message');

    return new StreamedResponse(function () use ($message) {
        $agent = app(Agent::class);
        $stream = $agent->chatStream($message);

        foreach ($stream->getChunks() as $chunk) {
            if ($chunk->hasContent()) {
                echo "data: " . json_encode(['content' => $chunk->getContent()]) . "\n\n";
                ob_flush();
                flush();
            }

            if ($chunk->isDone()) {
                break;
            }
        }

        echo "data: [DONE]\n\n";
        ob_flush();
        flush();
    }, 200, [
        'Content-Type' => 'text/event-stream',
        'Cache-Control' => 'no-cache',
        'Connection' => 'keep-alive',
        'X-Accel-Buffering' => 'no',
    ]);
}
```

---

## Integracion con Symfony

### Instalacion

```bash
composer require agentphp/sdk
```

### Habilitar el Bundle

```php
// config/bundles.php
return [
    // ...
    AgentPHP\Framework\Symfony\AgentBundle::class => ['all' => true],
];
```

### Configuracion

```yaml
# config/packages/agent.yaml
agent:
    provider: openai
    name: MiAgente
    system_prompt: 'Eres un asistente util.'

    providers:
        openai:
            api_key: '%env(OPENAI_API_KEY)%'
            model: gpt-4
            timeout: 30
        anthropic:
            api_key: '%env(ANTHROPIC_API_KEY)%'
            model: claude-3-sonnet-20240229
        google:
            api_key: '%env(GOOGLE_API_KEY)%'
            model: gemini-pro

    memory:
        driver: conversation  # o sliding_window
        max_tokens: 4000

    max_iterations: 10
    temperature: 0.7
    max_tokens: ~  # null para defecto del proveedor
    timeout: 30
    streaming: false

    human_loop:
        enabled: false
        timeout: 300
        auto_approve: false

    middleware:
        logging:
            enabled: true
            level: debug
        retry:
            enabled: true
            max_retries: 3
            delay: 1000
            multiplier: 2.0
        rate_limit:
            enabled: false
            max_requests: 60
            window: 60
        cache:
            enabled: false
            ttl: 3600

    tools: []
```

### Variables de Entorno

```env
OPENAI_API_KEY=tu-api-key-openai
ANTHROPIC_API_KEY=tu-api-key-anthropic
```

### Usar en Controladores

```php
use AgentPHP\Core\Agent;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class ChatController extends AbstractController
{
    public function __construct(
        private Agent $agent
    ) {}

    public function chat(Request $request): JsonResponse
    {
        $message = $request->request->get('message');
        $response = $this->agent->chat($message);

        return $this->json([
            'message' => $response->getContent(),
            'usage' => $response->getUsage()->toArray(),
        ]);
    }
}
```

### Respuesta Streaming en Symfony

```php
use AgentPHP\Core\Agent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

public function stream(Request $request): StreamedResponse
{
    $message = $request->request->get('message');

    return new StreamedResponse(function () use ($message) {
        $stream = $this->agent->chatStream($message);

        foreach ($stream->getChunks() as $chunk) {
            if ($chunk->hasContent()) {
                echo "data: " . json_encode(['content' => $chunk->getContent()]) . "\n\n";
                ob_flush();
                flush();
            }

            if ($chunk->isDone()) {
                break;
            }
        }

        echo "data: [DONE]\n\n";
        ob_flush();
        flush();
    }, 200, [
        'Content-Type' => 'text/event-stream',
        'Cache-Control' => 'no-cache',
        'Connection' => 'keep-alive',
        'X-Accel-Buffering' => 'no',
    ]);
}
```

### Usar AgentBuilder en Symfony

```php
use AgentPHP\Core\AgentBuilder;

class CustomAgentService
{
    public function createSpecializedAgent(): Agent
    {
        return AgentBuilder::create()
            ->withAnthropic($_ENV['ANTHROPIC_API_KEY'], 'claude-3-opus-20240229')
            ->withSystemPrompt('Eres un programador experto.')
            ->withTemperature(0.3)
            ->withMaxTokens(4000)
            ->build();
    }
}
```

### Registrar Herramientas como Servicios

```yaml
# config/services.yaml
services:
    App\Tools\SearchTool:
        tags: ['agent.tool']

    App\Tools\CalculatorTool:
        tags: ['agent.tool']
```

---

## Proveedores

### OpenAI

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI(
        apiKey: 'tu-api-key',
        model: 'gpt-4',              // o gpt-4-turbo, gpt-3.5-turbo
        baseUrl: null,               // URL base personalizada (opcional)
        organization: null           // ID de organizacion (opcional)
    )
    ->build();

// O con ProviderConfig
use AgentPHP\Providers\OpenAIProvider;
use AgentPHP\Providers\ProviderConfig;

$config = new ProviderConfig([
    'api_key' => 'tu-api-key',
    'model' => 'gpt-4-turbo',
    'base_url' => 'https://api.openai.com/v1',
    'organization' => 'org-xxx',
    'timeout' => 30,
]);

$provider = new OpenAIProvider($config);
$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();
```

### Anthropic (Claude)

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withAnthropic(
        apiKey: 'tu-api-key',
        model: 'claude-3-opus-20240229'  // o claude-3-sonnet, claude-3-haiku
    )
    ->build();

// Modelos disponibles:
// - claude-3-opus-20240229 (mas capaz)
// - claude-3-sonnet-20240229 (equilibrado)
// - claude-3-haiku-20240307 (mas rapido)
```

### Google (Gemini)

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withGoogle(
        apiKey: 'tu-api-key',
        model: 'gemini-pro'  // o gemini-pro-vision
    )
    ->build();
```

### Proveedor Personalizado

```php
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\ChatResponse;

class MiProveedorPersonalizado implements ProviderInterface
{
    public function getName(): string
    {
        return 'custom';
    }

    public function chat(array $messages, array $options = []): ChatResponse
    {
        // Tu implementacion
    }

    public function chatStream(array $messages, callable $callback, array $options = []): ChatResponse
    {
        // Tu implementacion de streaming
    }

    // ... otros metodos de la interfaz
}

$agent = AgentBuilder::create()
    ->withCustomProvider(new MiProveedorPersonalizado())
    ->build();
```

### Factory de Proveedores

```php
use AgentPHP\Providers\ProviderFactory;

// Crear proveedor por nombre
$provider = ProviderFactory::create('openai', [
    'api_key' => 'tu-key',
    'model' => 'gpt-4',
]);

$provider = ProviderFactory::create('anthropic', [
    'api_key' => 'tu-key',
    'model' => 'claude-3-sonnet-20240229',
]);
```

---

## Prompts del Sistema

Los prompts del sistema definen el comportamiento y personalidad de tu agente.

### Prompt del Sistema Basico

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withSystemPrompt('Eres un asistente util que habla formalmente.')
    ->build();
```

### Prompt del Sistema Detallado

```php
$systemPrompt = <<<PROMPT
Eres un agente experto de servicio al cliente para TechCorp.

Tus responsabilidades:
- Responder preguntas sobre nuestros productos
- Ayudar a solucionar problemas tecnicos
- Procesar solicitudes de reembolso cuando sea apropiado

Directrices:
- Siempre se educado y profesional
- Si no sabes algo, dilo
- Nunca compartas informacion confidencial
- Escala a un agente humano para problemas complejos

Productos disponibles:
- TechWidget Pro (\$99)
- TechGadget Plus (\$149)
- TechService Premium (suscripcion mensual)
PROMPT;

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withSystemPrompt($systemPrompt)
    ->build();
```

### Prompts del Sistema Dinamicos

```php
$nombreUsuario = 'Juan';
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withSystemPrompt("Estas ayudando al usuario: {$nombreUsuario}")
    ->build();

// O actualizar en tiempo de ejecucion
$agent->setSystemPrompt("Nuevo contexto: El usuario es un miembro premium.");
```

### Soporte Multi-Idioma

```php
$idiomaUsuario = 'es';
$systemPrompt = match($idiomaUsuario) {
    'es' => 'Eres un asistente util. Responde siempre en espanol.',
    'fr' => 'Vous etes un assistant utile. Repondez toujours en francais.',
    default => 'You are a helpful assistant. Always respond in English.',
};

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withSystemPrompt($systemPrompt)
    ->build();
```

### Prompts del Sistema Basados en Rol

```php
function getSystemPromptForRole(string $role): string
{
    return match($role) {
        'developer' => 'Eres un desarrollador de software senior. Proporciona ejemplos de codigo y explicaciones tecnicas.',
        'teacher' => 'Eres un profesor paciente. Explica conceptos de forma simple y usa analogias.',
        'analyst' => 'Eres un analista de datos. Enfocate en hechos, estadisticas e insights basados en datos.',
        default => 'Eres un asistente util.',
    };
}

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withSystemPrompt(getSystemPromptForRole('developer'))
    ->build();
```

---

## Herramientas

Las herramientas permiten a tu agente realizar acciones y acceder a datos externos.

### Crear una Herramienta

Extiende `AbstractTool` e implementa el metodo `handle()`:

```php
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Obtiene el clima actual para una ubicacion';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('location', 'La ciudad y pais', required: true)
            ->addEnum('unit', 'Unidad de temperatura', ['celsius', 'fahrenheit'], required: false)
            ->build();
    }

    /**
     * Maneja la ejecucion de la herramienta.
     *
     * @param array $arguments Los argumentos validados del LLM
     * @return mixed El resultado (sera envuelto en ToolResult automaticamente)
     */
    protected function handle(array $arguments)
    {
        $location = $arguments['location'];
        $unit = $arguments['unit'] ?? 'celsius';

        // Llamar API del clima
        $weather = $this->fetchWeather($location, $unit);

        return [
            'temperature' => $weather['temp'],
            'condition' => $weather['condition'],
            'humidity' => $weather['humidity'],
        ];
    }

    private function fetchWeather(string $location, string $unit): array
    {
        // Tu implementacion de API
        return [
            'temp' => 22,
            'condition' => 'soleado',
            'humidity' => 45,
        ];
    }
}
```

La clase base `AbstractTool`:
- Proporciona `execute(array $arguments): ToolResult` que envuelve el resultado de tu `handle()`
- Convierte automaticamente tu valor de retorno a `ToolResult::success()`
- Captura excepciones y las convierte a `ToolResult::failure()`
- Establece `requiresApproval()` a `false` por defecto (sobrescribe si es necesario)

### Registrar Herramientas

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withTool(new WeatherTool())
    ->withTool(new SearchTool())
    ->withTool(new CalculatorTool())
    ->build();

// O registrar multiples a la vez
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withTools([
        new WeatherTool(),
        new SearchTool(),
        new CalculatorTool(),
    ])
    ->build();
```

### Constructor de Schema de Herramientas

```php
use AgentPHP\Tools\ToolSchemaBuilder;

$schema = ToolSchemaBuilder::create()
    // String con validacion
    ->addString('email', 'Direccion de correo del usuario', required: true)

    // Enum (seleccionar de opciones)
    ->addEnum('priority', 'Prioridad de la tarea', ['low', 'medium', 'high'])

    // Entero con rango
    ->addInteger('age', 'Edad del usuario', required: true)

    // Numero (float)
    ->addNumber('price', 'Precio del producto')

    // Booleano
    ->addBoolean('active', 'Esta activo')

    // Array de strings
    ->addArray('tags', 'Lista de etiquetas', itemType: 'string')

    // Objeto anidado
    ->addObject('address', 'Direccion de envio', [
        'street' => ['type' => 'string', 'description' => 'Direccion de calle'],
        'city' => ['type' => 'string', 'description' => 'Ciudad'],
        'zip' => ['type' => 'string', 'description' => 'Codigo postal'],
    ])

    ->build();
```

### Herramienta que Requiere Aprobacion

Para operaciones sensibles, establece `$requiresApproval = true`:

```php
class DeleteUserTool extends AbstractTool
{
    protected string $name = 'delete_user';
    protected string $description = 'Elimina permanentemente una cuenta de usuario';
    protected bool $requiresApproval = true; // Requiere aprobacion humana

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('user_id', 'El ID del usuario a eliminar', required: true)
            ->addString('reason', 'Razon de la eliminacion', required: true)
            ->build();
    }

    protected function handle(array $arguments)
    {
        $userId = $arguments['user_id'];

        // Logica de eliminacion de usuario
        $this->userService->delete($userId);

        return [
            'deleted' => true,
            'user_id' => $userId,
        ];
    }
}
```

### Usar Herramientas con el Agente

```php
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withSystemPrompt('Puedes ayudar a los usuarios a consultar el clima.')
    ->withTool(new WeatherTool())
    ->build();

// El agente usara automaticamente la herramienta cuando sea apropiado
$response = $agent->chat('Como esta el clima en Paris?');
echo $response->getContent();
// "El clima actual en Paris es 22C y soleado con 45% de humedad."

// Verificar si se usaron herramientas
if ($response->hasToolCalls()) {
    foreach ($response->getToolCalls() as $call) {
        echo "Herramienta usada: " . $call->getName();
    }
}
```

### Registro de Herramientas

```php
use AgentPHP\Tools\ToolRegistry;

$registry = new ToolRegistry();

// Registrar herramientas
$registry->register(new WeatherTool());
$registry->register(new SearchTool());

// Verificar si existe una herramienta
if ($registry->has('get_weather')) {
    $tool = $registry->get('get_weather');
}

// Obtener todos los nombres de herramientas
$names = $registry->names(); // ['get_weather', 'search']

// Obtener herramientas que requieren aprobacion
$sensitiveTools = $registry->getRequiringApproval();

// Filtrar herramientas
$readOnlyTools = $registry->filter(fn($tool) => !$tool->requiresApproval());
```

### Ejecucion Manual de Herramientas

```php
use AgentPHP\Tools\ToolExecutor;

$executor = new ToolExecutor($registry);

// Ejecutar una herramienta especifica
$result = $executor->executeByName('get_weather', [
    'location' => 'Tokyo',
    'unit' => 'celsius',
]);

if ($result->isSuccess()) {
    echo $result->getResultAsString();
} else {
    echo "Error: " . $result->getError();
}
```

---

## Streaming

El streaming te permite recibir tokens en tiempo real a medida que se generan. Todos los proveedores (OpenAI, Anthropic, Google) soportan streaming.

### Como Funciona el Streaming

Cuando llamas a `$agent->chatStream()`, devuelve un objeto `StreamInterface`. Este objeto proporciona metodos para iterar sobre fragmentos de texto a medida que llegan del proveedor LLM, en lugar de esperar la respuesta completa.

### PHP Legacy - Streaming en Terminal/CLI

Ejemplo completo para ejecutar en terminal:

```php
<?php
// Archivo: cli_stream.php

require 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;

// Crear agente
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->withSystemPrompt('Eres un asistente util.')
    ->build();

echo "Asistente: ";

// Obtener el stream
$stream = $agent->chatStream('Cuentame una historia corta sobre un robot');

// Procesar cada fragmento a medida que llega
foreach ($stream->getChunks() as $chunk) {
    // Verificar si el fragmento tiene contenido de texto
    if ($chunk->hasContent()) {
        echo $chunk->getContent();

        // Forzar que la salida se muestre inmediatamente
        if (function_exists('ob_flush')) {
            @ob_flush();
        }
        flush();
    }
}

echo "\n\n--- Stream completo ---\n";
```

Ejecutarlo:
```bash
php cli_stream.php
```

### PHP Legacy - Streaming SSE para Navegador Web

Ejemplo completo para streaming a un navegador web usando Server-Sent Events (SSE):

**Backend (stream.php):**

```php
<?php
// Archivo: stream.php

require 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;

// Deshabilitar buffering de salida
if (ob_get_level()) {
    ob_end_clean();
}

// Establecer headers SSE
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no'); // Requerido para nginx

// Obtener mensaje de la solicitud
$message = $_GET['message'] ?? $_POST['message'] ?? 'Hola';

// Crear agente
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->withSystemPrompt('Eres un asistente util.')
    ->build();

try {
    $stream = $agent->chatStream($message);

    foreach ($stream->getChunks() as $chunk) {
        if ($chunk->hasContent()) {
            // Enviar datos SSE
            echo "data: " . json_encode([
                'type' => 'content',
                'content' => $chunk->getContent()
            ]) . "\n\n";

            flush();
        }

        // Verificar errores
        if ($chunk->isError()) {
            echo "data: " . json_encode([
                'type' => 'error',
                'message' => $chunk->getContent()
            ]) . "\n\n";
            flush();
            break;
        }
    }

    // Enviar senal de completado
    echo "data: " . json_encode(['type' => 'done']) . "\n\n";
    flush();

} catch (\Exception $e) {
    echo "data: " . json_encode([
        'type' => 'error',
        'message' => $e->getMessage()
    ]) . "\n\n";
    flush();
}
```

**Frontend (index.html):**

```html
<!DOCTYPE html>
<html>
<head>
    <title>Chat con Streaming</title>
    <style>
        #chat { max-width: 600px; margin: 20px auto; }
        #response {
            min-height: 200px;
            border: 1px solid #ccc;
            padding: 15px;
            white-space: pre-wrap;
            font-family: sans-serif;
        }
        #message { width: 80%; padding: 10px; }
        button { padding: 10px 20px; }
    </style>
</head>
<body>
    <div id="chat">
        <h2>Chat con IA</h2>
        <input type="text" id="message" placeholder="Escribe tu mensaje...">
        <button onclick="sendMessage()">Enviar</button>
        <h3>Respuesta:</h3>
        <div id="response"></div>
    </div>

    <script>
    let eventSource = null;

    function sendMessage() {
        const message = document.getElementById('message').value;
        const responseDiv = document.getElementById('response');

        // Limpiar respuesta anterior
        responseDiv.textContent = '';

        // Cerrar conexion existente
        if (eventSource) {
            eventSource.close();
        }

        // Crear nueva conexion SSE
        eventSource = new EventSource('stream.php?message=' + encodeURIComponent(message));

        eventSource.onmessage = function(event) {
            const data = JSON.parse(event.data);

            if (data.type === 'content') {
                responseDiv.textContent += data.content;
            } else if (data.type === 'done') {
                eventSource.close();
                console.log('Stream completo');
            } else if (data.type === 'error') {
                responseDiv.textContent += '\n\nError: ' + data.message;
                eventSource.close();
            }
        };

        eventSource.onerror = function() {
            eventSource.close();
            console.log('Conexion cerrada');
        };
    }
    </script>
</body>
</html>
```

### Metodos de StreamChunk

Cada fragmento en el stream proporciona estos metodos:

```php
foreach ($stream->getChunks() as $chunk) {
    // Obtener contenido de texto
    $text = $chunk->getContent();
    $text = $chunk->getText();  // Alias

    // Verificar que tipo de fragmento es este
    $chunk->hasContent();       // Tiene contenido de texto?
    $chunk->isContent();        // Es un fragmento de contenido?
    $chunk->isDone();           // Es el fragmento final?
    $chunk->isError();          // Es un fragmento de error?
    $chunk->isFinal();          // Esta done, stop, o error?

    // Para llamadas a herramientas durante el streaming
    $chunk->hasToolCall();      // Tiene llamada a herramienta completa?
    $chunk->hasToolCallDelta(); // Tiene datos parciales de llamada a herramienta?
    $chunk->getToolCall();      // Obtener objeto ToolCall
    $chunk->getToolCallDelta(); // Obtener array de llamada a herramienta parcial

    // Metadatos
    $chunk->getType();          // 'content', 'tool_call', 'done', 'error', etc.
    $chunk->getIndex();         // Numero de indice del fragmento
    $chunk->getFinishReason();  // 'stop', 'length', 'tool_calls', etc.
    $chunk->getModel();         // Nombre del modelo (usualmente en primer/ultimo fragmento)
    $chunk->getUsage();         // Estadisticas de uso (usualmente en ultimo fragmento)
}
```

### Obtener la Respuesta Completa Despues del Streaming

```php
$stream = $agent->chatStream('Cuentame sobre PHP');
$fullText = '';

// Recolectar todos los fragmentos
foreach ($stream->getChunks() as $chunk) {
    if ($chunk->hasContent()) {
        $content = $chunk->getContent();
        echo $content;  // Stream a la salida
        $fullText .= $content;  // Recolectar para despues
    }
}

// Despues del streaming, tienes el texto completo
echo "\n\nLongitud de respuesta completa: " . strlen($fullText) . " caracteres\n";
```

### Streaming con Diferentes Proveedores

Todos los proveedores usan la misma interfaz de streaming:

```php
// OpenAI
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->build();

// Anthropic
$agent = AgentBuilder::create()
    ->withAnthropic(getenv('ANTHROPIC_API_KEY'), 'claude-3-sonnet-20240229')
    ->build();

// Google
$agent = AgentBuilder::create()
    ->withGoogle(getenv('GOOGLE_API_KEY'), 'gemini-pro')
    ->build();

// El mismo codigo de streaming funciona para todos los proveedores
$stream = $agent->chatStream('Hola!');
foreach ($stream->getChunks() as $chunk) {
    echo $chunk->getContent();
}
```

### Manejo de Errores en Streams

```php
try {
    $stream = $agent->chatStream('Cuentame una historia');

    foreach ($stream->getChunks() as $chunk) {
        if ($chunk->isError()) {
            throw new \Exception('Error de stream: ' . $chunk->getContent());
        }

        echo $chunk->getContent();
    }
} catch (\AgentPHP\Exceptions\ProviderException $e) {
    echo "Error del proveedor: " . $e->getMessage();
} catch (\AgentPHP\Exceptions\RateLimitException $e) {
    echo "Limite de tasa alcanzado. Reintentar despues de: " . $e->getRetryAfter() . " segundos";
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage();
}
```

### Configuracion de Nginx para SSE

Si usas nginx, agrega esto a tu bloque de location:

```nginx
location /stream.php {
    proxy_buffering off;
    proxy_cache off;
    proxy_read_timeout 3600s;

    # Si usas FastCGI
    fastcgi_buffering off;
    fastcgi_keep_conn on;
}
```

### Configuracion de Apache para SSE

Para Apache con mod_php, el streaming deberia funcionar automaticamente. Si usas PHP-FPM:

```apache
<Location /stream.php>
    SetEnv no-gzip 1
    SetEnv proxy-nokeepalive 1
</Location>
```

---

## Middleware

El middleware te permite interceptar y modificar solicitudes/respuestas.

### Middleware Incorporado

#### Middleware de Logging

```php
use AgentPHP\Core\AgentBuilder;
use Psr\Log\LoggerInterface;

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withLogging($logger, 'info')  // Logger PSR-3
    ->build();

// O con Laravel
$agent = AgentBuilder::create()
    ->withOpenAI(config('agent.providers.openai.api_key'))
    ->withLogging(app('log'), 'debug')
    ->build();
```

#### Middleware de Reintentos

```php
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withRetry(
        maxRetries: 3,        // Numero de intentos de reintento
        delay: 1000,          // Delay inicial en milisegundos
        multiplier: 2.0       // Multiplicador de backoff exponencial
    )
    ->build();
```

#### Middleware de Limite de Tasa

```php
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withRateLimit(
        maxRequests: 60,      // Solicitudes maximas
        window: 60            // Ventana de tiempo en segundos
    )
    ->build();
```

#### Middleware de Timeout

```php
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withTimeout(30)  // Timeout de 30 segundos
    ->build();
```

### Combinar Middleware

```php
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withLogging($logger)
    ->withRetry(3, 1000, 2.0)
    ->withRateLimit(60, 60)
    ->withTimeout(30)
    ->build();
```

### Middleware Personalizado

```php
use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\ChatRequest;
use AgentPHP\Core\ChatResponse;

class MetricsMiddleware implements MiddlewareInterface
{
    public function __construct(
        private MetricsService $metrics
    ) {}

    public function process(ChatRequest $request, callable $next): ChatResponse
    {
        $startTime = microtime(true);

        try {
            // Llamar al siguiente middleware/handler
            $response = $next($request);

            // Registrar metricas de exito
            $duration = microtime(true) - $startTime;
            $this->metrics->record('chat.success', $duration);
            $this->metrics->increment('chat.tokens', $response->getUsage()->getTotalTokens());

            return $response;

        } catch (\Exception $e) {
            // Registrar metricas de error
            $this->metrics->increment('chat.errors');
            throw $e;
        }
    }
}

// Usar el middleware
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withMiddleware(new MetricsMiddleware($metricsService))
    ->build();
```

### Middleware de Autenticacion

```php
class AuthenticationMiddleware implements MiddlewareInterface
{
    public function process(ChatRequest $request, callable $next): ChatResponse
    {
        // Verificar si el usuario esta autenticado
        if (!$this->auth->check()) {
            throw new UnauthorizedException('El usuario debe estar autenticado');
        }

        // Verificar limites de tasa para el usuario
        $userId = $this->auth->id();
        if ($this->rateLimiter->tooManyAttempts($userId, 100)) {
            throw new RateLimitException('Demasiadas solicitudes');
        }

        $this->rateLimiter->hit($userId);

        return $next($request);
    }
}
```

### Middleware de Filtro de Contenido

```php
class ContentFilterMiddleware implements MiddlewareInterface
{
    private array $blockedWords = ['spam', 'inapropiado'];

    public function process(ChatRequest $request, callable $next): ChatResponse
    {
        // Filtrar entrada
        $messages = $request->getMessages();
        foreach ($messages as $message) {
            if ($this->containsBlockedContent($message['content'] ?? '')) {
                throw new ContentPolicyException('El mensaje contiene contenido bloqueado');
            }
        }

        $response = $next($request);

        // Filtrar salida
        $content = $response->getContent();
        if ($this->containsBlockedContent($content)) {
            throw new ContentPolicyException('La respuesta contiene contenido bloqueado');
        }

        return $response;
    }

    private function containsBlockedContent(string $text): bool
    {
        foreach ($this->blockedWords as $word) {
            if (stripos($text, $word) !== false) {
                return true;
            }
        }
        return false;
    }
}
```

---

## Intervencion Humana

Habilita flujos de aprobacion para operaciones sensibles.

### Configuracion Basica

```php
use AgentPHP\Core\AgentBuilder;
use AgentPHP\HumanLoop\ApprovalHandler;

$approvalHandler = ApprovalHandler::create();

$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withHumanApproval($approvalHandler)
    ->withTool(new DeleteUserTool())  // requiresApproval() retorna true
    ->build();
```

### Handler de Aprobacion Personalizado

```php
use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Tools\ToolCall;

class SlackApprovalHandler implements HumanLoopInterface
{
    public function requestApproval(ToolCall $call): bool
    {
        // Enviar notificacion de Slack
        $this->slack->send([
            'channel' => '#aprobaciones',
            'text' => "Aprobacion necesaria para: {$call->getName()}",
            'data' => $call->getArguments(),
        ]);

        // Esperar respuesta (implementa tu logica)
        return $this->waitForApproval($call->getId());
    }

    public function onApproved(ToolCall $call): void
    {
        $this->slack->send([
            'channel' => '#aprobaciones',
            'text' => "Aprobado: {$call->getName()}",
        ]);
    }

    public function onDenied(ToolCall $call, string $reason): void
    {
        $this->slack->send([
            'channel' => '#aprobaciones',
            'text' => "Denegado: {$call->getName()} - {$reason}",
        ]);
    }
}
```

### Auto-Aprobacion para Desarrollo

```php
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->withAutoApproval()  // Omitir aprobacion en desarrollo
    ->build();

// O omitir aprobacion para herramientas especificas
$agent = AgentBuilder::create()
    ->withOpenAI('tu-api-key')
    ->skipApproval()  // Omitir todas las aprobaciones
    ->build();
```

---

## Manejo de Errores

```php
use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Exceptions\RateLimitException;
use AgentPHP\Exceptions\TimeoutException;
use AgentPHP\Exceptions\ToolException;
use AgentPHP\Exceptions\ValidationException;

try {
    $response = $agent->chat('Hola');
} catch (RateLimitException $e) {
    // Manejar limite de tasa
    $retryAfter = $e->getRetryAfter();
    sleep($retryAfter);

} catch (TimeoutException $e) {
    // Manejar timeout
    echo "La solicitud expiro despues de {$e->getTimeout()} segundos";

} catch (ToolException $e) {
    // Manejar errores de herramientas
    echo "La herramienta '{$e->getToolName()}' fallo: {$e->getMessage()}";

} catch (ValidationException $e) {
    // Manejar errores de validacion
    foreach ($e->getErrors() as $field => $error) {
        echo "{$field}: {$error}";
    }

} catch (ProviderException $e) {
    // Manejar errores especificos del proveedor
    echo "Error del proveedor: {$e->getMessage()}";

} catch (AgentException $e) {
    // Manejar todos los otros errores del agente
    echo "Error del agente: {$e->getMessage()}";
}
```

---

## Desarrollo

### Configuracion

```bash
# Clonar el repositorio
git clone https://github.com/agentphp/sdk.git
cd sdk

# Instalar dependencias
composer install

# Ejecutar tests
composer test

# Verificar estilo de codigo
composer cs:check

# Ejecutar analisis estatico
composer analyse
```

### Testing

```bash
# Ejecutar todos los tests
composer test

# Ejecutar solo tests unitarios
composer test:unit

# Ejecutar solo tests de integracion
composer test:integration

# Ejecutar tests con cobertura
composer test:coverage
```

## Contribuir

Las contribuciones son bienvenidas! Por favor lee nuestra [Guia de Contribucion](CONTRIBUTING.md) para mas detalles.

## Licencia

La Licencia MIT. Por favor consulta el [Archivo de Licencia](LICENSE) para mas informacion.

## Seguridad

Si descubres cualquier problema relacionado con seguridad, por favor envia un correo a security@agentphp.dev en lugar de usar el issue tracker.

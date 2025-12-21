# Core - Documentación de API

El namespace `AgentPHP\Core` contiene los componentes principales del SDK para crear y gestionar agentes conversacionales de IA.

## Índice

- [Agent](#agent)
- [AgentBuilder](#agentbuilder)
- [AgentConfig](#agentconfig)
- [Message](#message)
- [Response](#response)
- [Usage](#usage)
- [ReActLoop](#reactloop)
- [ReActStep](#reactstep)

---

## Agent

`AgentPHP\Core\Agent`

La clase principal que orquesta las conversaciones con LLMs. Gestiona el ciclo de vida completo de una conversación, incluyendo memoria, herramientas y middleware.

### Propiedades

| Propiedad | Tipo | Descripción |
|-----------|------|-------------|
| `$provider` | `ProviderInterface` | Proveedor LLM (OpenAI, Anthropic, Google) |
| `$memory` | `MemoryInterface` | Backend de memoria para la conversación |
| `$tools` | `ToolRegistry` | Registro de herramientas disponibles |
| `$config` | `AgentConfig` | Configuración del agente |
| `$middleware` | `array` | Pipeline de middleware |
| `$humanLoop` | `HumanLoopInterface\|null` | Handler de aprobación humana |
| `$reactLoop` | `ReActLoop\|null` | Handler del bucle ReAct |

### Constructor

```php
public function __construct(
    ProviderInterface $provider,
    AgentConfig $config,
    ?MemoryInterface $memory = null,
    ?ToolRegistry $tools = null,
    ?HumanLoopInterface $humanLoop = null
)
```

**Parámetros:**
- `$provider` - Instancia del proveedor LLM
- `$config` - Configuración del agente
- `$memory` - Backend de memoria (por defecto: `ConversationMemory`)
- `$tools` - Registro de herramientas (por defecto: nuevo `ToolRegistry`)
- `$humanLoop` - Handler de aprobación humana (opcional)

### Métodos Principales

#### chat()

Envía un mensaje y obtiene una respuesta.

```php
public function chat(string $input, array $options = []): Response
```

**Parámetros:**
- `$input` - El mensaje del usuario
- `$options` - Opciones adicionales para la solicitud
  - `temperature` (float) - Creatividad de la respuesta (0.0-2.0)
  - `max_tokens` (int) - Máximo de tokens en la respuesta
  - `stop` (array) - Secuencias de parada

**Retorna:** Objeto `Response` con la respuesta del LLM

**Ejemplo:**
```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->build();

$response = $agent->chat('Hola, ¿cómo estás?');
echo $response->getContent();
```

#### chatStream()

Envía un mensaje y obtiene una respuesta en streaming.

```php
public function chatStream(string $input, array $options = []): StreamInterface
```

**Parámetros:**
- `$input` - El mensaje del usuario
- `$options` - Opciones adicionales

**Retorna:** Objeto `StreamInterface` para iterar sobre los chunks

**Ejemplo:**
```php
$stream = $agent->chatStream('Cuéntame una historia');

foreach ($stream->getChunks() as $chunk) {
    if ($chunk->hasContent()) {
        echo $chunk->getContent();
        flush();
    }
}
```

#### addTool()

Registra una herramienta en el agente.

```php
public function addTool(ToolInterface $tool): self
```

**Ejemplo:**
```php
$agent->addTool(new WeatherTool());
$agent->addTool(new CalculatorTool());
```

#### addTools()

Registra múltiples herramientas.

```php
public function addTools(array $tools): self
```

**Ejemplo:**
```php
$agent->addTools([
    new WeatherTool(),
    new SearchTool(),
    new CalculatorTool(),
]);
```

#### setSystemPrompt()

Establece o actualiza el prompt del sistema.

```php
public function setSystemPrompt(string $prompt): self
```

**Ejemplo:**
```php
$agent->setSystemPrompt('Eres un experto en programación PHP.');
```

#### getHistory()

Obtiene el historial de la conversación.

```php
public function getHistory(): array
```

**Retorna:** Array de objetos `Message`

#### reset()

Reinicia la memoria de la conversación.

```php
public function reset(): self
```

#### getReActSteps()

Obtiene los pasos de razonamiento del último chat (solo en modo ReAct).

```php
public function getReActSteps(): array
```

**Retorna:** Array de objetos `ReActStep`

### Callbacks

#### onThought()

Callback para pasos de pensamiento en modo ReAct.

```php
public function onThought(callable $callback): self
```

**Callback:** `function(int $step, ?string $thought): void`

#### onAction()

Callback cuando el agente decide usar herramientas.

```php
public function onAction(callable $callback): self
```

**Callback:** `function(int $step, Response $response): void`

#### onObservation()

Callback cuando se reciben resultados de herramientas.

```php
public function onObservation(callable $callback): self
```

**Callback:** `function(int $step, array $results): void`

#### onFinal()

Callback cuando el agente produce la respuesta final.

```php
public function onFinal(callable $callback): self
```

**Callback:** `function(ReActStep $step): void`

### Ejemplo Completo

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

class MiHerramienta extends AbstractTool
{
    protected string $name = 'mi_herramienta';
    protected string $description = 'Hace algo útil';

    protected function handle(array $arguments): mixed
    {
        return ['resultado' => 'éxito'];
    }
}

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->withSystemPrompt('Eres un asistente útil.')
    ->withTool(new MiHerramienta())
    ->withConversationMemory()
    ->withRetry(3)
    ->build();

// Chat normal
$response = $agent->chat('Hola');
echo $response->getContent();

// Con streaming
$stream = $agent->chatStream('Cuéntame algo');
foreach ($stream->getChunks() as $chunk) {
    echo $chunk->getContent();
}

// Ver historial
$history = $agent->getHistory();
foreach ($history as $message) {
    echo "{$message->getRole()}: {$message->getContent()}\n";
}

// Reiniciar conversación
$agent->reset();
```

---

## AgentBuilder

`AgentPHP\Core\AgentBuilder`

Constructor fluido para crear instancias de `Agent` con configuración declarativa.

### Métodos Estáticos

#### create()

Crea una nueva instancia del builder.

```php
public static function create(): self
```

### Métodos de Proveedor

#### withOpenAI()

Configura el proveedor OpenAI.

```php
public function withOpenAI(
    string $apiKey,
    string $model = 'gpt-4',
    ?string $baseUrl = null,
    ?string $organization = null
): self
```

**Parámetros:**
- `$apiKey` - Clave API de OpenAI
- `$model` - Modelo a usar (gpt-4, gpt-4-turbo, gpt-3.5-turbo)
- `$baseUrl` - URL base personalizada (para proxies)
- `$organization` - ID de organización

**Ejemplo:**
```php
$builder = AgentBuilder::create()
    ->withOpenAI('sk-...', 'gpt-4-turbo');
```

#### withAnthropic()

Configura el proveedor Anthropic.

```php
public function withAnthropic(
    string $apiKey,
    string $model = 'claude-3-sonnet-20240229'
): self
```

**Modelos disponibles:**
- `claude-3-opus-20240229` - Más capaz
- `claude-3-sonnet-20240229` - Equilibrado
- `claude-3-haiku-20240307` - Más rápido

#### withGoogle()

Configura el proveedor Google Gemini.

```php
public function withGoogle(
    string $apiKey,
    string $model = 'gemini-pro'
): self
```

#### withGoogleInteractions()

Configura el proveedor Google Interactions API (nuevo).

```php
public function withGoogleInteractions(
    string $apiKey,
    string $model = 'gemini-2.5-flash'
): self
```

#### withCustomProvider()

Usa un proveedor personalizado.

```php
public function withCustomProvider(ProviderInterface $provider): self
```

### Métodos de Configuración

#### withName()

Establece el nombre del agente.

```php
public function withName(string $name): self
```

#### withSystemPrompt()

Establece el prompt del sistema.

```php
public function withSystemPrompt(string $prompt): self
```

#### withTemperature()

Establece la temperatura (creatividad).

```php
public function withTemperature(float $temperature): self
```

**Rango:** 0.0 (determinista) a 2.0 (muy creativo)

#### withMaxTokens()

Establece el máximo de tokens de respuesta.

```php
public function withMaxTokens(int $maxTokens): self
```

#### withMaxIterations()

Establece el máximo de iteraciones del bucle de herramientas.

```php
public function withMaxIterations(int $maxIterations): self
```

**Por defecto:** 10

#### withTimeout()

Establece el timeout en segundos.

```php
public function withTimeout(int $seconds): self
```

#### withStreaming()

Habilita/deshabilita streaming por defecto.

```php
public function withStreaming(bool $enabled = true): self
```

### Métodos de Herramientas

#### withTool()

Agrega una herramienta.

```php
public function withTool(ToolInterface $tool): self
```

#### withTools()

Agrega múltiples herramientas.

```php
public function withTools(array $tools): self
```

### Métodos de Memoria

#### withMemory()

Usa un backend de memoria personalizado.

```php
public function withMemory(MemoryInterface $memory): self
```

#### withConversationMemory()

Usa memoria de conversación (por defecto).

```php
public function withConversationMemory(): self
```

#### withSlidingWindowMemory()

Usa memoria de ventana deslizante.

```php
public function withSlidingWindowMemory(int $maxTokens = 4000): self
```

### Métodos de Middleware

#### withMiddleware()

Agrega un middleware personalizado.

```php
public function withMiddleware(MiddlewareInterface $middleware): self
```

#### withLogging()

Agrega middleware de logging.

```php
public function withLogging(LoggerInterface $logger, string $level = 'debug'): self
```

#### withRetry()

Agrega middleware de reintentos.

```php
public function withRetry(
    int $maxRetries = 3,
    int $delayMs = 1000,
    float $multiplier = 2.0
): self
```

#### withRateLimit()

Agrega middleware de límite de tasa.

```php
public function withRateLimit(int $maxRequests = 60, int $windowSeconds = 60): self
```

#### withCache()

Agrega middleware de cache.

```php
public function withCache(CacheInterface $cache, int $ttl = 3600): self
```

### Métodos de Modo ReAct

#### withReActMode()

Habilita el modo ReAct (Razonamiento + Acción).

```php
public function withReActMode(bool $enabled = true): self
```

#### withMaxReasoningSteps()

Establece el máximo de pasos de razonamiento.

```php
public function withMaxReasoningSteps(int $steps): self
```

**Rango:** 1-20, **Por defecto:** 5

#### withThoughtPrompt()

Establece un prompt personalizado para guiar el razonamiento.

```php
public function withThoughtPrompt(string $prompt): self
```

### Métodos de Human Loop

#### withHumanApproval()

Habilita la aprobación humana para herramientas sensibles.

```php
public function withHumanApproval(HumanLoopInterface $handler): self
```

#### withAutoApproval()

Auto-aprueba todas las herramientas (para desarrollo).

```php
public function withAutoApproval(): self
```

### Métodos de Verbose/Debug

#### withVerbose()

Habilita modo verbose.

```php
public function withVerbose(bool $enabled = true, int $level = 1): self
```

**Niveles:**
- 1: Básico
- 2: Detallado
- 3: Debug completo

#### withDebugMode()

Habilita modo debug completo.

```php
public function withDebugMode(bool $enabled = true): self
```

### Método de Construcción

#### build()

Construye y retorna la instancia del Agent.

```php
public function build(): Agent
```

**Lanza:** `ValidationException` si la configuración es inválida

### Ejemplo Completo

```php
$agent = AgentBuilder::create()
    // Proveedor
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')

    // Configuración básica
    ->withName('AsistenteInteligente')
    ->withSystemPrompt('Eres un experto en PHP y Laravel.')
    ->withTemperature(0.7)
    ->withMaxTokens(2000)

    // Herramientas
    ->withTools([
        new SearchTool(),
        new CalculatorTool(),
        new WeatherTool(),
    ])

    // Memoria
    ->withSlidingWindowMemory(8000)

    // Middleware
    ->withLogging($logger)
    ->withRetry(3, 1000, 2.0)
    ->withRateLimit(60, 60)

    // Modo ReAct
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)

    // Debug
    ->withVerbose(true, 2)

    // Construir
    ->build();
```

---

## AgentConfig

`AgentPHP\Core\AgentConfig`

DTO (Data Transfer Object) que encapsula la configuración del agente.

### Propiedades

| Propiedad | Tipo | Por Defecto | Descripción |
|-----------|------|-------------|-------------|
| `name` | `string` | `'AgentPHP'` | Nombre del agente |
| `systemPrompt` | `string\|null` | `null` | Prompt del sistema |
| `temperature` | `float` | `0.7` | Temperatura (0.0-2.0) |
| `maxTokens` | `int\|null` | `null` | Máximo tokens de respuesta |
| `maxIterations` | `int` | `10` | Máximo iteraciones de herramientas |
| `timeout` | `int` | `30` | Timeout en segundos |
| `streaming` | `bool` | `false` | Streaming por defecto |
| `autoExecuteTools` | `bool` | `true` | Auto-ejecutar herramientas |
| `reactMode` | `bool` | `false` | Modo ReAct habilitado |
| `maxReasoningSteps` | `int` | `5` | Máximo pasos de razonamiento |
| `verbose` | `bool` | `false` | Modo verbose |
| `verboseLevel` | `int` | `1` | Nivel de verbose (1-3) |

### Constructor

```php
public function __construct(array $config = [])
```

### Método Estático

#### fromArray()

Crea configuración desde un array.

```php
public static function fromArray(array $config): self
```

**Ejemplo:**
```php
$config = AgentConfig::fromArray([
    'name' => 'MiAgente',
    'system_prompt' => 'Eres un asistente.',
    'temperature' => 0.5,
    'max_tokens' => 1000,
    'max_iterations' => 5,
    'streaming' => true,
]);
```

### Getters y Setters

```php
// Nombre
public function getName(): string;
public function setName(string $name): self;

// System Prompt
public function getSystemPrompt(): ?string;
public function setSystemPrompt(?string $prompt): self;

// Temperature
public function getTemperature(): float;
public function setTemperature(float $temp): self;

// Max Tokens
public function getMaxTokens(): ?int;
public function setMaxTokens(?int $tokens): self;

// Max Iterations
public function getMaxIterations(): int;
public function setMaxIterations(int $iterations): self;

// Timeout
public function getTimeout(): int;
public function setTimeout(int $seconds): self;

// Streaming
public function isStreamingEnabled(): bool;
public function setStreaming(bool $enabled): self;

// Auto Execute Tools
public function shouldAutoExecuteTools(): bool;
public function setAutoExecuteTools(bool $auto): self;

// ReAct Mode
public function isReActEnabled(): bool;
public function setReActMode(bool $enabled): self;
public function getMaxReasoningSteps(): int;
public function setMaxReasoningSteps(int $steps): self;

// Verbose
public function isVerbose(): bool;
public function setVerbose(bool $verbose): self;
public function getVerboseLevel(): int;
public function setVerboseLevel(int $level): self;
```

### Método de Serialización

#### toArray()

Convierte la configuración a array.

```php
public function toArray(): array
```

---

## Message

`AgentPHP\Core\Message`

Representa un mensaje individual en la conversación.

### Constantes de Rol

```php
public const ROLE_USER = 'user';
public const ROLE_ASSISTANT = 'assistant';
public const ROLE_SYSTEM = 'system';
public const ROLE_TOOL = 'tool';
```

### Propiedades

| Propiedad | Tipo | Descripción |
|-----------|------|-------------|
| `role` | `string` | Rol del mensaje (user, assistant, system, tool) |
| `content` | `string` | Contenido del mensaje |
| `name` | `string\|null` | Nombre (para mensajes de herramienta) |
| `toolCallId` | `string\|null` | ID de la llamada a herramienta |
| `toolCalls` | `array` | Llamadas a herramientas (para assistant) |
| `metadata` | `array` | Metadatos adicionales |

### Constructor

```php
public function __construct(
    string $role,
    string $content,
    ?string $name = null,
    ?string $toolCallId = null,
    array $toolCalls = [],
    array $metadata = []
)
```

### Métodos Estáticos de Factory

#### user()

Crea un mensaje de usuario.

```php
public static function user(string $content): self
```

#### assistant()

Crea un mensaje de asistente.

```php
public static function assistant(string $content): self
```

#### system()

Crea un mensaje de sistema.

```php
public static function system(string $content): self
```

#### tool()

Crea un mensaje de resultado de herramienta.

```php
public static function tool(string $content, string $toolCallId, ?string $name = null): self
```

#### assistantWithToolCalls()

Crea un mensaje de asistente con llamadas a herramientas.

```php
public static function assistantWithToolCalls(array $toolCalls, string $content = ''): self
```

#### fromArray()

Crea un mensaje desde un array.

```php
public static function fromArray(array $data): self
```

### Getters

```php
public function getRole(): string;
public function getContent(): string;
public function getName(): ?string;
public function getToolCallId(): ?string;
public function getToolCalls(): array;
public function getMetadata(): array;
```

### Métodos de Utilidad

#### hasToolCalls()

Verifica si el mensaje tiene llamadas a herramientas.

```php
public function hasToolCalls(): bool
```

#### withToolCalls()

Retorna una copia con llamadas a herramientas.

```php
public function withToolCalls(array $toolCalls): self
```

#### isRole()

Verifica el rol del mensaje.

```php
public function isRole(string $role): bool;
public function isUser(): bool;
public function isAssistant(): bool;
public function isSystem(): bool;
public function isTool(): bool;
```

### Serialización

```php
public function toArray(): array;
public function jsonSerialize(): array;
```

### Ejemplos

```php
// Crear mensajes
$userMessage = Message::user('Hola, ¿cómo estás?');
$systemMessage = Message::system('Eres un asistente útil.');
$assistantMessage = Message::assistant('¡Hola! Estoy bien, gracias.');

// Mensaje de herramienta
$toolMessage = Message::tool(
    json_encode(['temperature' => 22]),
    'call_abc123',
    'get_weather'
);

// Desde array
$message = Message::fromArray([
    'role' => 'user',
    'content' => 'Hola',
]);

// Verificar tipo
if ($message->isUser()) {
    echo "Es un mensaje de usuario";
}

// Serializar
$array = $message->toArray();
```

---

## Response

`AgentPHP\Core\Response`

Encapsula la respuesta del LLM con metadatos.

### Propiedades

| Propiedad | Tipo | Descripción |
|-----------|------|-------------|
| `message` | `Message` | Mensaje de respuesta |
| `usage` | `Usage\|null` | Estadísticas de uso de tokens |
| `toolCalls` | `array` | Llamadas a herramientas |
| `finishReason` | `string` | Razón de finalización |
| `model` | `string\|null` | Modelo usado |
| `metadata` | `array` | Metadatos adicionales |

### Constructor

```php
public function __construct(
    Message $message,
    ?Usage $usage = null,
    array $toolCalls = [],
    string $finishReason = 'stop',
    ?string $model = null,
    array $metadata = []
)
```

### Getters Principales

```php
public function getMessage(): Message;
public function getContent(): string;  // Atajo para getMessage()->getContent()
public function getUsage(): ?Usage;
public function getToolCalls(): array;
public function getFinishReason(): string;
public function getModel(): ?string;
public function getMetadata(): array;
```

### Métodos de Utilidad

#### hasToolCalls()

Verifica si hay llamadas a herramientas.

```php
public function hasToolCalls(): bool
```

#### isComplete()

Verifica si la respuesta está completa (sin más herramientas pendientes).

```php
public function isComplete(): bool
```

#### getFirstToolCall()

Obtiene la primera llamada a herramienta.

```php
public function getFirstToolCall(): ?ToolCall
```

### Razones de Finalización

| Valor | Descripción |
|-------|-------------|
| `stop` | Respuesta completa normal |
| `length` | Se alcanzó el límite de tokens |
| `tool_calls` | El modelo quiere usar herramientas |
| `content_filter` | Contenido filtrado |

### Ejemplo

```php
$response = $agent->chat('¿Cuál es el clima en Madrid?');

// Obtener contenido
echo $response->getContent();

// Ver uso de tokens
$usage = $response->getUsage();
if ($usage) {
    echo "Tokens entrada: " . $usage->getInputTokens();
    echo "Tokens salida: " . $usage->getOutputTokens();
    echo "Tokens totales: " . $usage->getTotalTokens();
}

// Verificar herramientas
if ($response->hasToolCalls()) {
    foreach ($response->getToolCalls() as $toolCall) {
        echo "Herramienta: " . $toolCall->getName();
        echo "Argumentos: " . json_encode($toolCall->getArguments());
    }
}

// Verificar modelo
echo "Modelo: " . $response->getModel();

// Razón de finalización
echo "Razón: " . $response->getFinishReason();
```

---

## Usage

`AgentPHP\Core\Usage`

Estadísticas de uso de tokens.

### Constructor

```php
public function __construct(
    int $inputTokens,
    int $outputTokens,
    ?int $cachedTokens = null,
    ?int $reasoningTokens = null
)
```

### Getters

```php
public function getInputTokens(): int;      // Tokens de entrada/prompt
public function getOutputTokens(): int;     // Tokens de salida/completion
public function getTotalTokens(): int;      // Suma de entrada + salida
public function getCachedTokens(): ?int;    // Tokens cacheados (si aplica)
public function getReasoningTokens(): ?int; // Tokens de razonamiento (o1)
```

### Serialización

```php
public function toArray(): array;
```

### Ejemplo

```php
$usage = $response->getUsage();

if ($usage) {
    echo "=== Uso de Tokens ===\n";
    echo "Entrada: {$usage->getInputTokens()}\n";
    echo "Salida: {$usage->getOutputTokens()}\n";
    echo "Total: {$usage->getTotalTokens()}\n";

    if ($usage->getCachedTokens()) {
        echo "Cacheados: {$usage->getCachedTokens()}\n";
    }
}
```

---

## ReActLoop

`AgentPHP\Core\ReActLoop`

Implementa el patrón ReAct (Reasoning + Acting) para razonamiento explícito.

### Propiedades

| Propiedad | Tipo | Descripción |
|-----------|------|-------------|
| `agent` | `Agent` | Referencia al agente |
| `maxSteps` | `int` | Máximo de pasos de razonamiento |
| `steps` | `array` | Pasos ejecutados |
| `callbacks` | `array` | Callbacks registrados |

### Métodos Principales

#### execute()

Ejecuta el bucle ReAct.

```php
public function execute(string $input, array $options = []): Response
```

#### getSteps()

Obtiene todos los pasos ejecutados.

```php
public function getSteps(): array
```

#### reset()

Reinicia el estado del bucle.

```php
public function reset(): void
```

### Flujo del Bucle

```
1. PENSAR → El agente razona sobre qué información necesita
2. ACTUAR → El agente decide qué herramientas usar
3. OBSERVAR → El agente analiza los resultados
4. REPETIR → Si necesita más información, vuelve a 1
5. RESPUESTA FINAL → El agente tiene suficiente información
```

---

## ReActStep

`AgentPHP\Core\ReActStep`

Representa un paso individual en el proceso de razonamiento ReAct.

### Tipos de Paso

```php
public const TYPE_THOUGHT = 'thought';
public const TYPE_ACTION = 'action';
public const TYPE_OBSERVATION = 'observation';
public const TYPE_FINAL = 'final';
```

### Propiedades

| Propiedad | Tipo | Descripción |
|-----------|------|-------------|
| `stepNumber` | `int` | Número del paso |
| `type` | `string` | Tipo del paso |
| `thought` | `string\|null` | Pensamiento del agente |
| `actions` | `array` | Llamadas a herramientas |
| `observations` | `array` | Resultados de herramientas |
| `answer` | `string\|null` | Respuesta final |
| `reachedMaxSteps` | `bool` | Si se alcanzó el máximo |

### Métodos Estáticos de Factory

```php
public static function thought(int $step, string $thought): self;
public static function action(int $step, array $toolCalls, ?string $thought = null): self;
public static function observation(int $step, array $results): self;
public static function final(int $step, string $answer, ?string $thought = null, bool $maxSteps = false): self;
```

### Getters

```php
public function getStepNumber(): int;
public function getType(): string;
public function getThought(): ?string;
public function getActions(): array;
public function getObservations(): array;
public function getAnswer(): ?string;
public function reachedMaxSteps(): bool;
```

### Métodos de Verificación

```php
public function isThought(): bool;
public function isAction(): bool;
public function isObservation(): bool;
public function isFinal(): bool;
```

### Ejemplo

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WeatherTool()])
    ->withReActMode(true)
    ->build();

$response = $agent->chat('¿Cómo está el clima en París?');

foreach ($agent->getReActSteps() as $step) {
    echo "Paso {$step->getStepNumber()}: {$step->getType()}\n";

    if ($step->isThought()) {
        echo "  Pensando: {$step->getThought()}\n";
    }

    if ($step->isAction()) {
        foreach ($step->getActions() as $action) {
            echo "  Usando: {$action->getName()}\n";
        }
    }

    if ($step->isObservation()) {
        echo "  Resultados: " . count($step->getObservations()) . "\n";
    }

    if ($step->isFinal()) {
        echo "  Respuesta: {$step->getAnswer()}\n";
    }
}
```

---

## Ver También

- [Providers](./PROVIDERS.md) - Documentación de proveedores LLM
- [Tools](./TOOLS.md) - Documentación del sistema de herramientas
- [Streaming](./STREAMING.md) - Documentación de streaming
- [Memory](./MEMORY.md) - Documentación del sistema de memoria

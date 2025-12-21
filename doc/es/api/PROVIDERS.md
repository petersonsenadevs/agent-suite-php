# API de Providers

Documentacion completa del sistema de proveedores de LLM en AgentPHP SDK.

## Indice

- [ProviderInterface](#providerinterface)
- [AbstractProvider](#abstractprovider)
- [OpenAIProvider](#openaiprovider)
- [AnthropicProvider](#anthropicprovider)
- [GoogleProvider](#googleprovider)
- [GoogleInteractionsProvider](#googleinteractionsprovider)
- [ProviderConfig](#providerconfig)
- [ProviderFactory](#providerfactory)
- [ProviderComponentFactory](#providercomponentfactory)

---

## ProviderInterface

**Ubicacion:** `src/Contracts/ProviderInterface.php`

Interface que define el contrato que todos los proveedores de LLM deben implementar.

### Metodos

#### getName()

```php
public function getName(): string
```

Obtiene el nombre del proveedor.

**Retorna:** `string` - Nombre del proveedor (ej: 'openai', 'anthropic', 'google')

---

#### getModel()

```php
public function getModel(): string
```

Obtiene el identificador del modelo en uso.

**Retorna:** `string` - Nombre del modelo (ej: 'gpt-4', 'claude-3-sonnet', 'gemini-pro')

---

#### chat()

```php
public function chat(array $messages, array $options = []): Response
```

Envia una solicitud de chat al proveedor LLM.

**Parametros:**
| Nombre | Tipo | Descripcion |
|--------|------|-------------|
| `$messages` | `array` | Array de objetos Message o arrays con claves 'role' y 'content' |
| `$options` | `array` | Opciones especificas del proveedor (model, temperature, max_tokens, etc.) |

**Retorna:** `Response` - Respuesta del LLM

**Excepciones:**
- `ProviderException` - Si la solicitud falla
- `RateLimitException` - Si se excede el limite de tasa
- `TimeoutException` - Si la solicitud expira

**Ejemplo:**
```php
$response = $provider->chat([
    ['role' => 'system', 'content' => 'Eres un asistente util.'],
    ['role' => 'user', 'content' => 'Hola, como estas?'],
]);

echo $response->getContent();
```

---

#### chatStream()

```php
public function chatStream(array $messages, array $options = []): StreamInterface
```

Envia una solicitud de chat con streaming al proveedor LLM.

**Parametros:**
| Nombre | Tipo | Descripcion |
|--------|------|-------------|
| `$messages` | `array` | Array de objetos Message o arrays |
| `$options` | `array` | Opciones especificas del proveedor |

**Retorna:** `StreamInterface` - Manejador de stream para procesar fragmentos

**Ejemplo:**
```php
$stream = $provider->chatStream($messages);

foreach ($stream as $chunk) {
    echo $chunk->getContent();
    flush();
}
```

---

#### supportsTools()

```php
public function supportsTools(): bool
```

Verifica si el proveedor soporta llamadas a herramientas.

**Retorna:** `bool` - `true` si soporta herramientas

---

#### supportsFunctionCalling()

```php
public function supportsFunctionCalling(): bool
```

Verifica si el proveedor soporta llamadas a funciones (formato legado de OpenAI).

**Retorna:** `bool` - `true` si soporta llamadas a funciones

---

## AbstractProvider

**Ubicacion:** `src/Providers/AbstractProvider.php`

Clase base abstracta para implementaciones de proveedores LLM. Proporciona funcionalidad comun como manejo de cliente HTTP, envio de solicitudes y manejo de errores.

### Arquitectura SOLID

AbstractProvider utiliza composicion con componentes de formateo compatibles con SOLID:

```
┌─────────────────────────────────────┐
│        AbstractProvider             │
├─────────────────────────────────────┤
│  messageFormatter ──► MessageFormatterInterface  │
│  toolFormatter    ──► ToolFormatterInterface     │
│  responseParser   ──► ResponseParserInterface    │
│  streamParser     ──► StreamParserInterface      │
└─────────────────────────────────────┘
```

### Propiedades

| Propiedad | Tipo | Descripcion |
|-----------|------|-------------|
| `$config` | `ProviderConfig` | Configuracion del proveedor |
| `$httpClient` | `ClientInterface` | Cliente HTTP (Guzzle) |
| `$tools` | `array` | Herramientas registradas |
| `$messageFormatter` | `MessageFormatterInterface\|null` | Formateador de mensajes |
| `$toolFormatter` | `ToolFormatterInterface\|null` | Formateador de herramientas |
| `$responseParser` | `ResponseParserInterface\|null` | Parseador de respuestas |
| `$streamParser` | `StreamParserInterface\|null` | Parseador de streams |

### Constructor

```php
public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
```

Crea una nueva instancia del proveedor.

**Parametros:**
| Nombre | Tipo | Descripcion |
|--------|------|-------------|
| `$config` | `ProviderConfig` | Configuracion del proveedor |
| `$httpClient` | `ClientInterface\|null` | Cliente HTTP opcional |

---

### Metodos Publicos

#### setTools()

```php
public function setTools(array $tools): self
```

Establece las herramientas disponibles para el proveedor.

**Ejemplo:**
```php
$provider->setTools([
    new WeatherTool(),
    new CalculatorTool(),
]);
```

---

#### getTools()

```php
public function getTools(): array
```

Obtiene las herramientas actuales.

---

#### getConfig()

```php
public function getConfig(): ProviderConfig
```

Obtiene la configuracion del proveedor.

---

#### getModel()

```php
public function getModel(): string
```

Obtiene el modelo actual.

---

#### setMessageFormatter() / getMessageFormatter()

```php
public function setMessageFormatter(MessageFormatterInterface $formatter): self
public function getMessageFormatter(): ?MessageFormatterInterface
```

Permite inyectar un formateador de mensajes personalizado.

**Ejemplo:**
```php
$provider->setMessageFormatter(new CustomMessageFormatter());
```

---

#### setToolFormatter() / getToolFormatter()

```php
public function setToolFormatter(ToolFormatterInterface $formatter): self
public function getToolFormatter(): ?ToolFormatterInterface
```

Permite inyectar un formateador de herramientas personalizado.

---

#### setResponseParser() / getResponseParser()

```php
public function setResponseParser(ResponseParserInterface $parser): self
public function getResponseParser(): ?ResponseParserInterface
```

Permite inyectar un parseador de respuestas personalizado.

---

#### setStreamParser() / getStreamParser()

```php
public function setStreamParser(StreamParserInterface $parser): self
public function getStreamParser(): ?StreamParserInterface
```

Permite inyectar un parseador de streams personalizado.

---

### Metodos Protegidos

#### initializeComponents()

```php
protected function initializeComponents(array $options = []): void
```

Inicializa los componentes de formateo para este proveedor. Llamado por los proveedores concretos durante la construccion.

**Parametros:**
| Nombre | Tipo | Descripcion |
|--------|------|-------------|
| `$options` | `array` | Opciones de configuracion para componentes |

---

#### sendRequest()

```php
protected function sendRequest(array $payload): array
```

Envia una solicitud a la API del proveedor.

**Excepciones:**
- `ProviderException` - Si la solicitud falla
- `RateLimitException` - Si se excede el limite
- `TimeoutException` - Si expira el tiempo

---

#### sendStreamingRequest()

```php
protected function sendStreamingRequest(array $payload, ?string $endpoint = null): ResponseInterface
```

Envia una solicitud de streaming a la API del proveedor.

---

#### handleResponse()

```php
protected function handleResponse(ResponseInterface $response): array
```

Maneja la respuesta HTTP y extrae los datos.

---

#### createUsage()

```php
protected function createUsage(array $data): ?Usage
```

Crea un objeto Usage a partir de datos de respuesta.

---

### Metodos Abstractos

Los proveedores concretos deben implementar:

```php
abstract public function getName(): string;
abstract protected function getEndpoint(): string;
abstract protected function formatRequest(array $messages, array $options): array;
abstract protected function parseResponse(array $response): Response;
abstract protected function getHeaders(): array;
abstract protected function parseToolCall(array $data): ToolCall;
abstract protected function formatTools(array $tools): array;
```

---

## OpenAIProvider

**Ubicacion:** `src/Providers/OpenAIProvider.php`

Implementacion del proveedor para OpenAI GPT. Soporta GPT-4, GPT-4 Turbo, GPT-3.5 Turbo y otros modelos de OpenAI.

### Constantes

| Constante | Valor | Descripcion |
|-----------|-------|-------------|
| `NAME` | `'openai'` | Nombre del proveedor |

### Creacion

#### Constructor

```php
public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
```

#### Factory Method

```php
public static function create(
    string $apiKey,
    string $model = 'gpt-4',
    ?string $organization = null
): self
```

Crea un proveedor OpenAI con la API key dada.

**Ejemplo:**
```php
$provider = OpenAIProvider::create(
    'sk-...',
    'gpt-4-turbo',
    'org-...'  // Opcional
);
```

### Opciones de Request

| Opcion | Tipo | Descripcion |
|--------|------|-------------|
| `model` | `string` | Modelo a usar |
| `temperature` | `float` | Creatividad (0-2) |
| `max_tokens` | `int` | Tokens maximos de salida |
| `top_p` | `float` | Nucleus sampling |
| `frequency_penalty` | `float` | Penalizacion por frecuencia |
| `presence_penalty` | `float` | Penalizacion por presencia |
| `stop` | `array` | Secuencias de parada |
| `user` | `string` | ID de usuario para tracking |
| `response_format` | `array` | Formato de respuesta (JSON mode) |
| `seed` | `int` | Semilla para reproducibilidad |
| `tool_choice` | `string\|array` | Control de seleccion de herramientas |

### Ejemplo Completo

```php
use AgentPHP\Providers\OpenAIProvider;
use AgentPHP\Core\Message;

// Crear proveedor
$provider = OpenAIProvider::create(
    getenv('OPENAI_API_KEY'),
    'gpt-4o'
);

// Registrar herramientas
$provider->setTools([new WeatherTool()]);

// Enviar chat
$response = $provider->chat([
    Message::system('Eres un asistente del clima.'),
    Message::user('Cual es el clima en Madrid?'),
], [
    'temperature' => 0.7,
    'max_tokens' => 500,
]);

// Verificar tool calls
if ($response->hasToolCalls()) {
    foreach ($response->getToolCalls() as $toolCall) {
        echo "Herramienta: " . $toolCall->getName() . "\n";
        echo "Argumentos: " . json_encode($toolCall->getArguments()) . "\n";
    }
}
```

### Streaming

```php
$stream = $provider->chatStream([
    Message::user('Cuentame una historia larga.')
], [
    'stream_options' => ['include_usage' => true]
]);

foreach ($stream as $chunk) {
    echo $chunk->getContent();
    flush();
}

// Obtener uso al final
$finalResponse = $stream->getResponse();
echo "\nTokens usados: " . $finalResponse->getUsage()->getTotalTokens();
```

### Headers Personalizados

```php
$config = ProviderConfig::forOpenAI($apiKey, 'gpt-4')
    ->withHeaders([
        'X-Custom-Header' => 'value'
    ]);

$provider = new OpenAIProvider($config);
```

---

## AnthropicProvider

**Ubicacion:** `src/Providers/AnthropicProvider.php`

Implementacion del proveedor para Anthropic Claude. Soporta Claude 3 Opus, Sonnet, Haiku y otros modelos de Anthropic.

### Constantes

| Constante | Valor | Descripcion |
|-----------|-------|-------------|
| `NAME` | `'anthropic'` | Nombre del proveedor |
| `DEFAULT_API_VERSION` | `'2023-06-01'` | Version de API por defecto |

### Creacion

```php
public static function create(
    string $apiKey,
    string $model = 'claude-3-sonnet-20240229',
    string $apiVersion = '2023-06-01'
): self
```

**Ejemplo:**
```php
$provider = AnthropicProvider::create(
    'sk-ant-...',
    'claude-3-opus-20240229'
);
```

### Opciones de Request

| Opcion | Tipo | Descripcion |
|--------|------|-------------|
| `model` | `string` | Modelo a usar |
| `max_tokens` | `int` | Tokens maximos (requerido, default 4096) |
| `temperature` | `float` | Creatividad (0-1) |
| `top_p` | `float` | Nucleus sampling |
| `top_k` | `int` | Top-k sampling |
| `stop_sequences` | `array` | Secuencias de parada |
| `metadata` | `array` | Metadatos de la solicitud |
| `tool_choice` | `string\|array` | Control de herramientas ('auto', 'any', 'none') |

### Manejo del System Prompt

Anthropic maneja el system prompt de forma especial - se envia como parametro separado, no como mensaje.

```php
$response = $provider->chat([
    Message::system('Eres un experto en cocina.'),  // Se extrae automaticamente
    Message::user('Dame una receta de paella.'),
]);
```

El SDK automaticamente:
1. Extrae el mensaje del sistema
2. Lo envia como parametro `system` separado
3. Formatea los demas mensajes para la API de Anthropic

### Formato de Tool Calls

Anthropic usa un formato diferente para tool calls:

```php
// OpenAI format (interno)
[
    'id' => 'call_123',
    'type' => 'function',
    'function' => [
        'name' => 'get_weather',
        'arguments' => '{"location": "Madrid"}'
    ]
]

// Anthropic format (API)
[
    'type' => 'tool_use',
    'id' => 'call_123',
    'name' => 'get_weather',
    'input' => ['location' => 'Madrid']
]
```

El SDK maneja esta conversion automaticamente.

### Ejemplo con Tools

```php
$provider = AnthropicProvider::create($apiKey, 'claude-3-sonnet-20240229');
$provider->setTools([new SearchTool()]);

$response = $provider->chat([
    Message::user('Busca informacion sobre PHP 8.4')
], [
    'max_tokens' => 2048,
    'tool_choice' => 'auto'
]);
```

---

## GoogleProvider

**Ubicacion:** `src/Providers/GoogleProvider.php`

Implementacion del proveedor para Google Gemini. Soporta Gemini Pro, Gemini Pro Vision y otros modelos de Google AI.

### Constantes

| Constante | Valor | Descripcion |
|-----------|-------|-------------|
| `NAME` | `'google'` | Nombre del proveedor |

### Creacion

```php
public static function create(
    string $apiKey,
    string $model = 'gemini-pro'
): self
```

**Ejemplo:**
```php
$provider = GoogleProvider::create(
    getenv('GOOGLE_API_KEY'),
    'gemini-1.5-pro'
);
```

### Seleccion Automatica de API Version

El SDK selecciona automaticamente la version de API correcta:

| Modelo | API Version | Soporte systemInstruction |
|--------|-------------|---------------------------|
| `gemini-pro` | v1 | No |
| `gemini-1.5-pro` | v1beta | Si |
| `gemini-1.5-flash` | v1beta | Si |
| `gemini-2.*` | v1beta | Si |
| `gemini-exp-*` | v1beta | Si |

### Opciones de Request

| Opcion | Tipo | Descripcion |
|--------|------|-------------|
| `temperature` | `float` | Creatividad (0-1) |
| `max_tokens` / `maxOutputTokens` | `int` | Tokens maximos |
| `top_p` / `topP` | `float` | Nucleus sampling |
| `top_k` / `topK` | `int` | Top-k sampling |
| `stop_sequences` / `stopSequences` | `array` | Secuencias de parada |
| `safety_settings` / `safetySettings` | `array` | Configuracion de seguridad |
| `tool_choice` | `string` | Control de herramientas |

### System Instruction

Para modelos que soportan `systemInstruction`:

```php
$provider = GoogleProvider::create($apiKey, 'gemini-1.5-pro');

$response = $provider->chat([
    Message::system('Eres un traductor de espanol a ingles.'),
    Message::user('Hola, como estas?'),
]);
```

Para modelos sin soporte (gemini-pro):

```php
// El SDK automaticamente convierte el system message a un par user/model
// para mantener el flujo de conversacion
```

### Configuracion de Seguridad

```php
$response = $provider->chat($messages, [
    'safety_settings' => [
        [
            'category' => 'HARM_CATEGORY_HARASSMENT',
            'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
        ],
        [
            'category' => 'HARM_CATEGORY_HATE_SPEECH',
            'threshold' => 'BLOCK_ONLY_HIGH'
        ]
    ]
]);
```

### Formato de Herramientas

```php
// El SDK formatea automaticamente las herramientas para Google
$provider->setTools([new CalculatorTool()]);

// Internamente se convierte a:
// {
//   "tools": [{
//     "functionDeclarations": [{
//       "name": "calculate",
//       "description": "...",
//       "parameters": { ... }
//     }]
//   }]
// }
```

---

## GoogleInteractionsProvider

**Ubicacion:** `src/Providers/GoogleInteractionsProvider.php`

Implementacion del proveedor para la nueva API unificada de Google Interactions. Soporta conversaciones con estado, herramientas integradas, agentes y MCP.

### Caracteristicas

- **Conversaciones con Estado:** Usa `previous_interaction_id` para continuar conversaciones
- **Herramientas Integradas:** Google Search, Code Execution, URL Context
- **Agentes:** Soporta agentes como `deep-research-pro-preview-12-2025`
- **MCP:** Soporte para Model Context Protocol
- **Multimodal:** Entrada y salida multimodal

### Constantes

| Constante | Valor | Descripcion |
|-----------|-------|-------------|
| `NAME` | `'google-interactions'` | Nombre del proveedor |
| `BASE_URL` | `'https://generativelanguage.googleapis.com/v1beta'` | URL base |

### Creacion

```php
public static function create(
    string $apiKey,
    string $model = 'gemini-2.5-flash'
): self
```

**Ejemplo:**
```php
$provider = GoogleInteractionsProvider::create(
    getenv('GOOGLE_API_KEY'),
    'gemini-2.5-flash'
);
```

### Modo con Estado

```php
$provider = GoogleInteractionsProvider::create($apiKey)
    ->withStatefulMode(true);

// Primera interaccion
$response1 = $provider->chat([
    Message::user('Mi nombre es Carlos.')
]);

// El provider guarda el interaction_id automaticamente
echo $provider->getLastInteractionId();

// Segunda interaccion - recuerda el contexto
$response2 = $provider->chat([
    Message::user('Como me llamo?')
]);
// Respuesta: "Tu nombre es Carlos."

// Reiniciar conversacion
$provider->resetConversation();
```

### Herramientas Integradas

```php
$provider = GoogleInteractionsProvider::create($apiKey)
    ->withGoogleSearch()      // Busqueda en Google
    ->withCodeExecution()     // Ejecucion de codigo
    ->withUrlContext();       // Contexto de URLs

$response = $provider->chat([
    Message::user('Busca las ultimas noticias sobre PHP 8.4')
]);
```

### Metodos de Configuracion

#### withStatefulMode()

```php
public function withStatefulMode(bool $enabled = true): self
```

Habilita el modo con estado para conversaciones multi-turno.

---

#### withGoogleSearch()

```php
public function withGoogleSearch(): self
```

Agrega Google Search como herramienta integrada.

---

#### withCodeExecution()

```php
public function withCodeExecution(): self
```

Agrega ejecucion de codigo como herramienta integrada.

---

#### withUrlContext()

```php
public function withUrlContext(): self
```

Agrega contexto de URL como herramienta integrada.

---

#### getLastInteractionId()

```php
public function getLastInteractionId(): ?string
```

Obtiene el ID de la ultima interaccion.

---

#### setPreviousInteractionId()

```php
public function setPreviousInteractionId(string $interactionId): self
```

Establece el ID de interaccion anterior para continuar una conversacion.

---

#### resetConversation()

```php
public function resetConversation(): self
```

Reinicia el estado de la conversacion.

### Opciones Adicionales

| Opcion | Tipo | Descripcion |
|--------|------|-------------|
| `thinking_level` | `string` | Nivel de razonamiento ('low', 'medium', 'high') |
| `response_format` | `array` | Formato estructurado de salida |
| `response_modalities` | `array` | Modalidades de respuesta (texto, imagen) |

### Ejemplo con Agente de Investigacion

```php
$provider = GoogleInteractionsProvider::create(
    $apiKey,
    'deep-research-pro-preview-12-2025'
)->withGoogleSearch();

$response = $provider->chat([
    Message::user('Investiga el estado actual de la energia solar en Europa.')
], [
    'thinking_level' => 'high'
]);
```

---

## ProviderConfig

**Ubicacion:** `src/Providers/ProviderConfig.php`

Objeto de valor inmutable que contiene toda la configuracion necesaria para conectar e interactuar con proveedores LLM.

### Constantes

| Constante | Valor | Descripcion |
|-----------|-------|-------------|
| `DEFAULT_TIMEOUT` | `30` | Timeout por defecto en segundos |
| `DEFAULT_MAX_RETRIES` | `3` | Reintentos maximos por defecto |

### Constructor

```php
public function __construct(
    string $apiKey,
    string $model,
    ?string $baseUrl = null,
    int $timeout = 30,
    int $maxRetries = 3,
    array $defaultOptions = [],
    array $headers = [],
    ?string $organization = null,
    ?string $apiVersion = null
)
```

### Factory Methods

#### fromArray()

```php
public static function fromArray(array $data): self
```

Crea configuracion desde un array.

```php
$config = ProviderConfig::fromArray([
    'api_key' => 'sk-...',
    'model' => 'gpt-4',
    'timeout' => 60,
    'max_retries' => 5,
]);
```

---

#### forOpenAI()

```php
public static function forOpenAI(
    string $apiKey,
    string $model = 'gpt-4',
    ?string $organization = null
): self
```

Crea configuracion especifica para OpenAI.

---

#### forAnthropic()

```php
public static function forAnthropic(
    string $apiKey,
    string $model = 'claude-3-sonnet-20240229',
    string $apiVersion = '2023-06-01'
): self
```

Crea configuracion especifica para Anthropic.

---

#### forGoogle()

```php
public static function forGoogle(
    string $apiKey,
    string $model = 'gemini-pro'
): self
```

Crea configuracion especifica para Google.

---

#### forGoogleInteractions()

```php
public static function forGoogleInteractions(
    string $apiKey,
    string $model = 'gemini-2.5-flash'
): self
```

Crea configuracion para la API de Google Interactions.

### Getters

```php
public function getApiKey(): string
public function getModel(): string
public function getBaseUrl(): ?string
public function getTimeout(): int
public function getMaxRetries(): int
public function getDefaultOptions(): array
public function getDefaultOption(string $key, $default = null): mixed
public function getHeaders(): array
public function getOrganization(): ?string
public function getApiVersion(): ?string
```

### Metodos With (Inmutables)

```php
public function withModel(string $model): self
public function withBaseUrl(?string $baseUrl): self
public function withTimeout(int $timeout): self
public function withDefaultOptions(array $options): self
public function withHeaders(array $headers): self
```

**Ejemplo:**
```php
$config = ProviderConfig::forOpenAI($apiKey, 'gpt-4')
    ->withTimeout(60)
    ->withHeaders(['X-Custom' => 'value'])
    ->withDefaultOptions([
        'temperature' => 0.7,
        'max_tokens' => 1000
    ]);
```

### Metodos de Verificacion

```php
public function hasBaseUrl(): bool
public function hasOrganization(): bool
public function hasApiVersion(): bool
```

### Seguridad

```php
public function getMaskedApiKey(): string
```

Obtiene una version enmascarada de la API key para logging seguro.

```php
$config = ProviderConfig::forOpenAI('sk-abc123xyz789');
echo $config->getMaskedApiKey();
// Salida: "sk-a*****789"
```

---

## ProviderFactory

**Ubicacion:** `src/Providers/ProviderFactory.php`

Factory para crear instancias de proveedores LLM de forma conveniente.

### Creacion por Nombre

```php
public static function create(
    string $provider,
    array $config,
    ?ClientInterface $httpClient = null
): ProviderInterface
```

Crea un proveedor por nombre con configuracion array.

```php
$provider = ProviderFactory::create('openai', [
    'api_key' => 'sk-...',
    'model' => 'gpt-4',
]);
```

### Factory Methods Especificos

```php
public static function openai(
    string $apiKey,
    string $model = 'gpt-4',
    ?string $organization = null
): OpenAIProvider

public static function anthropic(
    string $apiKey,
    string $model = 'claude-3-sonnet-20240229',
    string $apiVersion = '2023-06-01'
): AnthropicProvider

public static function google(
    string $apiKey,
    string $model = 'gemini-pro'
): GoogleProvider
```

**Ejemplo:**
```php
$openai = ProviderFactory::openai($apiKey, 'gpt-4-turbo');
$anthropic = ProviderFactory::anthropic($apiKey, 'claude-3-opus-20240229');
$google = ProviderFactory::google($apiKey, 'gemini-1.5-pro');
```

### Creacion desde Variables de Entorno

```php
public static function fromEnvironment(string $provider): ProviderInterface
```

Crea un proveedor usando variables de entorno.

**Variables de Entorno Soportadas:**

| Proveedor | Variables |
|-----------|-----------|
| OpenAI | `OPENAI_API_KEY`, `OPENAI_MODEL`, `OPENAI_ORGANIZATION` |
| Anthropic | `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL`, `ANTHROPIC_API_VERSION` |
| Google | `GOOGLE_API_KEY`, `GOOGLE_MODEL` |

**Ejemplo:**
```php
// En .env: OPENAI_API_KEY=sk-...
$provider = ProviderFactory::fromEnvironment('openai');
```

### Registro de Proveedores Personalizados

```php
public static function register(string $name, string $providerClass): void
```

Registra un proveedor personalizado.

```php
ProviderFactory::register('mistral', MistralProvider::class);
$provider = ProviderFactory::create('mistral', $config);
```

### Otros Metodos

```php
public static function has(string $name): bool      // Verifica si existe
public static function getAvailable(): array       // Lista proveedores
public static function unregister(string $name): void  // Elimina proveedor
public static function reset(): void               // Reinicia a defaults
```

---

## ProviderComponentFactory

**Ubicacion:** `src/Providers/ProviderComponentFactory.php`

Factory para crear componentes especificos de proveedor (formatters y parsers) siguiendo el Factory Pattern.

### Proposito

Encapsula la creacion de componentes de formateo y parseo para cada proveedor soportado, permitiendo:
- Inyeccion de dependencias
- Cacheo de componentes
- Reutilizacion

### Crear Componentes Individuales

```php
public static function createMessageFormatter(
    string $provider,
    array $options = []
): MessageFormatterInterface

public static function createToolFormatter(
    string $provider,
    array $options = []
): ToolFormatterInterface

public static function createResponseParser(
    string $provider,
    array $options = []
): ResponseParserInterface

public static function createStreamParser(
    string $provider,
    array $options = []
): StreamParserInterface
```

**Ejemplo:**
```php
$messageFormatter = ProviderComponentFactory::createMessageFormatter('openai');
$toolFormatter = ProviderComponentFactory::createToolFormatter('anthropic');
```

### Crear Todos los Componentes

```php
public static function createAll(string $provider, array $options = []): array
```

Retorna un array con todos los componentes:

```php
$components = ProviderComponentFactory::createAll('google', [
    'supportsSystemInstruction' => true
]);

// $components = [
//     'messageFormatter' => GoogleMessageFormatter,
//     'toolFormatter' => GoogleToolFormatter,
//     'responseParser' => GoogleResponseParser,
//     'streamParser' => GoogleStreamParser,
// ]
```

### Opciones

| Opcion | Tipo | Descripcion |
|--------|------|-------------|
| `fresh` | `bool` | Si `true`, crea nueva instancia sin cache |
| `supportsSystemInstruction` | `bool` | Para Google: soporte de system instruction |
| `toolFormatter` | `ToolFormatterInterface` | Formateador de tools para parsers |

### Gestion de Cache

```php
public static function clearCache(): void
```

Limpia todos los componentes cacheados.

### Verificacion de Soporte

```php
public static function getSupportedProviders(): array
public static function isSupported(string $provider): bool
```

```php
$providers = ProviderComponentFactory::getSupportedProviders();
// ['openai', 'anthropic', 'google', 'gemini']

if (ProviderComponentFactory::isSupported('openai')) {
    $formatter = ProviderComponentFactory::createMessageFormatter('openai');
}
```

---

## Comparacion de Proveedores

| Caracteristica | OpenAI | Anthropic | Google | Google Interactions |
|----------------|--------|-----------|--------|---------------------|
| Streaming | Si | Si | Si | Si |
| Tools/Functions | Si | Si | Si | Si |
| System Prompt | Mensaje | Parametro separado | systemInstruction (v1beta) | system_instruction |
| Vision | GPT-4V | Claude 3 | Gemini Pro Vision | Si |
| JSON Mode | Si | No | No | Si |
| Herramientas Integradas | No | No | No | Si (Search, Code, URL) |
| Conversaciones con Estado | No | No | No | Si |

## Ejemplo Multi-Proveedor

```php
use AgentPHP\Providers\ProviderFactory;

// Crear multiples proveedores
$providers = [
    'openai' => ProviderFactory::openai($openaiKey, 'gpt-4o'),
    'anthropic' => ProviderFactory::anthropic($anthropicKey, 'claude-3-opus-20240229'),
    'google' => ProviderFactory::google($googleKey, 'gemini-1.5-pro'),
];

// Usar cualquier proveedor con la misma interfaz
foreach ($providers as $name => $provider) {
    echo "=== {$name} ===\n";

    $response = $provider->chat([
        Message::user('Que es PHP?')
    ]);

    echo $response->getContent() . "\n\n";
}
```

## Manejo de Errores

```php
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Exceptions\RateLimitException;
use AgentPHP\Exceptions\TimeoutException;

try {
    $response = $provider->chat($messages);
} catch (RateLimitException $e) {
    // Esperar y reintentar
    $retryAfter = $e->getRetryAfter();
    sleep($retryAfter ?? 60);
    $response = $provider->chat($messages);
} catch (TimeoutException $e) {
    // Manejar timeout
    echo "La solicitud expiro: " . $e->getMessage();
} catch (ProviderException $e) {
    // Error general del proveedor
    echo "Error del proveedor: " . $e->getMessage();
    echo "Codigo HTTP: " . $e->getStatusCode();
    echo "Proveedor: " . $e->getProviderName();
}
```

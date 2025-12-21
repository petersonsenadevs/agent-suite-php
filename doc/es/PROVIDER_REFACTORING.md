# Refactorizacion de Proveedores - Arquitectura Compatible con SOLID

## Vision General

Este documento describe la refactorizacion de la capa de proveedores para seguir los principios SOLID, particularmente el Principio de Responsabilidad Unica (SRP). La arquitectura anterior tenia los proveedores manejando multiples responsabilidades (formateo de mensajes, formateo de herramientas, parseo de respuestas, parseo de streams). La nueva arquitectura separa estas preocupaciones en componentes dedicados.

## Problemas con la Arquitectura Anterior

### Violaciones de Responsabilidad Unica

```php
// Antes: OpenAIProvider hacia demasiado
class OpenAIProvider extends AbstractProvider
{
    protected function formatMessagesForOpenAI(array $messages): array { ... }
    protected function mapRole(string $role): string { ... }
    protected function formatTools(array $tools): array { ... }
    protected function parseResponse(array $response): Response { ... }
    protected function parseToolCall(array $data): ToolCall { ... }
    protected function mapFinishReason(string $reason): string { ... }
    // ... 500+ lineas de codigo mezclado
}
```

**Problemas:**
1. Dificil de probar componentes individuales
2. Cambios en el formato de mensajes afectaban toda la clase
3. Logica duplicada entre proveedores
4. Dificil agregar nuevos proveedores

## Nueva Arquitectura

### Diagrama de Componentes

```
┌─────────────────────────────────────────────────────────────────┐
│                         Proveedor                                │
│  (OpenAI, Anthropic, Google)                                    │
├─────────────────────────────────────────────────────────────────┤
│                                                                  │
│  ┌─────────────────┐  ┌─────────────────┐                       │
│  │ MessageFormatter│  │  ToolFormatter  │                       │
│  │  (Interface)    │  │   (Interface)   │                       │
│  └────────┬────────┘  └────────┬────────┘                       │
│           │                    │                                 │
│  ┌────────▼────────┐  ┌────────▼────────┐                       │
│  │OpenAIMessage    │  │OpenAITool       │                       │
│  │Formatter        │  │Formatter        │                       │
│  └─────────────────┘  └─────────────────┘                       │
│                                                                  │
│  ┌─────────────────┐  ┌─────────────────┐                       │
│  │ ResponseParser  │  │  StreamParser   │                       │
│  │  (Interface)    │  │   (Interface)   │                       │
│  └────────┬────────┘  └────────┬────────┘                       │
│           │                    │                                 │
│  ┌────────▼────────┐  ┌────────▼────────┐                       │
│  │OpenAIResponse   │  │OpenAIStream     │                       │
│  │Parser           │  │Parser           │                       │
│  └─────────────────┘  └─────────────────┘                       │
│                                                                  │
└─────────────────────────────────────────────────────────────────┘
```

### Interfaces

#### MessageFormatterInterface

```php
namespace AgentPHP\Contracts\Formatting;

interface MessageFormatterInterface
{
    /**
     * Formatea un solo mensaje para la API del proveedor.
     */
    public function formatMessage(Message|array $message): array;

    /**
     * Formatea multiples mensajes.
     */
    public function formatMessages(array $messages): array;

    /**
     * Mapea un rol al formato del proveedor.
     */
    public function mapRole(string $role): string;

    /**
     * Extrae el mensaje del sistema de un array de mensajes.
     */
    public function extractSystemMessage(array $messages): array;
}
```

#### ToolFormatterInterface

```php
namespace AgentPHP\Contracts\Formatting;

interface ToolFormatterInterface
{
    /**
     * Formatea una definicion de herramienta para la API.
     */
    public function formatTool(ToolInterface|array $tool): array;

    /**
     * Formatea multiples herramientas.
     */
    public function formatTools(array $tools): array;

    /**
     * Formatea la opcion de seleccion de herramienta.
     */
    public function formatToolChoice(string|array $choice): mixed;

    /**
     * Parsea una llamada a herramienta de la respuesta.
     */
    public function parseToolCall(array $data): ToolCall;
}
```

#### ResponseParserInterface

```php
namespace AgentPHP\Contracts\Formatting;

interface ResponseParserInterface
{
    /**
     * Parsea la respuesta de la API a un objeto Response.
     */
    public function parseResponse(array $data, ?string $model = null): Response;

    /**
     * Mapea una razon de finalizacion al formato estandar.
     */
    public function mapFinishReason(string $reason): string;

    /**
     * Extrae datos de uso de la respuesta.
     */
    public function extractUsage(array $data): ?Usage;
}
```

#### StreamParserInterface

```php
namespace AgentPHP\Contracts\Streaming;

interface StreamParserInterface
{
    /**
     * Parsea un fragmento de stream SSE.
     */
    public function parseChunk(string $chunk): ?StreamChunk;

    /**
     * Verifica si el stream esta completo.
     */
    public function isComplete(string $chunk): bool;

    /**
     * Obtiene los datos acumulados del stream.
     */
    public function getAccumulatedData(): array;

    /**
     * Reinicia el estado del parser.
     */
    public function reset(): void;
}
```

### Implementaciones

#### Formateadores de Mensajes

| Clase | Proposito |
|-------|-----------|
| `OpenAIMessageFormatter` | Formatea mensajes para la API de OpenAI |
| `AnthropicMessageFormatter` | Formatea mensajes para la API de Anthropic |
| `GoogleMessageFormatter` | Formatea mensajes para la API de Google |

**Ejemplo: OpenAIMessageFormatter**

```php
class OpenAIMessageFormatter extends AbstractMessageFormatter
{
    public function formatMessage(Message|array $message): array
    {
        if ($message instanceof Message) {
            $formatted = [
                'role' => $this->mapRole($message->getRole()),
                'content' => $message->getContent(),
            ];

            // Agregar llamadas a herramientas si existen
            if ($message->hasToolCalls()) {
                $formatted['tool_calls'] = $this->formatToolCalls($message->getToolCalls());
            }

            return $formatted;
        }

        return $message;
    }

    public function mapRole(string $role): string
    {
        return match ($role) {
            Message::ROLE_SYSTEM => 'system',
            Message::ROLE_USER => 'user',
            Message::ROLE_ASSISTANT => 'assistant',
            Message::ROLE_TOOL => 'tool',
            default => $role,
        };
    }
}
```

#### Formateadores de Herramientas

| Clase | Proposito |
|-------|-----------|
| `OpenAIToolFormatter` | Formato de llamada a funciones de OpenAI |
| `AnthropicToolFormatter` | Formato de uso de herramientas de Anthropic |
| `GoogleToolFormatter` | Formato de declaraciones de funciones de Google |

#### Parseadores de Respuestas

| Clase | Proposito |
|-------|-----------|
| `OpenAIResponseParser` | Parsea respuestas de chat completions de OpenAI |
| `AnthropicResponseParser` | Parsea respuestas de mensajes de Anthropic |
| `GoogleResponseParser` | Parsea respuestas de Gemini de Google |

#### Parseadores de Streams

| Clase | Proposito |
|-------|-----------|
| `OpenAIStreamParser` | Parsea streams SSE de OpenAI |
| `AnthropicStreamParser` | Parsea streams SSE de Anthropic |
| `GoogleStreamParser` | Parsea streams SSE de Google |

### Factory de Componentes de Proveedor

```php
class ProviderComponentFactory
{
    public static function createAll(string $provider, array $options = []): array
    {
        return [
            'messageFormatter' => self::createMessageFormatter($provider, $options),
            'toolFormatter' => self::createToolFormatter($provider, $options),
            'responseParser' => self::createResponseParser($provider, $options),
            'streamParser' => self::createStreamParser($provider, $options),
        ];
    }

    public static function createMessageFormatter(string $provider, array $options = []): MessageFormatterInterface
    {
        return match ($provider) {
            'openai' => new OpenAIMessageFormatter(),
            'anthropic' => new AnthropicMessageFormatter(),
            'google' => new GoogleMessageFormatter($options['supportsSystemInstruction'] ?? true),
            default => throw new InvalidArgumentException("Proveedor desconocido: $provider"),
        };
    }

    // ... metodos similares para otros componentes
}
```

### Integracion con Proveedores

```php
abstract class AbstractProvider implements ProviderInterface
{
    protected ?MessageFormatterInterface $messageFormatter = null;
    protected ?ToolFormatterInterface $toolFormatter = null;
    protected ?ResponseParserInterface $responseParser = null;
    protected ?StreamParserInterface $streamParser = null;

    protected function initializeComponents(array $options = []): void
    {
        $providerName = $this->getName();
        $components = ProviderComponentFactory::createAll($providerName, $options);

        $this->messageFormatter = $components['messageFormatter'];
        $this->toolFormatter = $components['toolFormatter'];
        $this->responseParser = $components['responseParser'];
        $this->streamParser = $components['streamParser'];
    }

    // Setters para inyeccion de dependencias
    public function setMessageFormatter(MessageFormatterInterface $formatter): self
    {
        $this->messageFormatter = $formatter;
        return $this;
    }

    // ... otros setters
}
```

## Beneficios

### 1. Responsabilidad Unica
Cada componente tiene una responsabilidad clara:
- MessageFormatter: Solo formateo de mensajes
- ToolFormatter: Solo formateo de herramientas
- ResponseParser: Solo parseo de respuestas
- StreamParser: Solo parseo de streams

### 2. Testeable
Los componentes se pueden probar en aislamiento:

```php
class OpenAIMessageFormatterTest extends TestCase
{
    public function testFormatUserMessage(): void
    {
        $formatter = new OpenAIMessageFormatter();
        $message = Message::user('Hola');

        $result = $formatter->formatMessage($message);

        $this->assertEquals(['role' => 'user', 'content' => 'Hola'], $result);
    }
}
```

### 3. Extensible
Agregar un nuevo proveedor solo requiere implementar las interfaces:

```php
class MistralMessageFormatter implements MessageFormatterInterface
{
    // Implementar metodos especificos de Mistral
}
```

### 4. Formateadores Personalizados
Los usuarios pueden inyectar formateadores personalizados:

```php
$provider = OpenAIProvider::create($apiKey);
$provider->setMessageFormatter(new LoggingMessageFormatter(
    new OpenAIMessageFormatter(),
    $logger
));
```

## Estructura de Archivos

```
src/
├── Contracts/
│   ├── Formatting/
│   │   ├── MessageFormatterInterface.php
│   │   ├── ToolFormatterInterface.php
│   │   └── ResponseParserInterface.php
│   └── Streaming/
│       └── StreamParserInterface.php
├── Formatting/
│   ├── Messages/
│   │   ├── AbstractMessageFormatter.php
│   │   ├── OpenAIMessageFormatter.php
│   │   ├── AnthropicMessageFormatter.php
│   │   └── GoogleMessageFormatter.php
│   ├── Tools/
│   │   ├── AbstractToolFormatter.php
│   │   ├── OpenAIToolFormatter.php
│   │   ├── AnthropicToolFormatter.php
│   │   └── GoogleToolFormatter.php
│   └── Response/
│       ├── AbstractResponseParser.php
│       ├── OpenAIResponseParser.php
│       ├── AnthropicResponseParser.php
│       └── GoogleResponseParser.php
├── Streaming/
│   └── Parsers/
│       ├── AbstractStreamParser.php
│       ├── OpenAIStreamParser.php
│       ├── AnthropicStreamParser.php
│       └── GoogleStreamParser.php
└── Providers/
    ├── ProviderComponentFactory.php
    └── ...
```

## Compatibilidad hacia Atras

La refactorizacion mantiene compatibilidad hacia atras:

1. **Metodos Deprecados**: Los metodos antiguos permanecen pero estan marcados como `@deprecated`
2. **Logica de Fallback**: Los proveedores funcionan sin componentes (usan logica legacy)
3. **Sin Cambios en API Publica**: La interfaz publica del proveedor no cambia

```php
// Ambos funcionan:

// Nuevo (recomendado)
$provider = OpenAIProvider::create($apiKey);
$formatter = $provider->getMessageFormatter();

// Antiguo (deprecado pero funcional)
$provider = OpenAIProvider::create($apiKey);
// Usa logica interna de formateo
```

## Migracion

### Para Usuarios

No se requieren cambios. El codigo existente continua funcionando.

### Para Extensiones

Si has extendido AbstractProvider, considera migrar a los nuevos componentes:

```php
// Antes
class CustomProvider extends AbstractProvider
{
    protected function formatMessages(array $messages): array
    {
        // Logica personalizada
    }
}

// Despues
class CustomMessageFormatter implements MessageFormatterInterface
{
    // Logica personalizada
}

$provider = new CustomProvider($config);
$provider->setMessageFormatter(new CustomMessageFormatter());
```

## Pruebas

La refactorizacion incluye 136 nuevas pruebas para los componentes de formateo:

- MessageFormatter: 45 pruebas
- ToolFormatter: 42 pruebas
- ResponseParser: 35 pruebas
- StreamParser: 14 pruebas

Conteo total de pruebas: 1369 pruebas, 3204 aserciones

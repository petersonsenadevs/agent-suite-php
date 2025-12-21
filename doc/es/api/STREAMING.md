# API de Streaming

Documentacion completa del sistema de streaming en AgentPHP SDK.

## Indice

- [StreamInterface](#streaminterface)
- [StreamResponse](#streamresponse)
- [StreamChunk](#streamchunk)
- [StreamHandler](#streamhandler)
- [SSEParser](#sseparser)
- [StreamBuffer](#streambuffer)

---

## StreamInterface

**Ubicacion:** `src/Contracts/StreamInterface.php`

Interface que extiende `Iterator` para permitir el procesamiento de respuestas streaming fragmento a fragmento.

### Metodos

#### getChunks()

```php
public function getChunks(): Generator
```

Obtiene un generador que produce fragmentos de respuesta.

```php
foreach ($stream->getChunks() as $chunk) {
    echo $chunk->getText();
    flush();
}
```

---

#### onChunk()

```php
public function onChunk(callable $callback): self
```

Registra un callback para cada fragmento recibido. Se pueden registrar multiples callbacks.

```php
$stream->onChunk(function ($chunk) {
    echo $chunk->getText();
})->onChunk(function ($chunk) {
    $this->logger->debug('Chunk recibido', ['chunk' => $chunk]);
});
```

---

#### getFullResponse()

```php
public function getFullResponse(): Response
```

Consume todos los fragmentos y retorna la respuesta completa. Bloquea hasta que todos los fragmentos se reciban.

**Nota:** Despues de llamar este metodo, el stream esta consumido y no puede iterarse nuevamente.

```php
$fullResponse = $stream->getFullResponse();
echo $fullResponse->getContent();
```

---

## StreamResponse

**Ubicacion:** `src/Core/StreamResponse.php`

Representa una respuesta streaming de un proveedor LLM. Implementa `StreamInterface` y proporciona iteracion sobre fragmentos conforme llegan.

### Implementa

- `StreamInterface`
- `Iterator`

### Propiedades Internas

| Propiedad | Tipo | Descripcion |
|-----------|------|-------------|
| `$source` | `Generator\|iterable` | Fuente de fragmentos |
| `$chunkCallbacks` | `array` | Callbacks para fragmentos |
| `$completeCallbacks` | `array` | Callbacks para completado |
| `$errorCallbacks` | `array` | Callbacks para errores |
| `$accumulatedContent` | `string` | Contenido acumulado |
| `$accumulatedToolCalls` | `array` | Tool calls acumulados |
| `$finishReason` | `string\|null` | Razon de finalizacion |
| `$model` | `string\|null` | Nombre del modelo |
| `$usage` | `Usage\|null` | Estadisticas de uso |

### Constructor

```php
public function __construct($source)
```

Crea una nueva instancia desde un generador o iterable.

### Factory Methods

#### fromGenerator()

```php
public static function fromGenerator(Generator $generator): self
```

Crea desde un generador.

---

#### fromArray()

```php
public static function fromArray(array $chunks): self
```

Crea desde un array de fragmentos (util para testing).

```php
$stream = StreamResponse::fromArray([
    StreamChunk::content('Hola '),
    StreamChunk::content('mundo'),
    StreamChunk::done(),
]);
```

---

#### empty()

```php
public static function empty(): self
```

Crea un stream vacio.

### Metodos de Callback

#### onChunk()

```php
public function onChunk(callable $callback): StreamInterface
```

Registra callback para cada fragmento.

---

#### onComplete()

```php
public function onComplete(callable $callback): self
```

Registra callback para cuando el stream completa.

```php
$stream->onComplete(function (Response $response) {
    echo "Completado! Tokens: " . $response->getUsage()->getTotalTokens();
});
```

---

#### onError()

```php
public function onError(callable $callback): self
```

Registra callback para errores.

```php
$stream->onError(function (StreamChunk $chunk) {
    echo "Error: " . $chunk->getContent();
});
```

### Metodos de Acceso

```php
public function getChunks(): Generator       // Obtiene generador de fragmentos
public function getFullResponse(): Response  // Obtiene respuesta completa
public function getAccumulatedContent(): string  // Contenido acumulado hasta ahora
public function getAccumulatedToolCalls(): array  // Tool calls acumulados
public function isConsumed(): bool           // Si ya se consumio el stream
public function getModel(): ?string          // Nombre del modelo
public function getFinishReason(): ?string   // Razon de finalizacion
public function getUsage(): ?Usage           // Estadisticas de uso
```

### Metodos del Iterator

```php
public function current(): ?StreamChunk
public function key(): int
public function next(): void
public function rewind(): void  // Lanza excepcion si ya consumido
public function valid(): bool
```

### collect()

```php
public function collect(): array
```

Recolecta todos los fragmentos en un array. Consume el stream.

### Conversion a String

```php
$content = (string) $stream;  // Consume stream y retorna contenido
```

### Ejemplo Completo

```php
$stream = $agent->chatStream('Escribeme un poema corto');

// Opcion 1: Foreach directo
foreach ($stream as $chunk) {
    echo $chunk->getContent();
    flush();
}

// Opcion 2: Con callbacks
$stream = $agent->chatStream('Otro poema');
$stream
    ->onChunk(fn($c) => print($c->getContent()))
    ->onComplete(fn($r) => print("\n\nTokens: " . $r->getUsage()->getTotalTokens()))
    ->onError(fn($e) => print("Error: " . $e->getContent()));

// Iniciar el streaming
foreach ($stream->getChunks() as $chunk) {
    // Los callbacks se llaman automaticamente
}
```

---

## StreamChunk

**Ubicacion:** `src/Core/StreamChunk.php`

Representa un fragmento individual en una respuesta streaming. Es un value object inmutable.

### Constantes de Tipo

| Constante | Valor | Descripcion |
|-----------|-------|-------------|
| `TYPE_CONTENT` | `'content'` | Fragmento de contenido de texto |
| `TYPE_TOOL_CALL` | `'tool_call'` | Llamada a herramienta completa |
| `TYPE_TOOL_CALL_DELTA` | `'tool_call_delta'` | Delta parcial de tool call |
| `TYPE_MESSAGE_START` | `'message_start'` | Inicio de mensaje |
| `TYPE_MESSAGE_STOP` | `'message_stop'` | Fin de mensaje |
| `TYPE_CONTENT_BLOCK_START` | `'content_block_start'` | Inicio de bloque (Anthropic) |
| `TYPE_CONTENT_BLOCK_STOP` | `'content_block_stop'` | Fin de bloque (Anthropic) |
| `TYPE_ERROR` | `'error'` | Error en streaming |
| `TYPE_DONE` | `'done'` | Stream completado |

### Propiedades

| Propiedad | Tipo | Descripcion |
|-----------|------|-------------|
| `$type` | `string` | Tipo de fragmento |
| `$content` | `string` | Contenido delta de texto |
| `$index` | `int\|null` | Indice en el stream |
| `$finishReason` | `string\|null` | Razon de finalizacion |
| `$toolCall` | `ToolCall\|null` | Tool call si aplica |
| `$toolCallDelta` | `array` | Delta de tool call parcial |
| `$model` | `string\|null` | Nombre del modelo |
| `$usage` | `Usage\|null` | Estadisticas de uso |
| `$metadata` | `array` | Metadatos adicionales |

### Constructor

```php
public function __construct(
    string $type = self::TYPE_CONTENT,
    string $content = '',
    ?int $index = null,
    ?string $finishReason = null,
    ?ToolCall $toolCall = null,
    array $toolCallDelta = [],
    ?string $model = null,
    ?Usage $usage = null,
    array $metadata = []
)
```

### Factory Methods

#### content()

```php
public static function content(string $content, ?int $index = null, array $metadata = []): self
```

Crea un fragmento de contenido.

```php
$chunk = StreamChunk::content('Hola ', 0);
```

---

#### toolCall()

```php
public static function toolCall(ToolCall $toolCall, ?int $index = null, array $metadata = []): self
```

Crea un fragmento con tool call completo.

---

#### toolCallDelta()

```php
public static function toolCallDelta(array $delta, ?int $index = null, array $metadata = []): self
```

Crea un fragmento con delta parcial de tool call.

```php
$chunk = StreamChunk::toolCallDelta([
    'index' => 0,
    'id' => 'call_123',
    'function' => ['name' => 'get_', 'arguments' => '']
]);
```

---

#### messageStart()

```php
public static function messageStart(?string $model = null, array $metadata = []): self
```

Crea un fragmento de inicio de mensaje.

---

#### messageStop()

```php
public static function messageStop(?string $finishReason = null, ?Usage $usage = null, array $metadata = []): self
```

Crea un fragmento de fin de mensaje.

---

#### done()

```php
public static function done(?string $finishReason = null, ?Usage $usage = null, array $metadata = []): self
```

Crea un fragmento indicando fin de stream.

---

#### error()

```php
public static function error(string $errorMessage, array $metadata = []): self
```

Crea un fragmento de error.

```php
$chunk = StreamChunk::error('Conexion perdida', ['code' => 500]);
```

### Getters

```php
public function getType(): string            // Tipo de fragmento
public function getContent(): string         // Contenido de texto
public function getText(): string            // Alias para getContent()
public function getIndex(): ?int             // Indice
public function getFinishReason(): ?string   // Razon de finalizacion
public function getToolCall(): ?ToolCall     // Tool call si existe
public function getToolCallDelta(): array    // Delta de tool call
public function getModel(): ?string          // Nombre del modelo
public function getUsage(): ?Usage           // Estadisticas de uso
public function getMetadata(): array         // Metadatos
public function getMetadataValue(string $key, $default = null): mixed  // Valor especifico
```

### Metodos de Verificacion

```php
public function isContent(): bool          // Si es fragmento de contenido
public function isToolCall(): bool         // Si es tool call completo
public function isToolCallDelta(): bool    // Si es delta de tool call
public function isMessageStart(): bool     // Si es inicio de mensaje
public function isMessageStop(): bool      // Si es fin de mensaje
public function isDone(): bool             // Si indica stream completado
public function isError(): bool            // Si es error
public function hasContent(): bool         // Si tiene contenido no vacio
public function hasToolCall(): bool        // Si tiene tool call
public function hasToolCallDelta(): bool   // Si tiene delta de tool call
public function isFinal(): bool            // Si es fragmento final
```

### Conversion

```php
public function toArray(): array           // A array
public function jsonSerialize(): array     // Para json_encode()
```

---

## StreamHandler

**Ubicacion:** `src/Streaming/StreamHandler.php`

Maneja respuestas streaming de proveedores LLM. Procesa datos SSE raw y los convierte en objetos StreamChunk.

### Constantes de Proveedor

| Constante | Valor |
|-----------|-------|
| `PROVIDER_OPENAI` | `'openai'` |
| `PROVIDER_ANTHROPIC` | `'anthropic'` |
| `PROVIDER_GOOGLE` | `'google'` |

### Constructor

```php
public function __construct(
    string $provider = self::PROVIDER_OPENAI,
    ?SSEParser $sseParser = null,
    ?StreamBuffer $buffer = null
)
```

### Factory Method

```php
public static function forProvider(string $provider): self
```

Crea un handler para un proveedor especifico.

```php
$handler = StreamHandler::forProvider('openai');
$handler = StreamHandler::forProvider('anthropic');
$handler = StreamHandler::forProvider('google');
```

### Metodos de Callback

```php
public function onChunk(callable $callback): self     // Para cada fragmento
public function onComplete(callable $callback): self  // Al completar
public function onError(callable $callback): self     // En error
```

### Metodos de Procesamiento

#### handle()

```php
public function handle(PsrStreamInterface $stream): StreamResponse
```

Procesa un stream PSR-7 y retorna un StreamResponse.

```php
$httpResponse = $client->post('/chat/completions', [...]);
$streamResponse = $handler->handle($httpResponse->getBody());
```

---

#### handleString()

```php
public function handleString(string $data): StreamResponse
```

Procesa datos string raw.

```php
$data = "data: {\"choices\":[{\"delta\":{\"content\":\"Hola\"}}]}\n\n";
$streamResponse = $handler->handleString($data);
```

---

#### handleLines()

```php
public function handleLines(iterable $lines): StreamResponse
```

Procesa un iterable de lineas.

```php
$lines = explode("\n", $rawData);
$streamResponse = $handler->handleLines($lines);
```

### Getters y Setters

```php
public function getProvider(): string              // Obtiene proveedor
public function setProvider(string $provider): self  // Establece proveedor
public function getSSEParser(): SSEParser          // Obtiene parser SSE
public function getBuffer(): StreamBuffer          // Obtiene buffer
```

### Formatos de Streaming por Proveedor

#### OpenAI

```
data: {"id":"chatcmpl-123","choices":[{"index":0,"delta":{"content":"Hola"}}]}

data: {"id":"chatcmpl-123","choices":[{"index":0,"delta":{},"finish_reason":"stop"}]}

data: [DONE]
```

#### Anthropic

```
event: message_start
data: {"type":"message_start","message":{"id":"msg_123","model":"claude-3"}}

event: content_block_start
data: {"type":"content_block_start","index":0,"content_block":{"type":"text"}}

event: content_block_delta
data: {"type":"content_block_delta","index":0,"delta":{"type":"text_delta","text":"Hola"}}

event: message_delta
data: {"type":"message_delta","delta":{"stop_reason":"end_turn"}}

event: message_stop
data: {"type":"message_stop"}
```

#### Google

```
data: {"candidates":[{"content":{"parts":[{"text":"Hola"}]},"index":0}]}

data: {"candidates":[{"content":{"parts":[{"text":" mundo"}]},"finishReason":"STOP"}]}
```

---

## SSEParser

**Ubicacion:** `src/Streaming/SSEParser.php`

Parser para streams de Server-Sent Events (SSE) segun la especificacion W3C.

### Metodos Estaticos

#### parseEventJson()

```php
public static function parseEventJson(array $event): ?array
```

Parsea datos JSON de un evento SSE.

```php
$json = SSEParser::parseEventJson(['data' => '{"content":"Hola"}']);
// ['content' => 'Hola']
```

---

#### extractData()

```php
public static function extractData(string $line): ?string
```

Extrae el campo data de una linea SSE.

```php
$data = SSEParser::extractData('data: {"content":"Hola"}');
// '{"content":"Hola"}'
```

---

#### extractEventType()

```php
public static function extractEventType(string $line): ?string
```

Extrae el tipo de evento de una linea SSE.

```php
$type = SSEParser::extractEventType('event: content_block_delta');
// 'content_block_delta'
```

---

#### isEndOfStream()

```php
public static function isEndOfStream(string $line): bool
```

Verifica si la linea indica fin de stream.

```php
SSEParser::isEndOfStream('data: [DONE]');  // true
SSEParser::isEndOfStream('data: done');    // true
```

### Metodos de Instancia

#### parseLine()

```php
public function parseLine(string $line): array
```

Parsea una linea de datos SSE. Retorna array de eventos (puede estar vacio o tener multiples).

```php
$parser = new SSEParser();

// Linea de datos
$events = $parser->parseLine('data: {"content":"Hola"}');

// Linea vacia dispara el evento
$events = $parser->parseLine('');  // Retorna el evento acumulado
```

---

#### parse()

```php
public function parse(string $data): array
```

Parsea multiples lineas de datos SSE.

```php
$data = "event: message\ndata: {\"content\":\"Hola\"}\n\n";
$events = $parser->parse($data);
```

---

#### parseStream()

```php
public function parseStream(string $stream): array
```

Parsea un stream SSE completo.

```php
$events = $parser->parseStream($fullStreamData);
```

---

#### reset()

```php
public function reset(): void
```

Reinicia el parser completamente.

### Estado del Parser

```php
public function getLastEventId(): ?string       // Ultimo event ID
public function getRetryInterval(): ?int        // Intervalo de reintento (ms)
public function hasPendingData(): bool          // Si hay datos pendientes
public function appendToBuffer(string $data): void  // Agregar al buffer
public function flushBuffer(): string          // Vaciar buffer
```

### Formato SSE

El formato SSE sigue la especificacion W3C:

```
event: nombre_evento    (opcional, default: "message")
id: 123                 (opcional, ID del evento)
retry: 5000             (opcional, intervalo de reintento en ms)
data: contenido         (puede ser multilinea con multiples data:)

                        (linea vacia = fin del evento)
```

**Ejemplo:**
```
event: content_block_delta
data: {"type":"text_delta","text":"Hola"}

event: content_block_delta
data: {"type":"text_delta","text":" mundo"}

```

---

## StreamBuffer

**Ubicacion:** `src/Streaming/StreamBuffer.php`

Buffer para gestionar fragmentos de datos streaming. Maneja el buffering de datos entrantes y los divide en lineas completas.

### Constructor

```php
public function __construct(int $maxSize = 1048576, string $lineSeparator = '/\r\n|\r|\n/')
```

**Parametros:**
| Nombre | Tipo | Default | Descripcion |
|--------|------|---------|-------------|
| `$maxSize` | `int` | 1MB | Tamano maximo del buffer en bytes |
| `$lineSeparator` | `string` | `/\r\n\|\r\|\n/` | Patron regex para separador de lineas |

### Factory Method

```php
public static function fromString(string $data, int $maxSize = 1048576): self
```

Crea un buffer desde un string.

### Metodos de Manipulacion

#### append()

```php
public function append(string $data): self
```

Agrega datos al final del buffer.

```php
$buffer->append('data: {"content"');
$buffer->append(':"Hola"}\n');
```

**Excepciones:**
- `OverflowException` - Si el buffer excederia el tamano maximo

---

#### prepend()

```php
public function prepend(string $data): self
```

Agrega datos al inicio del buffer.

---

#### read()

```php
public function read(int $length): string
```

Lee y remueve un numero especifico de bytes.

---

#### flush()

```php
public function flush(): string
```

Obtiene y remueve todo el contenido del buffer.

---

#### clear()

```php
public function clear(): self
```

Limpia el buffer.

### Metodos de Lineas

#### getCompleteLines()

```php
public function getCompleteLines(): array
```

Obtiene todas las lineas completas del buffer. Las lineas completas se remueven, datos parciales permanecen.

```php
$buffer->append("linea1\nlinea2\nparci");
$lines = $buffer->getCompleteLines();
// ['linea1', 'linea2']
// Buffer ahora contiene: 'parci'
```

---

#### lines()

```php
public function lines(): Generator
```

Obtiene lineas completas como generador.

```php
foreach ($buffer->lines() as $line) {
    // Procesar linea
}
```

---

#### getLine()

```php
public function getLine(): ?string
```

Obtiene la siguiente linea completa.

---

#### hasCompleteLine()

```php
public function hasCompleteLine(): bool
```

Verifica si hay al menos una linea completa.

### Metodos de Estado

```php
public function peek(): string              // Ver contenido sin remover
public function size(): int                 // Tamano actual
public function isEmpty(): bool             // Si esta vacio
public function hasData(): bool             // Si tiene datos
public function getMaxSize(): int           // Tamano maximo
public function setMaxSize(int $maxSize): self  // Establecer tamano maximo
public function remainingCapacity(): int    // Espacio restante
public function isFull(): bool              // Si esta lleno
```

### Metodos de Busqueda

```php
public function startsWith(string $prefix): bool   // Si comienza con
public function endsWith(string $suffix): bool     // Si termina con
public function contains(string $needle): bool    // Si contiene
```

### Otros Metodos

```php
public function splitAt(int $position): array  // Divide en posicion [before, after]
public function __toString(): string          // Convierte a string
```

---

## Ejemplo Completo de Streaming

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\StreamChunk;

// Crear agente
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->build();

// Streaming con callbacks
$stream = $agent->chatStream('Escribe un cuento corto');

$fullContent = '';
$startTime = microtime(true);

$stream
    ->onChunk(function (StreamChunk $chunk) use (&$fullContent) {
        if ($chunk->hasContent()) {
            echo $chunk->getContent();
            $fullContent .= $chunk->getContent();
            flush();
        }

        // Manejar tool calls en streaming
        if ($chunk->hasToolCallDelta()) {
            $delta = $chunk->getToolCallDelta();
            // Procesar delta parcial de tool call
        }
    })
    ->onComplete(function ($response) use ($startTime) {
        $duration = microtime(true) - $startTime;
        echo "\n\n---\n";
        echo "Tiempo: " . round($duration, 2) . "s\n";
        echo "Modelo: " . $response->getModel() . "\n";

        if ($response->getUsage()) {
            echo "Tokens: " . $response->getUsage()->getTotalTokens() . "\n";
        }
    })
    ->onError(function (StreamChunk $chunk) {
        echo "\nError: " . $chunk->getContent() . "\n";
    });

// Consumir el stream
foreach ($stream->getChunks() as $chunk) {
    // Los callbacks se ejecutan automaticamente
}

// O simplemente iterar
// foreach ($stream as $chunk) { ... }

// Acceder a la respuesta completa
$response = $stream->getFullResponse();
echo "Contenido total: " . strlen($response->getContent()) . " caracteres\n";
```

## Streaming con Herramientas

```php
$stream = $agent->chatStream('Cual es el clima en Madrid?');

$toolCallAccumulator = [];

foreach ($stream->getChunks() as $chunk) {
    if ($chunk->hasContent()) {
        echo $chunk->getContent();
    }

    if ($chunk->hasToolCallDelta()) {
        $delta = $chunk->getToolCallDelta();
        $index = $delta['index'] ?? 0;

        // Acumular deltas de tool call
        if (!isset($toolCallAccumulator[$index])) {
            $toolCallAccumulator[$index] = [
                'id' => '',
                'name' => '',
                'arguments' => ''
            ];
        }

        if (isset($delta['id'])) {
            $toolCallAccumulator[$index]['id'] .= $delta['id'];
        }
        if (isset($delta['function']['name'])) {
            $toolCallAccumulator[$index]['name'] .= $delta['function']['name'];
        }
        if (isset($delta['function']['arguments'])) {
            $toolCallAccumulator[$index]['arguments'] .= $delta['function']['arguments'];
        }
    }
}

// Al final, tienes los tool calls completos
foreach ($toolCallAccumulator as $tc) {
    echo "\nTool Call: {$tc['name']}\n";
    echo "Arguments: {$tc['arguments']}\n";
}
```

## Procesamiento Manual de SSE

```php
use AgentPHP\Streaming\StreamHandler;
use AgentPHP\Streaming\SSEParser;

// Procesar respuesta HTTP raw
$httpResponse = $httpClient->post('/v1/chat/completions', [
    'stream' => true,
    // ...
]);

$handler = StreamHandler::forProvider('openai')
    ->onChunk(fn($c) => print($c->getContent()))
    ->onError(fn($e) => error_log($e->getContent()));

$streamResponse = $handler->handle($httpResponse->getBody());

// O parsear SSE manualmente
$parser = new SSEParser();
$rawData = $httpResponse->getBody()->getContents();

foreach ($parser->parseStream($rawData) as $event) {
    if ($event['data'] === '[DONE]') break;

    $json = json_decode($event['data'], true);
    $content = $json['choices'][0]['delta']['content'] ?? '';
    echo $content;
}
```

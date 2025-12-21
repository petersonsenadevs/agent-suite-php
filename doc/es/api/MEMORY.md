# API de Memory (Memoria)

Documentacion completa del sistema de memoria conversacional en AgentPHP SDK.

## Indice

- [MemoryInterface](#memoryinterface)
- [ConversationMemory](#conversationmemory)
- [SlidingWindowMemory](#slidingwindowmemory)
- [SummaryMemory](#summarymemory)
- [InMemoryStore](#inmemorystore)
- [TokenCounter](#tokencounter)

---

## Vision General

El sistema de memoria gestiona el historial de conversacion y lo proporciona al LLM para contexto. Diferentes implementaciones ofrecen diversas estrategias:

| Tipo | Descripcion | Uso Recomendado |
|------|-------------|-----------------|
| `ConversationMemory` | Historial completo | Conversaciones cortas |
| `SlidingWindowMemory` | Ventana deslizante con limite de tokens | Conversaciones largas |
| `SummaryMemory` | Resumenes automaticos | Conversaciones muy largas |

```
┌─────────────────────────────────────────────────────────┐
│                     MemoryInterface                      │
├─────────────────────────────────────────────────────────┤
│         │                    │                   │       │
│  ConversationMemory   SlidingWindowMemory   SummaryMemory│
│         │                    │                   │       │
│         └────────────────────┴───────────────────┘       │
│                         │                                 │
│                   InMemoryStore                          │
│                         │                                 │
│                   TokenCounter                           │
└─────────────────────────────────────────────────────────┘
```

---

## MemoryInterface

**Ubicacion:** `src/Contracts/MemoryInterface.php`

Interface que define el contrato para implementaciones de memoria.

### Metodos

#### add()

```php
public function add($message): void
```

Agrega un mensaje a la memoria.

**Parametros:**
| Nombre | Tipo | Descripcion |
|--------|------|-------------|
| `$message` | `Message` | El mensaje a agregar |

---

#### getMessages()

```php
public function getMessages(): array
```

Obtiene todos los mensajes en la memoria. Retorna en orden cronologico, listos para enviar al LLM. La implementacion puede filtrar, truncar o resumir segun su estrategia.

**Retorna:** `Message[]` - Array de objetos Message

---

#### clear()

```php
public function clear(): void
```

Elimina todos los mensajes de la memoria.

---

#### getTokenCount()

```php
public function getTokenCount(): int
```

Obtiene el conteo estimado de tokens de todos los mensajes. Usado por implementaciones conscientes de tokens.

**Retorna:** `int` - Conteo total estimado de tokens

---

## ConversationMemory

**Ubicacion:** `src/Memory/ConversationMemory.php`

Memoria de historial completo. Almacena toda la conversacion incluyendo un mensaje de sistema opcional.

### Implementa

- `MemoryInterface`
- `JsonSerializable`

### Constructor

```php
public function __construct(?TokenCounter $tokenCounter = null)
```

**Parametros:**
| Nombre | Tipo | Descripcion |
|--------|------|-------------|
| `$tokenCounter` | `TokenCounter\|null` | Contador de tokens opcional |

### Factory Method

```php
public static function fromArray(array $data, ?TokenCounter $tokenCounter = null): self
```

Crea memoria desde array.

```php
$memory = ConversationMemory::fromArray([
    'system_message' => ['role' => 'system', 'content' => 'Eres un asistente.'],
    'messages' => [
        ['role' => 'user', 'content' => 'Hola'],
        ['role' => 'assistant', 'content' => 'Hola! Como puedo ayudarte?']
    ]
]);
```

### Mensaje de Sistema

#### setSystemMessage()

```php
public function setSystemMessage($message): self
```

Establece el mensaje de sistema. Siempre se incluye al inicio.

```php
$memory->setSystemMessage('Eres un experto en PHP.');
// o
$memory->setSystemMessage(Message::system('Eres un experto en PHP.'));
```

---

#### getSystemMessage()

```php
public function getSystemMessage(): ?Message
```

Obtiene el mensaje de sistema.

---

#### hasSystemMessage()

```php
public function hasSystemMessage(): bool
```

Verifica si hay mensaje de sistema.

---

#### clearSystemMessage()

```php
public function clearSystemMessage(): self
```

Elimina el mensaje de sistema.

### Agregar Mensajes

#### add()

```php
public function add($message): void
```

Agrega un mensaje.

---

#### addUserMessage()

```php
public function addUserMessage(string $content, array $metadata = []): self
```

Agrega mensaje de usuario.

```php
$memory->addUserMessage('Que es PHP?');
```

---

#### addAssistantMessage()

```php
public function addAssistantMessage(string $content, array $metadata = []): self
```

Agrega mensaje del asistente.

---

#### addToolMessage()

```php
public function addToolMessage(
    string $content,
    string $toolCallId,
    string $toolName,
    array $metadata = []
): self
```

Agrega mensaje de herramienta.

### Obtener Mensajes

#### getMessages()

```php
public function getMessages(): array
```

Obtiene todos los mensajes incluyendo mensaje de sistema.

---

#### getMessagesWithoutSystem()

```php
public function getMessagesWithoutSystem(): array
```

Obtiene mensajes sin el mensaje de sistema.

---

#### getLastN()

```php
public function getLastN(int $count): array
```

Obtiene los ultimos N mensajes (sin mensaje de sistema).

---

#### getLastNWithSystem()

```php
public function getLastNWithSystem(int $count): array
```

Obtiene los ultimos N mensajes con mensaje de sistema al inicio.

---

#### getLastMessage()

```php
public function getLastMessage(): ?Message
```

Obtiene el ultimo mensaje.

---

#### getLastUserMessage()

```php
public function getLastUserMessage(): ?Message
```

Obtiene el ultimo mensaje de usuario.

---

#### getLastAssistantMessage()

```php
public function getLastAssistantMessage(): ?Message
```

Obtiene el ultimo mensaje del asistente.

### Limpiar Memoria

#### clear()

```php
public function clear(): void
```

Limpia todo (incluyendo mensaje de sistema).

---

#### clearConversation()

```php
public function clearConversation(): self
```

Limpia conversacion pero mantiene mensaje de sistema.

### Conteo de Tokens

```php
public function getTokenCount(): int              // Total incluyendo sistema
public function getSystemMessageTokenCount(): int // Solo mensaje de sistema
public function getConversationTokenCount(): int  // Solo conversacion
```

### Otros Metodos

```php
public function getMessageCount(): int      // Mensajes (sin sistema)
public function getTotalMessageCount(): int // Total (con sistema)
public function isEmpty(): bool             // Si esta vacio
public function toArray(): array            // A array
```

### Ejemplo Completo

```php
use AgentPHP\Memory\ConversationMemory;

$memory = new ConversationMemory();

// Establecer sistema
$memory->setSystemMessage('Eres un asistente experto en programacion.');

// Agregar conversacion
$memory->addUserMessage('Que es una clase en PHP?');
$memory->addAssistantMessage('Una clase en PHP es una plantilla para crear objetos...');
$memory->addUserMessage('Y un trait?');

// Obtener mensajes para el LLM
$messages = $memory->getMessages();
// [
//   Message(system, "Eres un asistente..."),
//   Message(user, "Que es una clase..."),
//   Message(assistant, "Una clase en PHP..."),
//   Message(user, "Y un trait?")
// ]

// Verificar tokens
echo "Tokens totales: " . $memory->getTokenCount();

// Serializar
$json = json_encode($memory);
```

---

## SlidingWindowMemory

**Ubicacion:** `src/Memory/SlidingWindowMemory.php`

Memoria de ventana deslizante consciente de tokens. Mantiene el historial dentro de un limite de tokens eliminando mensajes antiguos cuando se excede.

### Implementa

- `MemoryInterface`
- `JsonSerializable`

### Constructor

```php
public function __construct(
    int $maxTokens = 4000,
    int $reservedTokens = 500,
    ?TokenCounter $tokenCounter = null
)
```

**Parametros:**
| Nombre | Tipo | Default | Descripcion |
|--------|------|---------|-------------|
| `$maxTokens` | `int` | 4000 | Tokens maximos permitidos |
| `$reservedTokens` | `int` | 500 | Tokens reservados para respuesta |
| `$tokenCounter` | `TokenCounter\|null` | null | Contador opcional |

### Factory Methods

#### forContextSize()

```php
public static function forContextSize(
    int $contextSize,
    float $usageRatio = 0.75,
    string $provider = 'openai'
): self
```

Crea memoria para un tamano de contexto especifico.

```php
// Para GPT-4 con contexto de 8K tokens
$memory = SlidingWindowMemory::forContextSize(8192, 0.75, 'openai');

// Para Claude con contexto de 100K tokens
$memory = SlidingWindowMemory::forContextSize(100000, 0.75, 'anthropic');
```

---

#### fromArray()

```php
public static function fromArray(array $data, ?TokenCounter $tokenCounter = null): self
```

Crea desde array.

### Agregar Mensajes

```php
public function add($message): void              // Agrega y recorta si necesario
public function addUserMessage(string $content, array $metadata = []): self
public function addAssistantMessage(string $content, array $metadata = []): self
public function setSystemMessage($message): self // Sistema siempre se preserva
```

### Obtener Mensajes

```php
public function getMessages(): array             // Mensajes dentro del limite
public function getSystemMessage(): ?Message    // Mensaje de sistema
```

### Limpiar

```php
public function clear(): void                    // Limpia todo
public function clearConversation(): self       // Mantiene sistema
```

### Configuracion de Tokens

```php
public function getMaxTokens(): int              // Limite maximo
public function setMaxTokens(int $maxTokens): self
public function getReservedTokens(): int         // Tokens reservados
public function setReservedTokens(int $reservedTokens): self
public function getEffectiveLimit(): int         // max - reserved
public function getAvailableTokens(): int        // Disponibles para agregar
```

### Estado

```php
public function getTokenCount(): int             // Tokens actuales
public function getMessageCount(): int           // Cantidad de mensajes
public function isEmpty(): bool                  // Si esta vacio
public function getUsageRatio(): float           // Ratio de uso (0-1)
public function isNearCapacity(float $threshold = 0.9): bool  // Si cerca del limite
```

### Comportamiento de Recorte

Cuando se agrega un mensaje que excede el limite:

1. El mensaje de sistema **siempre** se preserva
2. Los mensajes mas antiguos se eliminan primero
3. El recorte ocurre automaticamente despues de cada `add()`

### Ejemplo Completo

```php
use AgentPHP\Memory\SlidingWindowMemory;

// Crear para GPT-4 Turbo (128K contexto)
$memory = SlidingWindowMemory::forContextSize(128000);
$memory->setSystemMessage('Eres un asistente.');

// Agregar muchos mensajes - los antiguos se eliminan automaticamente
for ($i = 1; $i <= 1000; $i++) {
    $memory->addUserMessage("Mensaje de usuario $i con contenido largo...");
    $memory->addAssistantMessage("Respuesta del asistente $i...");

    if ($memory->isNearCapacity()) {
        echo "Memoria cerca del limite en iteracion $i\n";
    }
}

// Solo los mensajes mas recientes que caben en el limite
$messages = $memory->getMessages();
echo "Mensajes en memoria: " . $memory->getMessageCount() . "\n";
echo "Tokens usados: " . $memory->getTokenCount() . "\n";
echo "Tokens disponibles: " . $memory->getAvailableTokens() . "\n";
echo "Ratio de uso: " . ($memory->getUsageRatio() * 100) . "%\n";
```

---

## SummaryMemory

**Ubicacion:** `src/Memory/SummaryMemory.php`

Memoria con soporte de resumenes. Mantiene conversacion reciente en detalle mientras almacena conversaciones antiguas como resumenes.

### Implementa

- `MemoryInterface`
- `JsonSerializable`

### Constructor

```php
public function __construct(
    int $maxRecentTokens = 2000,
    int $keepRecentCount = 4,
    ?TokenCounter $tokenCounter = null
)
```

**Parametros:**
| Nombre | Tipo | Default | Descripcion |
|--------|------|---------|-------------|
| `$maxRecentTokens` | `int` | 2000 | Tokens maximos para mensajes recientes |
| `$keepRecentCount` | `int` | 4 | Mensajes recientes a siempre mantener |
| `$tokenCounter` | `TokenCounter\|null` | null | Contador opcional |

### Configurar Resumidor

```php
public function setSummarizer(callable $summarizer): self
```

Establece el callback de resumen. Recibe array de mensajes y retorna string de resumen.

```php
$memory->setSummarizer(function (array $messages) use ($agent) {
    $text = '';
    foreach ($messages as $msg) {
        $text .= "[{$msg->getRole()}]: {$msg->getContent()}\n";
    }

    $response = $agent->chat("Resume esta conversacion en 2-3 oraciones:\n\n$text");
    return $response->getContent();
});
```

### Mensaje de Sistema y Resumen

```php
public function setSystemMessage($message): self  // Mensaje de sistema
public function getSystemMessage(): ?Message
public function setSummary(string $summary): self // Resumen manual
public function getSummary(): ?string
public function hasSummary(): bool
```

### Agregar Mensajes

```php
public function add($message): void              // Agrega y resume si necesario
public function addUserMessage(string $content, array $metadata = []): self
public function addAssistantMessage(string $content, array $metadata = []): self
```

### Obtener Mensajes

```php
public function getMessages(): array             // Sistema + resumen + recientes
public function getRecentMessages(): array       // Solo mensajes recientes
```

### Resumir

```php
public function forceSummarize(): bool           // Forzar resumen ahora
```

El resumen automatico ocurre cuando:
1. Un resumidor esta configurado (`setSummarizer()`)
2. Los tokens de mensajes recientes exceden `maxRecentTokens`

### Configuracion

```php
public function setMaxRecentTokens(int $maxTokens): self
public function setKeepRecentCount(int $count): self
```

### Estado

```php
public function getTokenCount(): int             // Total (sistema + resumen + recientes)
public function getRecentTokenCount(): int       // Solo recientes
public function getMessageCount(): int           // Cantidad de recientes
public function isEmpty(): bool
```

### Limpiar

```php
public function clear(): void                    // Limpia todo
public function clearConversation(): self       // Mantiene sistema, limpia resumen y recientes
```

### Ejemplo Completo

```php
use AgentPHP\Memory\SummaryMemory;
use AgentPHP\Core\AgentBuilder;

// Crear agente para resumir
$summarizer = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-3.5-turbo')
    ->build();

// Crear memoria con resumen
$memory = new SummaryMemory(
    maxRecentTokens: 1500,
    keepRecentCount: 4
);

$memory->setSystemMessage('Eres un asistente de soporte tecnico.');

// Configurar resumidor usando el agente
$memory->setSummarizer(function (array $messages) use ($summarizer) {
    $conversation = '';
    foreach ($messages as $msg) {
        $role = $msg->getRole() === 'user' ? 'Usuario' : 'Asistente';
        $conversation .= "$role: {$msg->getContent()}\n\n";
    }

    $response = $summarizer->chat(
        "Resume los puntos clave de esta conversacion de soporte:\n\n$conversation"
    );

    return $response->getContent();
});

// Simular conversacion larga
for ($i = 0; $i < 50; $i++) {
    $memory->addUserMessage("Pregunta del usuario $i sobre el problema...");
    $memory->addAssistantMessage("Respuesta detallada del asistente $i...");
}

// Los mensajes se resumen automaticamente
$messages = $memory->getMessages();
// [
//   Message(system, "Eres un asistente..."),
//   Message(system, "Previous conversation summary: ..."),  // Resumen
//   Message(user, "Pregunta 48..."),  // Ultimos 4 mensajes
//   Message(assistant, "Respuesta 48..."),
//   Message(user, "Pregunta 49..."),
//   Message(assistant, "Respuesta 49...")
// ]

echo "Tiene resumen: " . ($memory->hasSummary() ? 'Si' : 'No') . "\n";
echo "Resumen: " . $memory->getSummary() . "\n";
```

---

## InMemoryStore

**Ubicacion:** `src/Memory/InMemoryStore.php`

Almacenamiento simple de mensajes basado en array. Usado internamente por las otras memorias.

### Implementa

- `MemoryInterface`
- `Countable`
- `IteratorAggregate`
- `JsonSerializable`

### Constructor

```php
public function __construct(?TokenCounter $tokenCounter = null)
```

### Factory Method

```php
public static function fromArray(array $data, ?TokenCounter $tokenCounter = null): self
```

### Agregar Mensajes

```php
public function add($message): void              // Agrega uno
public function addMany(array $messages): void   // Agrega varios
```

### Obtener Mensajes

```php
public function getMessages(): array             // Todos
public function getLastN(int $count): array      // Ultimos N
public function getFirstN(int $count): array     // Primeros N
public function get(int $index): ?Message        // Por indice
public function first(): ?Message                // Primero
public function last(): ?Message                 // Ultimo
```

### Filtrar por Rol

```php
public function getByRole(string $role): array   // Por rol especifico
public function getUserMessages(): array         // Solo usuario
public function getAssistantMessages(): array    // Solo asistente
```

### Modificar

```php
public function clear(): void                    // Limpiar todo
public function removeLast(int $count = 1): array   // Eliminar ultimos
public function removeFirst(int $count = 1): array  // Eliminar primeros
public function replace(int $index, Message $message): bool  // Reemplazar
```

### Estado

```php
public function getTokenCount(): int             // Tokens estimados
public function isEmpty(): bool                  // Si vacio
public function count(): int                     // Cantidad (Countable)
```

### Ejemplo

```php
use AgentPHP\Memory\InMemoryStore;
use AgentPHP\Core\Message;

$store = new InMemoryStore();

$store->add(Message::user('Hola'));
$store->add(Message::assistant('Hola! Como estas?'));
$store->add(Message::user('Bien, gracias'));

echo "Total: " . count($store) . "\n";  // 3
echo "Tokens: " . $store->getTokenCount() . "\n";

// Iterar
foreach ($store as $message) {
    echo $message->getRole() . ": " . $message->getContent() . "\n";
}

// Obtener solo usuario
$userMessages = $store->getUserMessages();
```

---

## TokenCounter

**Ubicacion:** `src/Memory/TokenCounter.php`

Estima conteos de tokens para mensajes. Proporciona estimaciones aproximadas usando heuristicas.

### Constantes Internas

| Constante | Valor | Descripcion |
|-----------|-------|-------------|
| `DEFAULT_CHARS_PER_TOKEN` | 4 | Caracteres promedio por token |
| `MESSAGE_OVERHEAD` | 4 | Tokens extra por mensaje (rol, formato) |

### Constructor

```php
public function __construct(
    float $charsPerToken = 4.0,
    int $messageOverhead = 4
)
```

### Factory Methods por Proveedor

```php
public static function forOpenAI(): self     // 4.0 chars/token, 4 overhead
public static function forAnthropic(): self  // 3.5 chars/token, 3 overhead
public static function forGoogle(): self     // 4.0 chars/token, 4 overhead
```

**Ejemplo:**
```php
$counter = TokenCounter::forAnthropic();
```

### Contar Tokens

#### countString()

```php
public function countString(string $text): int
```

Cuenta tokens en un string.

```php
$tokens = $counter->countString('Este es un texto de prueba.');
```

---

#### countMessage()

```php
public function countMessage(Message $message): int
```

Cuenta tokens en un mensaje (incluye overhead).

---

#### countMessages()

```php
public function countMessages(array $messages): int
```

Cuenta tokens en array de mensajes.

```php
$messages = [
    Message::user('Pregunta'),
    Message::assistant('Respuesta')
];

$tokens = $counter->countMessages($messages);
```

---

#### countMessageArray()

```php
public function countMessageArray(array $messageArray): int
```

Cuenta tokens desde array raw (no objeto Message).

### Utilidades

#### getMessageCountWithinLimit()

```php
public function getMessageCountWithinLimit(array $messages, int $maxTokens): int
```

Estima cuantos mensajes caben en un limite de tokens (desde el final).

```php
$messages = [...]; // 100 mensajes
$fitCount = $counter->getMessageCountWithinLimit($messages, 4000);
// fitCount = 15 (los ultimos 15 mensajes caben en 4000 tokens)
```

---

#### estimateTokensFromChars()

```php
public function estimateTokensFromChars(int $charCount): int
```

Estima tokens dado un conteo de caracteres.

---

#### estimateCharsFromTokens()

```php
public function estimateCharsFromTokens(int $tokenCount): int
```

Estima caracteres dado un conteo de tokens.

### Getters

```php
public function getCharsPerToken(): float       // Ratio chars/token
public function getMessageOverhead(): int       // Overhead por mensaje
```

### Notas de Precision

Las estimaciones son aproximadas:
- El tokenizador real varia por modelo
- Caracteres especiales y codigo pueden variar
- Es util para planificacion pero no exacto

Para conteo exacto, usar el tokenizador del proveedor:
- OpenAI: `tiktoken`
- Anthropic: API de conteo
- Google: API de conteo

---

## Integracion con Agent

```php
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Memory\SlidingWindowMemory;

// Crear memoria con ventana de 4000 tokens
$memory = new SlidingWindowMemory(4000, 500);
$memory->setSystemMessage('Eres un asistente.');

// Crear agente con la memoria
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey)
    ->withMemory($memory)
    ->build();

// La memoria se usa automaticamente
$response1 = $agent->chat('Hola');
$response2 = $agent->chat('Cual fue mi primer mensaje?');
// El agente recuerda el contexto
```

## Comparacion de Memorias

| Caracteristica | ConversationMemory | SlidingWindowMemory | SummaryMemory |
|---------------|-------------------|---------------------|---------------|
| Almacena todo | Si | No (recorta) | Parcial (resume) |
| Limite de tokens | No | Si | Si (para recientes) |
| Preserva sistema | Si | Si | Si |
| Requiere LLM extra | No | No | Si (para resumir) |
| Uso recomendado | Chat corto | Chat largo | Chat muy largo |
| Costo de tokens | Alto | Controlado | Bajo |

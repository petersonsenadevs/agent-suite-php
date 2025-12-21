# API de Tools (Herramientas)

Documentacion completa del sistema de herramientas en AgentPHP SDK.

## Indice

- [ToolInterface](#toolinterface)
- [AbstractTool](#abstracttool)
- [ToolCall](#toolcall)
- [ToolResult](#toolresult)
- [ToolRegistry](#toolregistry)
- [ToolExecutor](#toolexecutor)
- [ToolSchemaBuilder](#toolschemabuilder)
- [ToolValidator](#toolvalidator)

---

## ToolInterface

**Ubicacion:** `src/Contracts/ToolInterface.php`

Interface que define el contrato que todas las herramientas deben implementar. Las herramientas son funciones que pueden ser llamadas por el LLM para realizar acciones especificas.

### Metodos

#### getName()

```php
public function getName(): string
```

Obtiene el nombre unico de la herramienta. Este nombre es usado por el LLM para identificar y llamar la herramienta.

**Retorna:** `string` - Nombre de la herramienta (ej: 'search', 'calculator', 'get_weather')

**Convenciones:**
- Debe ser minusculas
- Puede contener underscores
- Alfanumerico

---

#### getDescription()

```php
public function getDescription(): string
```

Obtiene una descripcion legible de lo que hace la herramienta. Esta descripcion se envia al LLM para ayudarlo a entender cuando usar la herramienta.

**Retorna:** `string` - Descripcion de la herramienta

---

#### getParameters()

```php
public function getParameters(): array
```

Obtiene el esquema de parametros para la herramienta. Retorna un array compatible con JSON Schema.

**Retorna:** `array` - JSON Schema para los parametros

**Ejemplo:**
```php
return [
    'type' => 'object',
    'properties' => [
        'query' => [
            'type' => 'string',
            'description' => 'La consulta de busqueda'
        ],
        'limit' => [
            'type' => 'integer',
            'description' => 'Numero maximo de resultados',
            'default' => 10
        ]
    ],
    'required' => ['query']
];
```

---

#### execute()

```php
public function execute(array $arguments): ToolResult
```

Ejecuta la herramienta con los argumentos dados.

**Parametros:**
| Nombre | Tipo | Descripcion |
|--------|------|-------------|
| `$arguments` | `array` | Argumentos validados contra el schema |

**Retorna:** `ToolResult` - Resultado de la ejecucion

**Excepciones:**
- `ToolException` - Si la ejecucion falla
- `ValidationException` - Si los argumentos son invalidos

---

#### requiresApproval()

```php
public function requiresApproval(): bool
```

Verifica si esta herramienta requiere aprobacion humana antes de ejecutarse.

**Retorna:** `bool` - `true` si requiere aprobacion

**Casos de uso:**
- Enviar correos electronicos
- Realizar compras
- Modificar datos sensibles
- Ejecutar comandos del sistema

---

## AbstractTool

**Ubicacion:** `src/Tools/AbstractTool.php`

Clase base abstracta para implementaciones de herramientas. Proporciona funcionalidad comun y valores por defecto sensatos.

### Propiedades Protegidas

| Propiedad | Tipo | Descripcion |
|-----------|------|-------------|
| `$name` | `string` | Nombre unico de la herramienta |
| `$description` | `string` | Descripcion legible |
| `$parameters` | `array` | JSON Schema para parametros |
| `$requiresApproval` | `bool` | Si requiere aprobacion (default: false) |

### Implementacion de una Herramienta

```php
<?php

use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Obtiene el clima actual para una ubicacion';
    protected bool $requiresApproval = false;

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('location', 'Nombre de la ciudad', required: true)
            ->addEnum('unit', 'Unidad de temperatura', ['celsius', 'fahrenheit'])
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $location = $arguments['location'];
        $unit = $arguments['unit'] ?? 'celsius';

        // Llamar a API de clima...
        return [
            'location' => $location,
            'temperature' => 22,
            'unit' => $unit,
            'condition' => 'soleado'
        ];
    }
}
```

### Metodo Abstracto: handle()

```php
abstract protected function handle(array $arguments): mixed
```

Maneja la logica real de ejecucion de la herramienta. Debes implementar este metodo en tu subclase.

**Parametros:**
| Nombre | Tipo | Descripcion |
|--------|------|-------------|
| `$arguments` | `array` | Argumentos validados |

**Retorna:** `mixed` - Resultado de la herramienta (se convierte automaticamente a ToolResult)

---

### Metodos de Conversion

#### toOpenAIFormat()

```php
public function toOpenAIFormat(): array
```

Convierte la herramienta al formato de OpenAI.

```php
// Salida:
[
    'type' => 'function',
    'function' => [
        'name' => 'get_weather',
        'description' => 'Obtiene el clima...',
        'parameters' => [...]
    ]
]
```

---

#### toAnthropicFormat()

```php
public function toAnthropicFormat(): array
```

Convierte la herramienta al formato de Anthropic.

```php
// Salida:
[
    'name' => 'get_weather',
    'description' => 'Obtiene el clima...',
    'input_schema' => [...]
]
```

---

#### toGoogleFormat()

```php
public function toGoogleFormat(): array
```

Convierte la herramienta al formato de Google.

```php
// Salida:
[
    'name' => 'get_weather',
    'description' => 'Obtiene el clima...',
    'parameters' => [...]
]
```

---

#### toProviderFormat()

```php
public function toProviderFormat(string $provider): array
```

Convierte al formato del proveedor especificado.

```php
$tool->toProviderFormat('openai');    // Formato OpenAI
$tool->toProviderFormat('anthropic'); // Formato Anthropic
$tool->toProviderFormat('google');    // Formato Google
```

---

### Metodos de Utilidad

```php
public function getRequiredParameters(): array    // Lista de parametros requeridos
public function getProperties(): array            // Propiedades del schema
public function isParameterRequired(string $name): bool  // Verifica si parametro es requerido
```

---

## ToolCall

**Ubicacion:** `src/Tools/ToolCall.php`

Representa una solicitud de llamada a herramienta del LLM. Cuando el LLM decide usar una herramienta, genera un ToolCall.

### Propiedades

| Propiedad | Tipo | Descripcion |
|-----------|------|-------------|
| `$id` | `string` | Identificador unico de la llamada |
| `$name` | `string` | Nombre de la herramienta a llamar |
| `$arguments` | `array` | Argumentos para pasar a la herramienta |
| `$type` | `string\|null` | Tipo de llamada (ej: 'function') |

### Constructor

```php
public function __construct(
    string $id,
    string $name,
    array $arguments = [],
    ?string $type = 'function'
)
```

**Excepciones:**
- `ValidationException` - Si id o name estan vacios

### Factory Methods

#### fromArray()

```php
public static function fromArray(array $data): self
```

Crea un ToolCall desde un array generico.

```php
$toolCall = ToolCall::fromArray([
    'id' => 'call_123',
    'name' => 'get_weather',
    'arguments' => ['location' => 'Madrid']
]);
```

---

#### fromOpenAIFormat()

```php
public static function fromOpenAIFormat(array $data): self
```

Crea un ToolCall desde el formato de respuesta de OpenAI.

```php
// Formato OpenAI de respuesta
$data = [
    'id' => 'call_abc123',
    'type' => 'function',
    'function' => [
        'name' => 'get_weather',
        'arguments' => '{"location": "Madrid"}'  // JSON string
    ]
];

$toolCall = ToolCall::fromOpenAIFormat($data);
```

---

#### fromAnthropicFormat()

```php
public static function fromAnthropicFormat(array $data): self
```

Crea un ToolCall desde el formato de respuesta de Anthropic.

```php
// Formato Anthropic de respuesta
$data = [
    'id' => 'toolu_123',
    'type' => 'tool_use',
    'name' => 'get_weather',
    'input' => ['location' => 'Madrid']  // Array, no JSON string
];

$toolCall = ToolCall::fromAnthropicFormat($data);
```

### Getters

```php
public function getId(): string              // ID de la llamada
public function getName(): string            // Nombre de la herramienta
public function getArguments(): array        // Todos los argumentos
public function getArgument(string $key, $default = null): mixed  // Argumento especifico
public function hasArgument(string $key): bool  // Verifica si existe argumento
public function getType(): ?string           // Tipo de llamada
```

### Metodos de Conversion

```php
public function toArray(): array           // A array generico
public function toOpenAIFormat(): array    // A formato OpenAI
public function toAnthropicFormat(): array // A formato Anthropic
```

**Ejemplo de Uso:**

```php
// Obtener tool calls de una respuesta
$response = $agent->chat('Cual es el clima en Madrid?');

if ($response->hasToolCalls()) {
    foreach ($response->getToolCalls() as $toolCall) {
        echo "Tool: " . $toolCall->getName() . "\n";
        echo "ID: " . $toolCall->getId() . "\n";
        echo "Location: " . $toolCall->getArgument('location') . "\n";
    }
}
```

---

## ToolResult

**Ubicacion:** `src/Tools/ToolResult.php`

Representa el resultado de ejecutar una herramienta. Encapsula el exito/fallo, los datos del resultado y mensajes de error.

### Propiedades

| Propiedad | Tipo | Descripcion |
|-----------|------|-------------|
| `$toolName` | `string` | Nombre de la herramienta ejecutada |
| `$toolCallId` | `string` | ID de la llamada respondida |
| `$result` | `mixed` | Datos del resultado |
| `$success` | `bool` | Si la ejecucion fue exitosa |
| `$error` | `string\|null` | Mensaje de error si fallo |
| `$metadata` | `array` | Metadatos adicionales |

### Factory Methods

#### success()

```php
public static function success(
    string $toolName,
    string $toolCallId,
    mixed $result,
    array $metadata = []
): self
```

Crea un resultado exitoso.

```php
$result = ToolResult::success(
    'get_weather',
    'call_123',
    ['temperature' => 22, 'condition' => 'soleado']
);
```

---

#### failure()

```php
public static function failure(
    string $toolName,
    string $toolCallId,
    string $error,
    array $metadata = []
): self
```

Crea un resultado fallido.

```php
$result = ToolResult::failure(
    'get_weather',
    'call_123',
    'Ciudad no encontrada'
);
```

---

#### fromToolCall()

```php
public static function fromToolCall(
    ToolCall $toolCall,
    mixed $result,
    array $metadata = []
): self
```

Crea un resultado exitoso desde un ToolCall.

```php
$result = ToolResult::fromToolCall($toolCall, $data);
```

---

#### failureFromToolCall()

```php
public static function failureFromToolCall(
    ToolCall $toolCall,
    string $error,
    array $metadata = []
): self
```

Crea un resultado fallido desde un ToolCall.

### Getters

```php
public function getToolName(): string      // Nombre de la herramienta
public function getToolCallId(): string    // ID de la llamada
public function getResult(): mixed         // Resultado (puede ser cualquier tipo)
public function getResultAsString(): string  // Resultado como string (serializa si es array)
public function isSuccess(): bool          // Si fue exitoso
public function isFailure(): bool          // Si fallo
public function getError(): ?string        // Mensaje de error
public function getMetadata(): array       // Metadatos
public function getMetadataValue(string $key, $default = null): mixed  // Valor especifico
```

### Conversion a Message

```php
public function toMessage(): Message
```

Convierte el resultado a un Message para anadir a la conversacion.

```php
$result = ToolResult::success('get_weather', 'call_123', ['temp' => 22]);
$message = $result->toMessage();

// Message::tool() con el contenido y tool_call_id
```

### Ejemplo de Uso Completo

```php
// En el flujo de ejecucion de herramientas
$toolCall = $response->getToolCalls()[0];

try {
    $weather = $weatherApi->get($toolCall->getArgument('location'));
    $result = ToolResult::success(
        $toolCall->getName(),
        $toolCall->getId(),
        $weather
    );
} catch (Exception $e) {
    $result = ToolResult::failure(
        $toolCall->getName(),
        $toolCall->getId(),
        $e->getMessage()
    );
}

// Anadir resultado a la memoria
$memory->addMessage($result->toMessage());
```

---

## ToolRegistry

**Ubicacion:** `src/Tools/ToolRegistry.php`

Registro para gestionar instancias de herramientas. Proporciona metodos para registrar, obtener y gestionar herramientas.

### Implementa

- `Countable` - Permite `count($registry)`
- `IteratorAggregate` - Permite `foreach ($registry as $tool)`

### Creacion

```php
// Crear vacio
$registry = new ToolRegistry();

// Crear desde array
$registry = ToolRegistry::fromArray([
    new WeatherTool(),
    new CalculatorTool(),
    new SearchTool(),
]);
```

### Metodos de Registro

#### register()

```php
public function register(ToolInterface $tool): self
```

Registra una herramienta. Lanza excepcion si ya existe una con el mismo nombre.

```php
$registry->register(new WeatherTool());
```

---

#### registerMany()

```php
public function registerMany(array $tools): self
```

Registra multiples herramientas.

```php
$registry->registerMany([
    new WeatherTool(),
    new CalculatorTool(),
]);
```

---

#### set()

```php
public function set(ToolInterface $tool): self
```

Registra o reemplaza una herramienta (sin lanzar excepcion si existe).

---

### Metodos de Acceso

```php
public function get(string $name): ToolInterface   // Obtiene por nombre (lanza si no existe)
public function has(string $name): bool            // Verifica si existe
public function all(): array                       // Todas las herramientas
public function names(): array                     // Todos los nombres
public function count(): int                       // Cantidad
public function isEmpty(): bool                    // Si esta vacio
```

### Metodos de Modificacion

```php
public function remove(string $name): self         // Elimina una herramienta
public function clear(): self                      // Elimina todas
```

### Metodos de Filtrado

#### getRequiringApproval()

```php
public function getRequiringApproval(): array
```

Obtiene herramientas que requieren aprobacion humana.

---

#### getNotRequiringApproval()

```php
public function getNotRequiringApproval(): array
```

Obtiene herramientas que NO requieren aprobacion.

---

#### filter()

```php
public function filter(callable $callback): self
```

Filtra herramientas con un callback. Retorna un nuevo registry.

```php
$safeTools = $registry->filter(fn($tool) => !$tool->requiresApproval());
```

---

#### map()

```php
public function map(callable $callback): array
```

Mapea herramientas con un callback.

```php
$names = $registry->map(fn($tool) => $tool->getName());
```

### Conversion a Formatos de Proveedor

```php
public function toDefinitions(string $format = 'openai'): array
public function toOpenAIFormat(): array
public function toAnthropicFormat(): array
public function toGoogleFormat(): array
```

**Ejemplo:**

```php
$registry = ToolRegistry::fromArray([new WeatherTool(), new SearchTool()]);

// Para OpenAI
$tools = $registry->toOpenAIFormat();
// [
//     ['type' => 'function', 'function' => [...]],
//     ['type' => 'function', 'function' => [...]]
// ]

// Para Anthropic
$tools = $registry->toAnthropicFormat();

// Para Google
$tools = $registry->toGoogleFormat();
```

### Merge de Registries

```php
public function merge(self $other, bool $override = false): self
```

Combina otro registry en este.

```php
$registry1->merge($registry2);           // Lanza si hay duplicados
$registry1->merge($registry2, true);     // Reemplaza duplicados
```

---

## ToolExecutor

**Ubicacion:** `src/Tools/ToolExecutor.php`

Ejecuta herramientas de forma segura con validacion y manejo de aprobacion.

### Constructor

```php
public function __construct(
    ToolRegistry $registry,
    ?ToolValidator $validator = null,
    ?HumanLoopInterface $humanLoop = null
)
```

### Factory Method

```php
public static function withTools(array $tools): self
```

Crea un executor con un nuevo registry.

```php
$executor = ToolExecutor::withTools([
    new WeatherTool(),
    new CalculatorTool(),
]);
```

### Metodos de Ejecucion

#### execute()

```php
public function execute(ToolCall $toolCall): ToolResult
```

Ejecuta una llamada a herramienta.

**Flujo:**
1. Verifica que la herramienta existe
2. Valida argumentos (si habilitado)
3. Solicita aprobacion (si requerida)
4. Ejecuta la herramienta
5. Retorna resultado

```php
$result = $executor->execute($toolCall);

if ($result->isSuccess()) {
    echo "Resultado: " . $result->getResultAsString();
} else {
    echo "Error: " . $result->getError();
}
```

---

#### executeMany()

```php
public function executeMany(array $toolCalls): array
```

Ejecuta multiples llamadas secuencialmente.

```php
$results = $executor->executeMany($response->getToolCalls());
```

---

#### executeManyParallel()

```php
public function executeManyParallel(array $toolCalls): array
```

Ejecuta multiples llamadas (preparado para ejecucion paralela futura).

---

#### executeByName()

```php
public function executeByName(
    string $toolName,
    array $arguments = [],
    ?string $callId = null
): ToolResult
```

Ejecuta una herramienta por nombre directamente.

```php
$result = $executor->executeByName('get_weather', [
    'location' => 'Madrid'
]);
```

### Configuracion

```php
public function setValidateArguments(bool $validate): self  // Habilitar/deshabilitar validacion
public function setSkipApproval(bool $skip): self           // Saltar aprobacion
public function setHumanLoop(?HumanLoopInterface $humanLoop): self  // Establecer handler
```

### Metodos de Verificacion

```php
public function canExecute(ToolCall $toolCall): bool     // Verifica si se puede ejecutar
public function getValidationErrors(ToolCall $toolCall): array  // Errores de validacion
public function getRegistry(): ToolRegistry              // Obtiene el registry
public function getValidator(): ToolValidator            // Obtiene el validador
```

### Ejemplo Completo

```php
use AgentPHP\Tools\ToolExecutor;
use AgentPHP\Tools\ToolRegistry;

// Crear executor
$executor = ToolExecutor::withTools([
    new WeatherTool(),
    new CalculatorTool(),
    new EmailTool(),  // Requiere aprobacion
]);

// Configurar
$executor->setValidateArguments(true);
$executor->setHumanLoop($approvalHandler);

// En el loop de agente
$response = $agent->chat($userMessage);

if ($response->hasToolCalls()) {
    $results = [];

    foreach ($response->getToolCalls() as $toolCall) {
        // Verificar antes de ejecutar
        if (!$executor->canExecute($toolCall)) {
            $errors = $executor->getValidationErrors($toolCall);
            // Manejar errores...
            continue;
        }

        $results[] = $executor->execute($toolCall);
    }

    // Procesar resultados...
}
```

---

## ToolSchemaBuilder

**Ubicacion:** `src/Tools/ToolSchemaBuilder.php`

Builder fluido para crear definiciones de parametros JSON Schema para herramientas.

### Creacion

```php
$schema = ToolSchemaBuilder::create()
    ->addString('query', 'La consulta de busqueda', required: true)
    ->addInteger('limit', 'Numero de resultados', maximum: 100)
    ->build();
```

### Metodos para Agregar Propiedades

#### addString()

```php
public function addString(
    string $name,
    string $description,
    bool $required = false,
    ?string $default = null
): self
```

Agrega una propiedad string.

```php
->addString('name', 'Nombre del usuario', required: true)
->addString('title', 'Titulo opcional', default: 'Sr.')
```

---

#### addEnum()

```php
public function addEnum(
    string $name,
    string $description,
    array $enum,
    bool $required = false
): self
```

Agrega una propiedad string con valores permitidos.

```php
->addEnum('unit', 'Unidad de temperatura', ['celsius', 'fahrenheit'], required: true)
->addEnum('status', 'Estado', ['pending', 'active', 'completed'])
```

---

#### addInteger()

```php
public function addInteger(
    string $name,
    string $description,
    bool $required = false,
    ?int $minimum = null,
    ?int $maximum = null,
    ?int $default = null
): self
```

Agrega una propiedad entero.

```php
->addInteger('age', 'Edad del usuario', minimum: 0, maximum: 150)
->addInteger('limit', 'Limite de resultados', default: 10, maximum: 100)
```

---

#### addNumber()

```php
public function addNumber(
    string $name,
    string $description,
    bool $required = false,
    ?float $minimum = null,
    ?float $maximum = null,
    ?float $default = null
): self
```

Agrega una propiedad numero (float).

```php
->addNumber('price', 'Precio del producto', minimum: 0.0)
->addNumber('rating', 'Puntuacion', minimum: 0.0, maximum: 5.0)
```

---

#### addBoolean()

```php
public function addBoolean(
    string $name,
    string $description,
    bool $required = false,
    ?bool $default = null
): self
```

Agrega una propiedad boolean.

```php
->addBoolean('active', 'Si esta activo', default: true)
->addBoolean('verified', 'Si esta verificado', required: true)
```

---

#### addArray()

```php
public function addArray(
    string $name,
    string $description,
    array $items,
    bool $required = false,
    ?int $minItems = null,
    ?int $maxItems = null
): self
```

Agrega una propiedad array.

```php
->addArray('tags', 'Etiquetas', ['type' => 'string'], minItems: 1)
->addArray('scores', 'Puntuaciones', ['type' => 'number'], maxItems: 10)
```

---

#### addStringArray()

```php
public function addStringArray(
    string $name,
    string $description,
    bool $required = false,
    ?int $minItems = null,
    ?int $maxItems = null
): self
```

Atajo para array de strings.

```php
->addStringArray('emails', 'Lista de correos', required: true, minItems: 1)
```

---

#### addObject()

```php
public function addObject(
    string $name,
    string $description,
    array $properties,
    array $required_ = [],
    bool $required = false
): self
```

Agrega una propiedad objeto.

```php
->addObject('address', 'Direccion', [
    'street' => ['type' => 'string', 'description' => 'Calle'],
    'city' => ['type' => 'string', 'description' => 'Ciudad'],
    'zip' => ['type' => 'string', 'description' => 'Codigo postal']
], required_: ['street', 'city'])
```

---

#### addNestedObject()

```php
public function addNestedObject(
    string $name,
    string $description,
    ToolSchemaBuilder $builder,
    bool $required = false
): self
```

Agrega un objeto anidado usando otro builder.

```php
$addressBuilder = ToolSchemaBuilder::create()
    ->addString('street', 'Calle', required: true)
    ->addString('city', 'Ciudad', required: true)
    ->addString('zip', 'Codigo postal');

$mainBuilder = ToolSchemaBuilder::create()
    ->addString('name', 'Nombre', required: true)
    ->addNestedObject('address', 'Direccion del usuario', $addressBuilder, required: true);
```

---

#### addProperty()

```php
public function addProperty(string $name, array $schema, bool $required = false): self
```

Agrega una propiedad con schema raw.

```php
->addProperty('custom', [
    'type' => 'string',
    'pattern' => '^[A-Z]{3}$',
    'description' => 'Codigo de 3 letras'
], required: true)
```

### Metodos Estaticos para Items

Para usar con `addArray()`:

```php
ToolSchemaBuilder::stringItem(?string $description = null): array
ToolSchemaBuilder::integerItem(?string $description = null): array
ToolSchemaBuilder::numberItem(?string $description = null): array
ToolSchemaBuilder::objectItem(array $properties, array $required = [], ?string $description = null): array
```

**Ejemplo:**
```php
->addArray('users', 'Lista de usuarios',
    ToolSchemaBuilder::objectItem([
        'name' => ['type' => 'string'],
        'age' => ['type' => 'integer']
    ], ['name'])
)
```

### Otros Metodos

```php
public function additionalProperties(bool $allowed): self  // Permitir propiedades adicionales
public function build(): array                             // Construir schema final
public function reset(): self                              // Reiniciar builder
```

### Ejemplo Completo

```php
use AgentPHP\Tools\ToolSchemaBuilder;

class SearchTool extends AbstractTool
{
    protected string $name = 'search';
    protected string $description = 'Busca informacion en la web';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('query', 'Termino de busqueda', required: true)
            ->addInteger('limit', 'Numero de resultados', default: 10, minimum: 1, maximum: 50)
            ->addEnum('type', 'Tipo de busqueda', ['web', 'images', 'news'])
            ->addBoolean('safe', 'Busqueda segura', default: true)
            ->addStringArray('domains', 'Dominios a incluir')
            ->additionalProperties(false)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        // Implementacion...
    }
}
```

---

## ToolValidator

**Ubicacion:** `src/Tools/ToolValidator.php`

Valida argumentos de herramientas contra JSON Schema.

### Metodos Principales

#### validate()

```php
public function validate(ToolInterface $tool, array $arguments): bool
```

Valida argumentos contra el schema de una herramienta. Lanza excepcion si falla.

```php
$validator = new ToolValidator();

try {
    $validator->validate($weatherTool, ['location' => 'Madrid']);
    // Argumentos validos
} catch (ValidationException $e) {
    echo "Error: " . $e->getMessage();
}
```

---

#### isValid()

```php
public function isValid(ToolInterface $tool, array $arguments): bool
```

Valida sin lanzar excepcion.

```php
if ($validator->isValid($tool, $arguments)) {
    // Proceder...
}
```

---

#### getErrors()

```php
public function getErrors(): array
```

Obtiene errores de la ultima validacion.

```php
if (!$validator->isValid($tool, $arguments)) {
    $errors = $validator->getErrors();
    foreach ($errors as $error) {
        echo "- $error\n";
    }
}
```

---

#### validateAgainstSchema()

```php
public function validateAgainstSchema(array $arguments, array $schema, string $path = ''): bool
```

Valida directamente contra un schema (sin necesidad de un objeto tool).

### Validaciones Soportadas

| Tipo | Validaciones |
|------|-------------|
| **Campos** | `required`, `additionalProperties` |
| **String** | `type`, `minLength`, `maxLength`, `pattern`, `format`, `enum` |
| **Number/Integer** | `type`, `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `multipleOf` |
| **Boolean** | `type` |
| **Array** | `type`, `items`, `minItems`, `maxItems`, `uniqueItems` |
| **Object** | `type`, `properties`, `required` |
| **Nullable** | `nullable`, `type: ['string', 'null']` |

### Formatos Soportados

| Formato | Descripcion |
|---------|-------------|
| `email` | Direccion de correo valida |
| `uri` / `url` | URL valida |
| `date` | Fecha (Y-m-d) |
| `date-time` | ISO 8601 datetime |
| `time` | Hora (H:i:s) |
| `uuid` | UUID valido |
| `ipv4` | Direccion IPv4 |
| `ipv6` | Direccion IPv6 |

### Ejemplo de Validacion

```php
$schema = [
    'type' => 'object',
    'properties' => [
        'email' => [
            'type' => 'string',
            'format' => 'email',
            'description' => 'Correo electronico'
        ],
        'age' => [
            'type' => 'integer',
            'minimum' => 0,
            'maximum' => 150
        ],
        'tags' => [
            'type' => 'array',
            'items' => ['type' => 'string'],
            'minItems' => 1,
            'uniqueItems' => true
        ]
    ],
    'required' => ['email']
];

$validator = new ToolValidator();

// Valido
$validator->validateAgainstSchema([
    'email' => 'user@example.com',
    'age' => 25,
    'tags' => ['php', 'ai']
], $schema);

// Invalido - multiples errores
$validator->validateAgainstSchema([
    'email' => 'invalid-email',  // Formato invalido
    'age' => 200,                // Excede maximum
    'tags' => ['php', 'php']     // No unicos
], $schema);

print_r($validator->getErrors());
// [
//   'Field "email" must be a valid email',
//   'Field "age" must be at most 150',
//   'Field "tags" must contain unique items'
// ]
```

---

## Flujo Completo de Herramientas

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

// 1. Definir herramienta
class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza calculos matematicos';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addNumber('a', 'Primer numero', required: true)
            ->addNumber('b', 'Segundo numero', required: true)
            ->addEnum('operation', 'Operacion', ['add', 'subtract', 'multiply', 'divide'], required: true)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $a = $arguments['a'];
        $b = $arguments['b'];

        $result = match ($arguments['operation']) {
            'add' => $a + $b,
            'subtract' => $a - $b,
            'multiply' => $a * $b,
            'divide' => $b != 0 ? $a / $b : 'Error: Division por cero',
        };

        return ['result' => $result, 'expression' => "{$a} {$arguments['operation']} {$b}"];
    }
}

// 2. Crear agente con herramienta
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTool(new CalculatorTool())
    ->build();

// 3. Enviar mensaje - el agente usara la herramienta automaticamente
$response = $agent->chat('Cuanto es 15 * 7?');
echo $response->getContent();
// "El resultado de 15 * 7 es 105."

// 4. Acceder a los tool calls (si quieres ver que paso internamente)
// Durante el procesamiento, el agente:
// - Recibio tool call: calculator(a=15, b=7, operation='multiply')
// - Ejecuto la herramienta
// - Obtuvo resultado: {result: 105}
// - Genero respuesta final
```

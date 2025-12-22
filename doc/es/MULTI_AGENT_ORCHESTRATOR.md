# MultiAgentOrchestrator - Sistema Multi-Agentes

## Tabla de Contenidos

1. [Introduccion](#introduccion)
2. [Conceptos Clave](#conceptos-clave)
3. [Instalacion y Configuracion](#instalacion-y-configuracion)
4. [Estrategias de Enrutamiento](#estrategias-de-enrutamiento)
5. [API Completa](#api-completa)
6. [Callbacks y Eventos](#callbacks-y-eventos)
7. [Historial y Estadisticas](#historial-y-estadisticas)
8. [Patrones de Uso](#patrones-de-uso)
9. [Mejores Practicas](#mejores-practicas)

---

## Introduccion

El `MultiAgentOrchestrator` es el componente central para coordinar multiples agentes en el SDK AgentPHP. Permite distribuir solicitudes entre varios agentes utilizando diferentes estrategias de enrutamiento, facilitando la construccion de sistemas complejos de IA.

### Casos de Uso

- **Soporte Multilingue**: Diferentes agentes para distintos idiomas
- **Especializacion por Dominio**: Agentes especializados en areas especificas (ventas, soporte tecnico, legal)
- **Balanceo de Carga**: Distribuir solicitudes entre multiples instancias
- **Flujos de Trabajo Complejos**: Encadenar agentes para procesamiento secuencial
- **Comparacion de Modelos**: Ejecutar el mismo prompt en multiples proveedores
- **Escalabilidad**: Gestionar multiples agentes con diferentes configuraciones

---

## Conceptos Clave

### Agente
Una instancia de `Agent` con su propia configuracion, herramientas, memoria y proveedor LLM.

### Estrategia de Enrutamiento
El algoritmo que determina que agente procesara cada solicitud.

### Clasificacion
Etiquetas asignadas a agentes para enrutamiento basado en intencion.

### Handoff
Transferencia explicita de una conversacion de un agente a otro.

---

## Instalacion y Configuracion

### Creacion Basica

```php
use AgentPHP\Core\MultiAgentOrchestrator;
use AgentPHP\Core\AgentBuilder;

// Crear el orquestador
$orchestrator = MultiAgentOrchestrator::create('mi-orquestador');

// Crear agentes
$agentVentas = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('agente-ventas')
    ->withSystemPrompt('Eres un experto en ventas.')
    ->build();

$agentSoporte = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('agente-soporte')
    ->withSystemPrompt('Eres un experto en soporte tecnico.')
    ->build();

// Registrar agentes
$orchestrator->register($agentVentas, 'ventas');
$orchestrator->register($agentSoporte, 'soporte');
```

### Registro Multiple

```php
$orchestrator->registerMany([
    'ventas' => $agentVentas,
    'soporte' => $agentSoporte,
    'general' => $agentGeneral,
]);
```

### Con Clasificaciones

```php
$orchestrator->register(
    $agentVentas,
    'ventas',
    ['precio', 'compra', 'descuento', 'producto']
);

$orchestrator->register(
    $agentSoporte,
    'soporte',
    ['error', 'problema', 'ayuda', 'bug']
);
```

---

## Estrategias de Enrutamiento

### 1. Round Robin (Por Defecto)

Distribuye solicitudes secuencialmente entre todos los agentes registrados.

```php
$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_ROUND_ROBIN);

// Solicitud 1 -> Agente A
// Solicitud 2 -> Agente B
// Solicitud 3 -> Agente C
// Solicitud 4 -> Agente A (vuelta al inicio)
```

### 2. Random (Aleatorio)

Selecciona un agente aleatorio para cada solicitud.

```php
$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_RANDOM);
```

### 3. Classifier (Clasificador)

Enruta basandose en una funcion clasificadora que analiza el input.

```php
$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER);

// Definir clasificador
$orchestrator->setClassifier(function (string $input): string {
    $input = strtolower($input);

    if (strpos($input, 'precio') !== false || strpos($input, 'comprar') !== false) {
        return 'ventas';
    }

    if (strpos($input, 'error') !== false || strpos($input, 'problema') !== false) {
        return 'soporte';
    }

    return 'general';
});

// Asignar clasificaciones a agentes
$orchestrator->register($agentVentas, 'ventas', ['ventas']);
$orchestrator->register($agentSoporte, 'soporte', ['soporte']);
$orchestrator->register($agentGeneral, 'general', ['general']);
```

### 4. Sequential (Secuencial)

Ejecuta todos los agentes en secuencia, pasando la salida de uno como entrada del siguiente.

```php
$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_SEQUENTIAL);

// El resultado de cada agente alimenta al siguiente
$responses = $orchestrator->chatSequential('Analiza este texto');

foreach ($responses as $agentName => $response) {
    echo "{$agentName}: {$response->getContent()}\n";
}
```

### 5. Parallel (Paralelo)

Ejecuta todos los agentes simultaneamente con la misma entrada.

```php
$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

// Todos los agentes procesan la misma entrada
$responses = $orchestrator->chatParallel('Cual es el sentido de la vida?');

foreach ($responses as $agentName => $response) {
    echo "{$agentName}: {$response->getContent()}\n";
}
```

### 6. Custom (Personalizado)

Define tu propia logica de enrutamiento.

```php
$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_CUSTOM);

$orchestrator->setCustomRouter(function (string $input, array $agents) {
    // Logica personalizada para seleccionar agente

    // Puede retornar un Agent directamente
    if (strlen($input) > 500) {
        return $agents['agente-largo'];
    }

    // O retornar el nombre del agente
    if (str_contains($input, 'urgente')) {
        return 'agente-prioritario';
    }

    // Por defecto
    return $agents['general'];
});
```

---

## API Completa

### Constructor y Factory

```php
// Constructor
$orchestrator = new MultiAgentOrchestrator('nombre');

// Factory method
$orchestrator = MultiAgentOrchestrator::create('nombre');
```

### Gestion de Agentes

```php
// Registrar un agente
$orchestrator->register(Agent $agent, ?string $name = null, array $classifications = []);

// Registrar multiples agentes
$orchestrator->registerMany(array $agents);

// Eliminar un agente
$orchestrator->unregister(string $name);

// Obtener un agente por nombre
$agent = $orchestrator->get('nombre');

// Verificar si existe un agente
$exists = $orchestrator->has('nombre');

// Obtener todos los agentes
$agents = $orchestrator->getAgents();

// Obtener nombres de agentes
$names = $orchestrator->getAgentNames();

// Contar agentes
$count = $orchestrator->count();

// Verificar si esta vacio
$isEmpty = $orchestrator->isEmpty();
```

### Estrategias y Enrutamiento

```php
// Establecer estrategia
$orchestrator->setStrategy(string $strategy);

// Obtener estrategia actual
$strategy = $orchestrator->getStrategy();

// Establecer router personalizado
$orchestrator->setCustomRouter(callable $router);

// Establecer clasificador
$orchestrator->setClassifier(callable $classifier);

// Establecer agente por defecto
$orchestrator->setDefaultAgent(Agent|string $agent);
```

### Comunicacion

```php
// Chat simple (usa estrategia configurada)
$response = $orchestrator->chat(string $input, array $options = []);

// Ejecucion secuencial
$responses = $orchestrator->chatSequential(string $input, array $options = []);

// Ejecucion paralela
$responses = $orchestrator->chatParallel(string $input, array $options = []);

// Handoff entre agentes
$response = $orchestrator->handoff(
    string $fromAgent,
    string $toAgent,
    string $input,
    array $context = []
);
```

### Historial y Estadisticas

```php
// Obtener historial
$history = $orchestrator->getHistory();

// Limpiar historial
$orchestrator->clearHistory();

// Configurar tracking de historial
$orchestrator->setTrackHistory(bool $track);

// Establecer tamano maximo de historial
$orchestrator->setMaxHistorySize(int $size);

// Obtener estadisticas
$stats = $orchestrator->getStatistics();

// Reset completo
$orchestrator->resetAll();
```

### Serializacion

```php
// Convertir a array
$array = $orchestrator->toArray();

// JSON serialization
$json = json_encode($orchestrator);
```

---

## Callbacks y Eventos

El orquestador soporta varios eventos para monitorear y reaccionar a operaciones.

### Eventos Disponibles

| Evento | Descripcion | Parametros |
|--------|-------------|------------|
| `before_route` | Antes de enrutar una solicitud | `$input`, `$options` |
| `after_route` | Despues de obtener respuesta | `$input`, `$response`, `$agentName` |
| `on_handoff` | Cuando ocurre un handoff | `$fromAgent`, `$toAgent`, `$input`, `$context` |
| `on_error` | Cuando ocurre un error | `$exception` |

### Registro de Callbacks

```php
// Registrar callback para evento
$orchestrator->on('before_route', function (string $input, array $options) {
    echo "Enrutando solicitud: {$input}\n";
});

$orchestrator->on('after_route', function (string $input, $response, string $agentName) {
    echo "Agente {$agentName} respondio\n";
});

$orchestrator->on('on_handoff', function (string $from, string $to, string $input, array $context) {
    echo "Handoff de {$from} a {$to}\n";
});

$orchestrator->on('on_error', function (Throwable $e) {
    error_log("Error: " . $e->getMessage());
});
```

---

## Historial y Estadisticas

### Estructura del Historial

Cada entrada del historial contiene:

```php
[
    'timestamp' => 1703123456,
    'agent' => 'nombre-agente',
    'input' => 'mensaje del usuario',
    'response' => 'respuesta del agente',
    'usage' => [
        'prompt_tokens' => 50,
        'completion_tokens' => 100,
        'total_tokens' => 150,
    ],
]
```

### Estadisticas

```php
$stats = $orchestrator->getStatistics();

// Resultado:
[
    'total_agents' => 3,
    'total_requests' => 150,
    'agents' => [
        'ventas' => [
            'requests' => 60,
            'tools' => 3,
        ],
        'soporte' => [
            'requests' => 70,
            'tools' => 5,
        ],
        'general' => [
            'requests' => 20,
            'tools' => 0,
        ],
    ],
]
```

---

## Patrones de Uso

### Patron 1: Router de Soporte

```php
$orchestrator = MultiAgentOrchestrator::create('soporte-router')
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER);

$orchestrator->setClassifier(function (string $input): string {
    // Usar un LLM para clasificar
    $classifier = AgentBuilder::create()
        ->withOpenAI($apiKey, 'gpt-4o-mini')
        ->withSystemPrompt('Clasifica el mensaje. Responde solo: tecnico, facturacion, o general')
        ->build();

    return trim($classifier->chat($input)->getContent());
});

$orchestrator->register($agentTecnico, 'tecnico', ['tecnico']);
$orchestrator->register($agentFacturacion, 'facturacion', ['facturacion']);
$orchestrator->register($agentGeneral, 'general', ['general']);
```

### Patron 2: Pipeline de Procesamiento

```php
// Agentes en secuencia para procesar texto
$analizador = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('Analiza el texto y extrae puntos clave.')
    ->build();

$resumidor = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('Resume los puntos clave en 3 oraciones.')
    ->build();

$traductor = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('Traduce al espanol.')
    ->build();

$orchestrator = MultiAgentOrchestrator::create('pipeline')
    ->registerMany([
        'analizar' => $analizador,
        'resumir' => $resumidor,
        'traducir' => $traductor,
    ])
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_SEQUENTIAL);

$responses = $orchestrator->chatSequential($textoLargo);
$resultadoFinal = end($responses)->getContent();
```

### Patron 3: Comparacion de Modelos

```php
$orchestrator = MultiAgentOrchestrator::create('comparador');

$orchestrator->registerMany([
    'gpt4' => AgentBuilder::create()
        ->withOpenAI($apiKey, 'gpt-4')
        ->build(),

    'claude' => AgentBuilder::create()
        ->withAnthropic($anthropicKey, 'claude-3-sonnet-20240229')
        ->build(),

    'gemini' => AgentBuilder::create()
        ->withGoogle($googleKey, 'gemini-pro')
        ->build(),
]);

$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

$responses = $orchestrator->chatParallel('Explica la teoria de la relatividad');

foreach ($responses as $model => $response) {
    echo "=== {$model} ===\n";
    echo $response->getContent() . "\n\n";
}
```

### Patron 4: Escalamiento con Handoff

```php
$orchestrator = MultiAgentOrchestrator::create('escalamiento');

$orchestrator->registerMany([
    'nivel1' => $agentNivel1,
    'nivel2' => $agentNivel2,
    'supervisor' => $agentSupervisor,
]);

$orchestrator->on('after_route', function ($input, $response, $agent) use ($orchestrator) {
    // Escalar si la respuesta indica incertidumbre
    if (str_contains(strtolower($response->getContent()), 'no estoy seguro')) {
        $nextLevel = match ($agent) {
            'nivel1' => 'nivel2',
            'nivel2' => 'supervisor',
            default => null,
        };

        if ($nextLevel) {
            return $orchestrator->handoff($agent, $nextLevel, $input);
        }
    }
});
```

---

## Mejores Practicas

### 1. Nomenclatura Clara

```php
// Bueno
$orchestrator->register($agent, 'soporte-tecnico-l1');
$orchestrator->register($agent, 'ventas-enterprise');

// Evitar
$orchestrator->register($agent, 'agent1');
$orchestrator->register($agent, 'a');
```

### 2. Agente por Defecto

Siempre configure un agente por defecto para manejar casos no clasificados:

```php
$orchestrator->setDefaultAgent('general');
```

### 3. Limitar Historial

Para aplicaciones de alto volumen:

```php
$orchestrator->setMaxHistorySize(1000);
// O desactivar si no es necesario
$orchestrator->setTrackHistory(false);
```

### 4. Manejo de Errores

```php
$orchestrator->on('on_error', function (Throwable $e) {
    // Loguear el error
    error_log($e->getMessage());

    // Notificar si es critico
    if ($e instanceof CriticalException) {
        notifyAdmin($e);
    }
});
```

### 5. Monitoreo

```php
$orchestrator->on('after_route', function ($input, $response, $agentName) {
    // Metricas
    $metrics->increment("agent.{$agentName}.requests");
    $metrics->timing("agent.{$agentName}.response_time", $duration);

    // Tokens
    if ($usage = $response->getUsage()) {
        $metrics->increment("tokens.total", $usage->getTotalTokens());
    }
});
```

### 6. Testing

```php
// Crear mocks para testing
$mockAgent = $this->createMock(Agent::class);
$mockAgent->method('chat')->willReturn(Response::text('Test response'));

$orchestrator = MultiAgentOrchestrator::create('test');
$orchestrator->register($mockAgent, 'test-agent');

$response = $orchestrator->chat('test input');
$this->assertEquals('Test response', $response->getContent());
```

---

## Constantes de Estrategia

```php
MultiAgentOrchestrator::STRATEGY_ROUND_ROBIN  // 'round_robin'
MultiAgentOrchestrator::STRATEGY_RANDOM       // 'random'
MultiAgentOrchestrator::STRATEGY_CLASSIFIER   // 'classifier'
MultiAgentOrchestrator::STRATEGY_SEQUENTIAL   // 'sequential'
MultiAgentOrchestrator::STRATEGY_PARALLEL     // 'parallel'
MultiAgentOrchestrator::STRATEGY_CUSTOM       // 'custom'
```

---

## Ver Tambien

- [Documentacion de Agent](./api/CORE.md)
- [Documentacion de AgentBuilder](./api/CORE.md#agentbuilder)
- [Ejemplos Legacy](../../examples/legacy/)

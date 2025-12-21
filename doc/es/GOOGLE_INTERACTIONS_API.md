# API de Interacciones de Google Gemini

## Vision General

La API de Interacciones es la nueva interfaz unificada de Google para interactuar con modelos y agentes Gemini. Proporciona capacidades mejoradas sobre la API tradicional `generateContent`, incluyendo:

- **Conversaciones con Estado**: Estado de conversacion del lado del servidor con `previous_interaction_id`
- **Herramientas Integradas**: Google Search, Ejecucion de Codigo, Contexto de URL
- **Agentes**: Agente de Investigacion Profunda para tareas complejas
- **Soporte MCP**: Model Context Protocol para integracion de herramientas externas
- **Multimodal**: Imagenes, audio, video y documentos

> **Nota**: La API de Interacciones esta en beta. Las caracteristicas pueden cambiar.

## Inicio Rapido

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withGoogleInteractions($apiKey, 'gemini-2.5-flash')
    ->withSystemPrompt('Eres un asistente util.')
    ->build();

$response = $agent->chat('Hola, como estas?');
echo $response->getContent();
```

## Modelos Disponibles

| Modelo | Descripcion |
|--------|-------------|
| `gemini-2.5-flash` | Rapido, economico (por defecto) |
| `gemini-2.5-pro` | Mas capaz |
| `gemini-2.5-flash-lite` | El mas rapido, el mas economico |
| `gemini-3-flash-preview` | Ultima preview de Flash |
| `gemini-3-pro-preview` | Ultima preview de Pro |

## Opciones de Configuracion

### Configuracion Basica

```php
$agent = AgentBuilder::create()
    ->withGoogleInteractions($apiKey, 'gemini-2.5-flash')
    ->withSystemPrompt('Eres un asistente util.')
    ->withTemperature(0.7)        // 0.0 - 2.0
    ->withMaxTokens(1000)         // Tokens maximos de salida
    ->build();
```

### Usar el Proveedor Directamente

Para caracteristicas avanzadas, usa el proveedor directamente:

```php
use AgentPHP\Providers\GoogleInteractionsProvider;
use AgentPHP\Core\AgentBuilder;

$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');

// Configurar herramientas integradas
$provider->withGoogleSearch();    // Habilitar Google Search
$provider->withCodeExecution();   // Habilitar ejecucion de codigo
$provider->withUrlContext();      // Habilitar contexto de URL

// Habilitar modo con estado
$provider->withStatefulMode(true);

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->withSystemPrompt('Eres un asistente de investigacion.')
    ->build();
```

## Herramientas Integradas

### Google Search

Permite al modelo buscar en la web informacion actual:

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withGoogleSearch();

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();

$response = $agent->chat('Cuales son las ultimas noticias sobre IA?');
// El modelo buscara en Google y sintetizara los resultados
```

### Ejecucion de Codigo

Habilita al modelo para escribir y ejecutar codigo Python:

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withCodeExecution();

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();

$response = $agent->chat('Calcula el numero 50 de Fibonacci');
// El modelo escribira y ejecutara codigo Python para calcular la respuesta
```

### Contexto de URL

Permite al modelo obtener y analizar contenido web:

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withUrlContext();

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();

$response = $agent->chat('Resume el contenido de https://example.com');
// El modelo obtendra la URL y resumira su contenido
```

### Combinar Multiples Herramientas Integradas

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider
    ->withGoogleSearch()
    ->withCodeExecution()
    ->withUrlContext();

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();
```

## Conversaciones con Estado

La API de Interacciones soporta estado de conversacion del lado del servidor, eliminando la necesidad de enviar el historial completo de conversacion:

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withStatefulMode(true);

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();

// Primer mensaje
$response = $agent->chat('Mi nombre es Alicia y me encanta PHP.');
$interactionId = $provider->getLastInteractionId();
echo "ID de Interaccion: $interactionId\n";

// Segundo mensaje - el servidor recuerda el contexto
$response = $agent->chat('Cual es mi nombre?');
echo $response->getContent(); // "Tu nombre es Alicia"

// Reiniciar conversacion si es necesario
$provider->resetConversation();
```

### Reanudar una Conversacion

```php
// Mas tarde, reanudar desde una interaccion anterior
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withStatefulMode(true);
$provider->setPreviousInteractionId($savedInteractionId);

$response = $provider->chat([
    ['role' => 'user', 'content' => 'Continua nuestra conversacion']
]);
```

## Herramientas de Funcion Personalizadas

Tambien puedes usar herramientas de funcion personalizadas junto con las herramientas integradas:

```php
use AgentPHP\Tools\AbstractTool;

class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Obtiene el clima para una ubicacion';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'location' => [
                'type' => 'string',
                'description' => 'El nombre de la ciudad'
            ]
        ],
        'required' => ['location']
    ];

    protected function handle(array $arguments): string
    {
        $location = $arguments['location'];
        // Tu logica de API del clima aqui
        return "El clima en $location es soleado, 25C";
    }
}

$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withGoogleSearch(); // Tambien agregar Google Search

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->withTools([new WeatherTool()])
    ->build();

$response = $agent->chat('Cual es el clima en Paris?');
```

## Nivel de Pensamiento

Controla la profundidad de razonamiento del modelo:

```php
$agent = AgentBuilder::create()
    ->withGoogleInteractions($apiKey, 'gemini-2.5-flash')
    ->build();

// A traves de opciones
$response = $agent->chat('Resuelve este problema complejo', [
    'thinking_level' => 'high'  // minimal, low, medium, high
]);
```

| Nivel | Descripcion | Mejor Para |
|-------|-------------|------------|
| `minimal` | Razonamiento minimo | Consultas simples, chat |
| `low` | Razonamiento ligero | Instrucciones, tareas basicas |
| `medium` | Equilibrado | La mayoria de tareas |
| `high` | Razonamiento profundo | Problemas complejos |

## Salida Estructurada (JSON Schema)

Obtener respuestas JSON estructuradas:

```php
$response = $agent->chat('Lista 3 lenguajes de programacion', [
    'response_format' => [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'year' => ['type' => 'integer']
                    ]
                ]
            ]
        ]
    ]
]);
```

## Comparacion: generateContent vs API de Interacciones

| Caracteristica | generateContent (antigua) | API de Interacciones (nueva) |
|----------------|--------------------------|------------------------------|
| Endpoint | `/models/{model}:generateContent` | `/interactions` |
| Estado | Gestionado por cliente | Opcion gestionada por servidor |
| Herramientas Integradas | No | Google Search, Ejecucion de Codigo, URL |
| Agentes | No | Investigacion Profunda, etc. |
| MCP | No | Soportado |
| Prompt del Sistema | `systemInstruction` | `system_instruction` |

## Manejo de Errores

```php
use AgentPHP\Exceptions\ProviderException;

try {
    $response = $agent->chat('Tu consulta');
} catch (ProviderException $e) {
    echo "Error: " . $e->getMessage();
    echo "Proveedor: " . $e->getProvider();
    echo "Estado: " . $e->getStatusCode();
}
```

## Ejemplo: Asistente de Investigacion

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\GoogleInteractionsProvider;

$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider
    ->withGoogleSearch()
    ->withCodeExecution()
    ->withStatefulMode(true);

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->withSystemPrompt('Eres un asistente de investigacion. Usa Google Search para informacion actual y ejecucion de codigo para calculos.')
    ->build();

// Consulta de investigacion
$response = $agent->chat('Cual es la poblacion actual de Japon y que porcentaje representa de la poblacion mundial?');
echo $response->getContent();

// El modelo:
// 1. Buscara la poblacion actual de Japon
// 2. Buscara la poblacion mundial
// 3. Ejecutara codigo para calcular el porcentaje
// 4. Proporcionara una respuesta completa
```

## Ver Tambien

- [Documentacion de la API de Interacciones de Google](https://ai.google.dev/gemini-api/docs/interactions)
- [Arquitectura de Proveedores de AgentPHP](./PROVIDER_REFACTORING.md)
- [Agentes ReAct](./REACT_AGENTS.md)

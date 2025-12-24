<?php

declare(strict_types=1);

/**
 * Ejemplo Completo: Sistema de Soporte al Cliente Multi-Agente
 *
 * Este ejemplo demuestra un sistema de soporte al cliente real con:
 * - Clasificador inteligente que enruta a agentes especializados
 * - Agente de ventas con herramientas de consulta de productos
 * - Agente de soporte tecnico con herramientas de diagnostico
 * - Agente general para consultas miscelaneas
 * - Callbacks para monitoreo y logging
 * - Estadisticas de uso
 *
 * Run: php examples/legacy/multi-agent/08-complete-customer-support.php
 *
 * @package AgentPHP\Examples\MultiAgent
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\MultiAgentOrchestrator;
use AgentPHP\Core\Response;
use AgentPHP\Tools\AbstractTool;

// =============================================================================
// CONFIGURACION
// =============================================================================

$config = [
    'api_key' => $_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY'),
    'model' => 'gpt-4o-mini', // Modelo economico para ejemplo
];

if (empty($config['api_key'])) {
    echo "\033[31mError: OPENAI_API_KEY no configurado\033[0m\n";
    echo "Ejecuta: export OPENAI_API_KEY=tu-api-key\n";
    exit(1);
}

// =============================================================================
// HERRAMIENTAS PARA AGENTE DE VENTAS
// =============================================================================

class ProductSearchTool extends AbstractTool
{
    protected string $name = 'search_products';
    protected string $description = 'Busca productos en el catalogo por nombre o categoria';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'query' => [
                'type' => 'string',
                'description' => 'Termino de busqueda o categoria',
            ],
        ],
        'required' => ['query'],
    ];

    private array $catalog = [
        ['id' => 'LAPTOP-001', 'name' => 'MacBook Pro 16"', 'category' => 'laptops', 'price' => 2499, 'stock' => 15],
        ['id' => 'LAPTOP-002', 'name' => 'Dell XPS 15', 'category' => 'laptops', 'price' => 1899, 'stock' => 22],
        ['id' => 'PHONE-001', 'name' => 'iPhone 15 Pro', 'category' => 'phones', 'price' => 1199, 'stock' => 50],
        ['id' => 'PHONE-002', 'name' => 'Samsung Galaxy S24', 'category' => 'phones', 'price' => 999, 'stock' => 35],
        ['id' => 'TABLET-001', 'name' => 'iPad Pro 12.9"', 'category' => 'tablets', 'price' => 1099, 'stock' => 18],
        ['id' => 'ACCS-001', 'name' => 'AirPods Pro', 'category' => 'accessories', 'price' => 249, 'stock' => 100],
    ];

    public function handle(array $arguments): mixed
    {
        $query = strtolower($arguments['query']);
        $results = [];

        foreach ($this->catalog as $product) {
            if (
                str_contains(strtolower($product['name']), $query) ||
                str_contains(strtolower($product['category']), $query)
            ) {
                $results[] = $product;
            }
        }

        return [
            'query' => $arguments['query'],
            'results' => $results,
            'count' => count($results),
        ];
    }
}

class PriceCheckTool extends AbstractTool
{
    protected string $name = 'check_price';
    protected string $description = 'Consulta el precio de un producto especifico';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'product_id' => [
                'type' => 'string',
                'description' => 'ID del producto (ej: LAPTOP-001)',
            ],
        ],
        'required' => ['product_id'],
    ];

    private array $prices = [
        'LAPTOP-001' => ['price' => 2499, 'discount' => 10, 'final' => 2249],
        'LAPTOP-002' => ['price' => 1899, 'discount' => 0, 'final' => 1899],
        'PHONE-001' => ['price' => 1199, 'discount' => 5, 'final' => 1139],
        'PHONE-002' => ['price' => 999, 'discount' => 15, 'final' => 849],
        'TABLET-001' => ['price' => 1099, 'discount' => 0, 'final' => 1099],
        'ACCS-001' => ['price' => 249, 'discount' => 20, 'final' => 199],
    ];

    public function handle(array $arguments): mixed
    {
        $productId = strtoupper($arguments['product_id']);

        if (!isset($this->prices[$productId])) {
            return ['error' => "Producto no encontrado: $productId"];
        }

        return [
            'product_id' => $productId,
            'original_price' => $this->prices[$productId]['price'],
            'discount_percent' => $this->prices[$productId]['discount'],
            'final_price' => $this->prices[$productId]['final'],
            'currency' => 'USD',
        ];
    }
}

// =============================================================================
// HERRAMIENTAS PARA AGENTE DE SOPORTE
// =============================================================================

class DiagnosticTool extends AbstractTool
{
    protected string $name = 'run_diagnostic';
    protected string $description = 'Ejecuta un diagnostico basico de problemas comunes';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'issue_type' => [
                'type' => 'string',
                'enum' => ['connectivity', 'performance', 'installation', 'account'],
                'description' => 'Tipo de problema a diagnosticar',
            ],
        ],
        'required' => ['issue_type'],
    ];

    public function handle(array $arguments): mixed
    {
        $diagnostics = [
            'connectivity' => [
                'status' => 'checked',
                'results' => [
                    'dns_resolution' => 'ok',
                    'server_reachable' => 'ok',
                    'latency_ms' => 45,
                    'packet_loss' => '0%',
                ],
                'recommendation' => 'La conexion parece estable. Si persisten problemas, reinicie su router.',
            ],
            'performance' => [
                'status' => 'checked',
                'results' => [
                    'cpu_usage' => '35%',
                    'memory_usage' => '68%',
                    'disk_space' => '45GB free',
                    'background_processes' => 12,
                ],
                'recommendation' => 'El rendimiento es normal. Cierre aplicaciones innecesarias para mejorar.',
            ],
            'installation' => [
                'status' => 'checked',
                'results' => [
                    'files_integrity' => 'ok',
                    'dependencies' => 'all_installed',
                    'permissions' => 'correct',
                    'version' => '2.5.1',
                ],
                'recommendation' => 'Instalacion correcta. Si hay problemas, intente reinstalar.',
            ],
            'account' => [
                'status' => 'checked',
                'results' => [
                    'account_status' => 'active',
                    'subscription' => 'premium',
                    'last_login' => 'hace 2 horas',
                    'devices' => 3,
                ],
                'recommendation' => 'Su cuenta esta en orden. Verifique que no ha alcanzado el limite de dispositivos.',
            ],
        ];

        $type = $arguments['issue_type'];
        return $diagnostics[$type] ?? ['error' => 'Tipo de diagnostico no soportado'];
    }
}

class TicketTool extends AbstractTool
{
    protected string $name = 'create_ticket';
    protected string $description = 'Crea un ticket de soporte para seguimiento';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'subject' => [
                'type' => 'string',
                'description' => 'Asunto del ticket',
            ],
            'priority' => [
                'type' => 'string',
                'enum' => ['low', 'medium', 'high', 'urgent'],
                'description' => 'Prioridad del ticket',
            ],
            'description' => [
                'type' => 'string',
                'description' => 'Descripcion detallada del problema',
            ],
        ],
        'required' => ['subject', 'priority', 'description'],
    ];

    public function handle(array $arguments): mixed
    {
        $ticketId = 'TKT-' . strtoupper(substr(uniqid(), -6));

        return [
            'ticket_id' => $ticketId,
            'subject' => $arguments['subject'],
            'priority' => $arguments['priority'],
            'status' => 'open',
            'created_at' => date('Y-m-d H:i:s'),
            'estimated_response' => match ($arguments['priority']) {
                'urgent' => '1 hora',
                'high' => '4 horas',
                'medium' => '24 horas',
                'low' => '48 horas',
            },
            'message' => "Ticket creado exitosamente. Un agente lo contactara pronto.",
        ];
    }
}

// =============================================================================
// CREAR AGENTES ESPECIALIZADOS
// =============================================================================

echo "\n\033[1;36m╔══════════════════════════════════════════════════════════════════╗\033[0m\n";
echo "\033[1;36m║         Sistema de Soporte al Cliente Multi-Agente               ║\033[0m\n";
echo "\033[1;36m╚══════════════════════════════════════════════════════════════════╝\033[0m\n\n";

echo "\033[1;37mCreando agentes especializados...\033[0m\n\n";

// Agente de Ventas
$salesAgent = AgentBuilder::create()
    ->withOpenAI($config['api_key'], $config['model'])
    ->withName('agente-ventas')
    ->withSystemPrompt(
        'Eres un agente de ventas experto y amable. Tu objetivo es ayudar a los clientes ' .
        'a encontrar los productos perfectos para sus necesidades. Puedes buscar productos, ' .
        'consultar precios y ofrecer descuentos. Siempre destaca las ofertas disponibles. ' .
        'Responde en espanol de forma profesional pero cercana.'
    )
    ->withTools([
        new ProductSearchTool(),
        new PriceCheckTool(),
    ])
    ->withTemperature(0.7)
    ->build();

echo "\033[32m✓\033[0m Agente de Ventas creado\n";
echo "   Herramientas: search_products, check_price\n";

// Agente de Soporte Tecnico
$supportAgent = AgentBuilder::create()
    ->withOpenAI($config['api_key'], $config['model'])
    ->withName('agente-soporte')
    ->withSystemPrompt(
        'Eres un agente de soporte tecnico experto. Tu objetivo es diagnosticar y resolver ' .
        'problemas tecnicos de los clientes. Usa las herramientas de diagnostico cuando sea ' .
        'necesario. Si no puedes resolver el problema, crea un ticket de soporte. ' .
        'Responde en espanol con paciencia y claridad tecnica.'
    )
    ->withTools([
        new DiagnosticTool(),
        new TicketTool(),
    ])
    ->withTemperature(0.5)
    ->build();

echo "\033[32m✓\033[0m Agente de Soporte Tecnico creado\n";
echo "   Herramientas: run_diagnostic, create_ticket\n";

// Agente General
$generalAgent = AgentBuilder::create()
    ->withOpenAI($config['api_key'], $config['model'])
    ->withName('agente-general')
    ->withSystemPrompt(
        'Eres un agente de atencion al cliente general. Respondes preguntas sobre ' .
        'horarios, politicas, envios, devoluciones y cualquier consulta general. ' .
        'Si detectas que la consulta es de ventas o soporte tecnico, indica que ' .
        'la transferiras al departamento correspondiente. Responde en espanol.'
    )
    ->withTemperature(0.6)
    ->build();

echo "\033[32m✓\033[0m Agente General creado\n";
echo "   Sin herramientas (solo conversacion)\n";

// =============================================================================
// CREAR ORQUESTADOR CON CLASIFICADOR INTELIGENTE
// =============================================================================

echo "\n\033[1;37mConfigurando orquestador...\033[0m\n\n";

$orchestrator = MultiAgentOrchestrator::create('customer-support')
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER);

// Registrar agentes con clasificaciones
$orchestrator->register($salesAgent, 'ventas', ['ventas', 'precio', 'producto', 'comprar']);
$orchestrator->register($supportAgent, 'soporte', ['soporte', 'error', 'problema', 'ayuda']);
$orchestrator->register($generalAgent, 'general', ['general', 'otro']);

// Configurar agente por defecto
$orchestrator->setDefaultAgent('general');

// Clasificador inteligente basado en palabras clave
$orchestrator->setClassifier(function (string $input): string {
    $input = strtolower($input);

    // Palabras clave de ventas
    $salesKeywords = ['precio', 'comprar', 'producto', 'catalogo', 'oferta', 'descuento',
                      'disponible', 'stock', 'costo', 'laptop', 'telefono', 'iphone', 'macbook'];

    // Palabras clave de soporte
    $supportKeywords = ['error', 'problema', 'no funciona', 'falla', 'bug', 'lento',
                        'no carga', 'ayuda', 'soporte', 'instalar', 'actualizar',
                        'diagnostico', 'ticket', 'arreglar'];

    foreach ($salesKeywords as $keyword) {
        if (str_contains($input, $keyword)) {
            return 'ventas';
        }
    }

    foreach ($supportKeywords as $keyword) {
        if (str_contains($input, $keyword)) {
            return 'soporte';
        }
    }

    return 'general';
});

echo "\033[32m✓\033[0m Orquestador configurado\n";
echo "   Estrategia: CLASSIFIER\n";
echo "   Agentes: ventas, soporte, general\n";

// =============================================================================
// CONFIGURAR CALLBACKS PARA MONITOREO
// =============================================================================

$requestCount = 0;
$agentUsage = ['ventas' => 0, 'soporte' => 0, 'general' => 0];
$startTime = microtime(true);

$orchestrator->on('before_route', function (string $input, array $options) use (&$requestCount) {
    $requestCount++;
    echo "\n\033[90m[" . date('H:i:s') . "] Procesando solicitud #{$requestCount}...\033[0m\n";
});

$orchestrator->on('after_route', function (string $input, $response, string $agentName) use (&$agentUsage) {
    $agentUsage[$agentName]++;

    $emoji = match ($agentName) {
        'ventas' => '🛒',
        'soporte' => '🔧',
        'general' => '📋',
        default => '🤖',
    };

    echo "\033[90m[Enrutado a: {$emoji} {$agentName}]\033[0m\n";
});

$orchestrator->on('on_error', function (Throwable $e) {
    echo "\033[31m[ERROR] {$e->getMessage()}\033[0m\n";
});

// =============================================================================
// FUNCION PARA MOSTRAR ESTADISTICAS
// =============================================================================

function showStats(array $agentUsage, int $requestCount, float $startTime): void
{
    $elapsed = round(microtime(true) - $startTime, 2);

    echo "\n\033[1;34m╔════════════════════════════════════════════════════════════════╗\033[0m\n";
    echo "\033[1;34m║                    ESTADISTICAS DE USO                         ║\033[0m\n";
    echo "\033[1;34m╚════════════════════════════════════════════════════════════════╝\033[0m\n";
    echo "  Total de solicitudes:    {$requestCount}\n";
    echo "  Tiempo de sesion:        {$elapsed}s\n";
    echo "\n  Distribucion por agente:\n";

    foreach ($agentUsage as $agent => $count) {
        $percent = $requestCount > 0 ? round(($count / $requestCount) * 100, 1) : 0;
        $bar = str_repeat('█', (int)($percent / 5));
        $emoji = match ($agent) {
            'ventas' => '🛒',
            'soporte' => '🔧',
            'general' => '📋',
            default => '🤖',
        };
        echo "    {$emoji} {$agent}: {$count} ({$percent}%) {$bar}\n";
    }
    echo "\n";
}

// =============================================================================
// LOOP INTERACTIVO
// =============================================================================

echo "\n\033[1;33mComandos:\033[0m\n";
echo "  /stats  - Mostrar estadisticas de uso\n";
echo "  /agents - Mostrar agentes disponibles\n";
echo "  /exit   - Salir\n";

echo "\n\033[1;32mEjemplos de consultas:\033[0m\n";
echo "  - \"Quiero ver laptops\" (→ ventas)\n";
echo "  - \"Mi aplicacion no funciona\" (→ soporte)\n";
echo "  - \"Cual es el horario de atencion?\" (→ general)\n";

echo "\n\033[1;32m¡Sistema listo! Escribe tu consulta:\033[0m\n\n";

while (true) {
    echo "\033[1;36mCliente:\033[0m ";
    $input = trim(fgets(STDIN) ?: '');

    if (empty($input)) {
        continue;
    }

    // Comandos especiales
    if (str_starts_with($input, '/')) {
        switch (strtolower($input)) {
            case '/exit':
            case '/quit':
            case '/q':
                showStats($agentUsage, $requestCount, $startTime);
                echo "\033[1;32m¡Gracias por usar nuestro sistema!\033[0m\n\n";
                exit(0);

            case '/stats':
                showStats($agentUsage, $requestCount, $startTime);
                continue 2;

            case '/agents':
                echo "\n\033[1;34mAgentes disponibles:\033[0m\n";
                foreach ($orchestrator->getAgentNames() as $name) {
                    $agent = $orchestrator->get($name);
                    echo "  - {$name}: {$agent->getName()}\n";
                }
                echo "\n";
                continue 2;

            default:
                echo "\033[33mComando no reconocido. Usa /exit, /stats o /agents\033[0m\n\n";
                continue 2;
        }
    }

    // Procesar consulta del cliente
    try {
        $response = $orchestrator->chat($input);

        echo "\n\033[1;32mAgente:\033[0m {$response->getContent()}\n\n";

        // Mostrar tokens si disponibles
        if ($usage = $response->getUsage()) {
            echo "\033[90m[Tokens: {$usage->getTotalTokens()}]\033[0m\n\n";
        }

    } catch (Throwable $e) {
        echo "\n\033[31mError: {$e->getMessage()}\033[0m\n\n";
    }
}

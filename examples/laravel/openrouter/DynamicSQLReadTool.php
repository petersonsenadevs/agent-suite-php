<?php

declare(strict_types=1);

namespace App\Tools;

use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;
use Illuminate\Support\Facades\DB;

/**
 * DynamicSQLReadTool - Herramienta para lectura segura de SQL con BD dinámica
 *
 * Permite al agente consultar cualquier base de datos configurada de forma segura.
 * Solo permite operaciones de lectura (SELECT).
 *
 * Uso:
 *   $tool = new DynamicSQLReadTool(['mysql', 'pgsql', 'sqlite']);
 *   $response = $tool->handle([
 *       'database' => 'mysql',
 *       'table' => 'users',
 *       'columns' => ['id', 'name', 'email'],
 *       'limit' => 10,
 *   ]);
 */
class DynamicSQLReadTool extends AbstractTool
{
    protected string $name = 'sql_read';

    protected string $description = 'Lee datos de la base de datos de forma segura. Soporta SELECT, aggregaciones y filtros. Solo lectura, no modificación.';

    /** @var string[] Bases de datos permitidas */
    private array $allowedDatabases = [];

    /** @var string[] Operaciones permitidas */
    private array $allowedOperations = ['list', 'count', 'find', 'aggregate', 'search'];

    /** @var int Número máximo de registros a retornar */
    private int $maxRecords = 100;

    public function __construct(array $allowedDatabases = [])
    {
        $this->allowedDatabases = $allowedDatabases;
    }

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString(
                'database',
                'Nombre de la base de datos configurada (ej: mysql, pgsql, sqlite). Dinámica según configuración.',
                required: false
            )
            ->addString(
                'operation',
                'Operación a realizar: list (listar), count (contar), find (buscar por ID), aggregate (agregaciones), search (búsqueda de texto)',
                required: true
            )
            ->addString(
                'table',
                'Tabla a consultar (ej: users, products, orders)',
                required: true
            )
            ->addArray(
                'columns',
                'Columnas a retornar (si está vacío, retorna todas)',
                required: false
            )
            ->addString(
                'where_column',
                'Columna para filtro WHERE (solo para operaciones find, search)',
                required: false
            )
            ->addString(
                'where_value',
                'Valor a buscar en where_column',
                required: false
            )
            ->addString(
                'where_operator',
                'Operador de comparación: = (default), >, <, >=, <=, LIKE, IN',
                required: false
            )
            ->addString(
                'aggregate_function',
                'Función de agregación: COUNT, SUM, AVG, MIN, MAX (para operation: aggregate)',
                required: false
            )
            ->addString(
                'aggregate_column',
                'Columna para aplicar función de agregación',
                required: false
            )
            ->addInteger(
                'limit',
                'Número máximo de registros a retornar (máximo: 100)',
                required: false
            )
            ->addInteger(
                'offset',
                'Número de registros a saltar (para paginación)',
                required: false
            )
            ->addArray(
                'order_by',
                'Ordenamiento: {column: "nombre", direction: "asc|desc"}',
                required: false
            )
            ->build();
    }

    protected function handle(array $arguments): array
    {
        try {
            // Obtener y validar parámetros
            $database = $arguments['database'] ?? config('database.default', 'mysql');
            $operation = $arguments['operation'] ?? '';
            $table = $arguments['table'] ?? '';

            // Validaciones básicas
            if (!$this->isOperationAllowed($operation)) {
                return ['error' => "Operación no permitida: {$operation}"];
            }

            if (!$this->isDatabaseAllowed($database)) {
                return ['error' => "Base de datos no permitida: {$database}"];
            }

            if (!$this->isTableSafe($table)) {
                return ['error' => 'Nombre de tabla inválido'];
            }

            // Ejecutar operación según el tipo
            return match ($operation) {
                'list' => $this->listRecords($database, $table, $arguments),
                'count' => $this->countRecords($database, $table, $arguments),
                'find' => $this->findRecord($database, $table, $arguments),
                'aggregate' => $this->aggregateData($database, $table, $arguments),
                'search' => $this->searchRecords($database, $table, $arguments),
                default => ['error' => 'Operación desconocida'],
            };
        } catch (\Throwable $e) {
            return [
                'error' => 'Error al ejecutar consulta',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Listar registros de una tabla
     */
    private function listRecords(string $database, string $table, array $args): array
    {
        $query = DB::connection($database)->table($table);

        // Seleccionar columnas específicas
        if (!empty($args['columns']) && is_array($args['columns'])) {
            $columns = array_filter($args['columns'], fn($col) => $this->isColumnSafe($col));
            $query->select($columns);
        }

        // Ordenamiento
        if (!empty($args['order_by']) && is_array($args['order_by'])) {
            $orderBy = $args['order_by'];
            if (isset($orderBy['column']) && isset($orderBy['direction'])) {
                if ($this->isColumnSafe($orderBy['column'])) {
                    $direction = strtoupper($orderBy['direction']) === 'DESC' ? 'desc' : 'asc';
                    $query->orderBy($orderBy['column'], $direction);
                }
            }
        }

        // Paginación
        $offset = (int) ($args['offset'] ?? 0);
        $limit = min((int) ($args['limit'] ?? 20), $this->maxRecords);

        if ($offset > 0) {
            $query->offset($offset);
        }
        $query->limit($limit);

        $records = $query->get()->toArray();

        return [
            'success' => true,
            'database' => $database,
            'table' => $table,
            'operation' => 'list',
            'count' => count($records),
            'limit' => $limit,
            'offset' => $offset,
            'records' => $records,
        ];
    }

    /**
     * Contar registros en una tabla
     */
    private function countRecords(string $database, string $table, array $args): array
    {
        $query = DB::connection($database)->table($table);

        // Aplicar filtro si existe
        if (!empty($args['where_column']) && !empty($args['where_value'])) {
            $this->applyFilter($query, $args);
        }

        $count = $query->count();

        return [
            'success' => true,
            'database' => $database,
            'table' => $table,
            'operation' => 'count',
            'total_count' => $count,
        ];
    }

    /**
     * Encontrar un registro por ID o valor específico
     */
    private function findRecord(string $database, string $table, array $args): array
    {
        if (empty($args['where_column']) || empty($args['where_value'])) {
            return ['error' => 'where_column y where_value son requeridos para operación find'];
        }

        $query = DB::connection($database)->table($table);

        // Seleccionar columnas
        if (!empty($args['columns']) && is_array($args['columns'])) {
            $columns = array_filter($args['columns'], fn($col) => $this->isColumnSafe($col));
            $query->select($columns);
        }

        $this->applyFilter($query, $args);
        $records = $query->get()->toArray();

        if (empty($records)) {
            return [
                'success' => true,
                'database' => $database,
                'table' => $table,
                'operation' => 'find',
                'found' => false,
                'records' => [],
            ];
        }

        return [
            'success' => true,
            'database' => $database,
            'table' => $table,
            'operation' => 'find',
            'found' => true,
            'count' => count($records),
            'records' => $records,
        ];
    }

    /**
     * Búsqueda de texto (LIKE)
     */
    private function searchRecords(string $database, string $table, array $args): array
    {
        if (empty($args['where_column']) || empty($args['where_value'])) {
            return ['error' => 'where_column y where_value son requeridos para búsqueda'];
        }

        $column = $args['where_column'];
        $value = $args['where_value'];

        if (!$this->isColumnSafe($column)) {
            return ['error' => 'Nombre de columna inválido'];
        }

        $query = DB::connection($database)->table($table);

        // Seleccionar columnas
        if (!empty($args['columns']) && is_array($args['columns'])) {
            $columns = array_filter($args['columns'], fn($col) => $this->isColumnSafe($col));
            $query->select($columns);
        }

        $query->where($column, 'LIKE', "%{$value}%");

        // Paginación
        $limit = min((int) ($args['limit'] ?? 20), $this->maxRecords);
        $offset = (int) ($args['offset'] ?? 0);

        if ($offset > 0) {
            $query->offset($offset);
        }
        $query->limit($limit);

        $records = $query->get()->toArray();

        return [
            'success' => true,
            'database' => $database,
            'table' => $table,
            'operation' => 'search',
            'search_column' => $column,
            'search_value' => $value,
            'count' => count($records),
            'limit' => $limit,
            'records' => $records,
        ];
    }

    /**
     * Funciones de agregación (SUM, AVG, MIN, MAX, COUNT)
     */
    private function aggregateData(string $database, string $table, array $args): array
    {
        if (empty($args['aggregate_function'])) {
            return ['error' => 'aggregate_function es requerido (COUNT, SUM, AVG, MIN, MAX)'];
        }

        $function = strtoupper($args['aggregate_function']);
        $allowedFunctions = ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'];

        if (!in_array($function, $allowedFunctions, true)) {
            return ['error' => "Función de agregación no permitida: {$function}"];
        }

        $query = DB::connection($database)->table($table);

        // Si hay columna específica
        if (!empty($args['aggregate_column'])) {
            $column = $args['aggregate_column'];
            if (!$this->isColumnSafe($column)) {
                return ['error' => 'Nombre de columna inválido'];
            }
            $result = $query->{strtolower($function)}($column);
            $aggregateColumn = $column;
        } else {
            // Usar '*' para COUNT
            $result = $query->count();
            $aggregateColumn = '*';
        }

        // Aplicar filtro si existe
        if (!empty($args['where_column']) && !empty($args['where_value'])) {
            $this->applyFilter($query, $args);
            $result = $query->{strtolower($function)}($aggregateColumn === '*' ? '*' : $aggregateColumn);
        }

        return [
            'success' => true,
            'database' => $database,
            'table' => $table,
            'operation' => 'aggregate',
            'function' => $function,
            'column' => $aggregateColumn,
            'result' => $result,
        ];
    }

    /**
     * Aplicar filtro WHERE a una query
     */
    private function applyFilter($query, array $args): void
    {
        $column = $args['where_column'];
        $value = $args['where_value'];
        $operator = strtoupper($args['where_operator'] ?? '=');

        if (!$this->isColumnSafe($column)) {
            return;
        }

        // Validar operador
        $allowedOperators = ['=', '>', '<', '>=', '<=', 'LIKE', 'IN'];
        if (!in_array($operator, $allowedOperators, true)) {
            $operator = '=';
        }

        if ($operator === 'IN') {
            $values = is_array($value) ? $value : explode(',', (string) $value);
            $query->whereIn($column, $values);
        } else {
            $query->where($column, $operator, $value);
        }
    }

    /**
     * Validar que la operación sea permitida
     */
    private function isOperationAllowed(string $operation): bool
    {
        return in_array($operation, $this->allowedOperations, true);
    }

    /**
     * Validar que la base de datos sea permitida
     */
    private function isDatabaseAllowed(string $database): bool
    {
        // Si no se especifican bases de datos permitidas, usar la default
        if (empty($this->allowedDatabases)) {
            return true;
        }

        return in_array($database, $this->allowedDatabases, true);
    }

    /**
     * Validar nombre de tabla contra inyección SQL
     */
    private function isTableSafe(string $table): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9_]+$/', $table);
    }

    /**
     * Validar nombre de columna contra inyección SQL
     */
    private function isColumnSafe(string $column): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9_\.]+$/', $column);
    }
}

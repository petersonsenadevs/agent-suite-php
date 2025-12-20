<?php

declare(strict_types=1);

namespace App\Tools;

use AgentPHP\Tools\AbstractTool;
use Illuminate\Support\Facades\DB;

/**
 * Database Query Tool
 *
 * Allows the AI to query the database safely.
 */
class DatabaseQueryTool extends AbstractTool
{
    // Allowed tables that can be queried
    private array $allowedTables = ['users', 'products', 'orders'];

    public function getName(): string
    {
        return 'database_query';
    }

    public function getDescription(): string
    {
        return 'Query the database. Can list records, count, and search. ' .
               'Available tables: users, products, orders.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['list', 'count', 'find', 'search'],
                    'description' => 'The query action to perform',
                ],
                'table' => [
                    'type' => 'string',
                    'enum' => $this->allowedTables,
                    'description' => 'The table to query',
                ],
                'id' => [
                    'type' => 'integer',
                    'description' => 'Record ID for find action',
                ],
                'search_field' => [
                    'type' => 'string',
                    'description' => 'Field to search in',
                ],
                'search_value' => [
                    'type' => 'string',
                    'description' => 'Value to search for',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Maximum records to return (default: 10)',
                ],
            ],
            'required' => ['action', 'table'],
        ];
    }

    protected function handle(array $arguments): string
    {
        $action = $arguments['action'];
        $table = $arguments['table'];

        // Validate table
        if (!in_array($table, $this->allowedTables, true)) {
            return json_encode(['error' => 'Table not allowed']);
        }

        return match ($action) {
            'list' => $this->listRecords($table, $arguments),
            'count' => $this->countRecords($table),
            'find' => $this->findRecord($table, $arguments),
            'search' => $this->searchRecords($table, $arguments),
            default => json_encode(['error' => 'Unknown action']),
        };
    }

    private function listRecords(string $table, array $args): string
    {
        $limit = min($args['limit'] ?? 10, 50);

        $records = DB::table($table)
            ->limit($limit)
            ->get()
            ->toArray();

        return json_encode([
            'table' => $table,
            'count' => count($records),
            'records' => $records,
        ]);
    }

    private function countRecords(string $table): string
    {
        $count = DB::table($table)->count();

        return json_encode([
            'table' => $table,
            'total_count' => $count,
        ]);
    }

    private function findRecord(string $table, array $args): string
    {
        $id = $args['id'] ?? null;

        if (!$id) {
            return json_encode(['error' => 'ID is required for find action']);
        }

        $record = DB::table($table)->find($id);

        if (!$record) {
            return json_encode(['error' => 'Record not found']);
        }

        return json_encode(['record' => $record]);
    }

    private function searchRecords(string $table, array $args): string
    {
        $field = $args['search_field'] ?? null;
        $value = $args['search_value'] ?? null;
        $limit = min($args['limit'] ?? 10, 50);

        if (!$field || !$value) {
            return json_encode(['error' => 'search_field and search_value are required']);
        }

        $records = DB::table($table)
            ->where($field, 'LIKE', "%{$value}%")
            ->limit($limit)
            ->get()
            ->toArray();

        return json_encode([
            'table' => $table,
            'search_field' => $field,
            'search_value' => $value,
            'count' => count($records),
            'records' => $records,
        ]);
    }
}

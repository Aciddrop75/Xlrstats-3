<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Expression\QueryExpression;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;

/**
 * Server side processing for DataTables 1.9 (sEcho / iDisplayStart / iSortCol_0 / sSearch ... protocol).
 *
 * Replaces the DataTableComponent of XLRstats v3 beta. All user input is bound as query parameters,
 * sort columns are limited to the configured list of columns.
 */
class DataTableService
{
    /**
     * Run a data tables request.
     *
     * @param \Cake\ORM\Table $table Main table (used to count all records)
     * @param \Cake\ORM\Query\SelectQuery $query Query with the base conditions, joins and ordering; its select list is replaced
     * @param array<int, string> $columns The columns (e.g. "Players.name") in the order they are returned to the client.
     *   The sort and search column numbers sent by DataTables index into this list.
     * @param array<string, mixed> $params DataTables request parameters (the query string)
     * @param array<int, string> $computed Additional select expressions appended to each row (alias => expression), not sortable
     * @return array<string, mixed> Response array with sEcho, iTotalRecords, iTotalDisplayRecords and aaData
     */
    public function respond(Table $table, SelectQuery $query, array $columns, array $params, array $computed = []): array
    {
        $hasBaseFilter = $query->clause('where') instanceof QueryExpression && count($query->clause('where')) > 0
            || $query->clause('join') !== [] && $query->clause('join') !== null;
        $total = $table->find()->count();

        // Global search: OR of "column LIKE %term%" over the columns flagged as searchable
        $search = isset($params['sSearch']) ? trim((string)$params['sSearch']) : '';
        $filtered = false;
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $searchable = [];
            foreach ($columns as $i => $column) {
                if (($params['bSearchable_' . $i] ?? null) === 'true') {
                    $searchable[] = $column;
                }
            }
            if ($searchable) {
                $query->where(function (QueryExpression $exp) use ($searchable, $like) {
                    $or = $exp->or([]);
                    foreach ($searchable as $column) {
                        $or->like($column, $like);
                    }

                    return $or;
                });
                $filtered = true;
            }
        }

        // Sorting (single column, like the original)
        if (isset($params['iSortCol_0']) && isset($columns[(int)$params['iSortCol_0']])) {
            $direction = strtolower((string)($params['sSortDir_0'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
            $query->orderBy([$columns[(int)$params['iSortCol_0']] => $direction], true);
        }

        $filteredTotal = $hasBaseFilter || $filtered ? (clone $query)->count() : $total;

        $length = isset($params['iDisplayLength']) ? (int)$params['iDisplayLength'] : null;
        $start = isset($params['iDisplayStart']) ? max(0, (int)$params['iDisplayStart']) : 0;
        if ($length !== null && $length > 0) {
            $query->limit(min($length, 1000))->offset($start);
        }

        $select = [];
        foreach ($columns as $i => $column) {
            $select['c' . $i] = $column;
        }
        foreach ($computed as $alias => $expression) {
            $select[$alias] = $expression;
        }
        $query->select($select, true)->disableHydration();

        $rows = [];
        foreach ($query->all() as $row) {
            $values = [];
            foreach (array_keys($select) as $alias) {
                $values[] = (string)($row[$alias] ?? '');
            }
            $rows[] = $values;
        }

        return [
            'sEcho' => isset($params['sEcho']) ? (int)$params['sEcho'] : 1,
            'iTotalRecords' => $total,
            'iTotalDisplayRecords' => $filteredTotal,
            'aaData' => $rows,
        ];
    }
}

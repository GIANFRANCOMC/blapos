<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Helpers\System\{Utilities};
use App\Models\System\Customers\{Customer};
use Illuminate\Database\Eloquent\{Collection};
use Illuminate\Database\Query\{Builder};
use Illuminate\Support\Facades\{DB};
use InvalidArgumentException;

/** Exact LIKE search over covering projections; full customer rows are fetched only for the result. */
final class CustomerDirectorySearch {

    private const CONTACT_INDEX = 'customers_contact_search_idx';
    private const DOCUMENT_INDEX = 'customers_document_search_idx';
    private const FIELDS = ['document_number', 'name', 'email', 'phone_number'];
    private const COLUMNS = ['id', 'identity_document_type_id', 'document_number', 'name', 'email', 'phone_number', 'gender', 'birthdate', 'status', 'emergency_contact_name', 'emergency_contact_phone', 'medical_notes', 'created_at', 'created_by', 'updated_at', 'updated_by'];

    public static function hasSearch(array $filters): bool {

        // Keep the same empty-term handling as the customer listing, including the string "0".
        return Utilities::isDefined($filters['word'] ?? null) && in_array($filters['filter_by'] ?? null, ['all', ...self::FIELDS], true);

    }

    /** Boundary uses the effective fetch direction: ascending > and descending <. */
    public static function fetch(array $filters, array $columns, int $limit, string $direction, ?array $boundary = null, ?int $snapshotId = null, array $relations = [], bool $identityOnly = false): Collection {

        if($limit < 1 || $limit > 20000 || !in_array($direction, ['asc', 'desc'], true)) throw new InvalidArgumentException('Invalid customer search window.');
        $qualified = [];
        foreach($columns as $column) {
            $field = is_string($column) ? preg_replace('/\Acustomers\./', '', $column) : null;
            if(!in_array($field, self::COLUMNS, true)) throw new InvalidArgumentException('Invalid customer projection.');
            $qualified[] = 'customers.'.$field;
        }
        if(!$columns || ($boundary !== null && (!isset($boundary['name'], $boundary['id']) || !is_string($boundary['name'])))) throw new InvalidArgumentException('Invalid customer search projection or boundary.');
        if(!self::hasSearch($filters)) {
            $query = CustomerService::getFilteredListQuery($filters, $identityOnly)->setEagerLoads([])->select($qualified)->with($relations)->reorder()->orderBy('customers.name', $direction)->orderBy('customers.id', $direction);
            self::window($query, $direction, $boundary, $snapshotId);

            return $query->limit($limit)->get();
        }
        $filter = $filters['filter_by'];
        if($identityOnly && !in_array($filter, ['all', 'document_number', 'name'], true)) throw new InvalidArgumentException('Invalid customer identity filter.');
        $groups = $filter === 'all'
            ? [[self::CONTACT_INDEX, ['name', 'email', 'phone_number']], [self::DOCUMENT_INDEX, ['document_number']]]
            : [[$filter === 'document_number' ? self::DOCUMENT_INDEX : ($filter === 'name' && !in_array($filters['status'] ?? null, ['active', 'inactive'], true) ? 'customers_name_id_idx' : self::CONTACT_INDEX), [$filter]]];
        if($identityOnly) {
            $groups = [[self::DOCUMENT_INDEX, $filter === 'all' ? ['document_number', 'name'] : [$filter]]];
        }
        $branches = [];
        foreach($groups as [$index, $fields]) {
            $branch = DB::table('customers')->forceIndex($index)->select(['customers.id', 'customers.name']);
            if(in_array($filters['status'] ?? null, ['active', 'inactive'], true)) $branch->where('customers.status', $filters['status']);
            $term = Utilities::getWordSearch($filters['word']);
            $branch->where(function(Builder $where) use ($fields, $term): void {
                foreach($fields as $position => $field) {
                    if($position === 0) $where->where('customers.'.$field, 'like', $term);
                    else $where->orWhere('customers.'.$field, 'like', $term);
                }
            });
            self::window($branch, $direction, $boundary, $snapshotId);
            $branches[] = $branch->orderBy('customers.name', $direction)->orderBy('customers.id', $direction)->limit($limit);
        }
        if(count($branches) === 1) $window = $branches[0];
        else {
            $window = self::combinedWindow($branches[0], $branches[1], $direction, $limit);
        }

        // One statement retains a single MVCC snapshot and hydrates at most N rows without PHP ID lists.
        return Customer::query()->joinSub($window, 'customer_window', 'customers.id', '=', 'customer_window.id')->select($qualified)->with($relations)
            ->orderBy('customers.name', $direction)->orderBy('customers.id', $direction)->limit($limit)->get();

    }

    private static function combinedWindow(Builder $contacts, Builder $documents, string $direction, int $limit): Builder {

        // Materialize at most N contacts before ranking. If there are N, later document matches cannot enter the global top N.
        $operator = $direction === 'asc' ? '<' : '>';
        $bounded = (clone $documents)->whereRaw('EXISTS (SELECT 1 FROM contact_cap)')
            ->whereRaw('(customers.name '.$operator.' (SELECT name FROM contact_cap) OR (customers.name = (SELECT name FROM contact_cap) AND customers.id '.$operator.'= (SELECT id FROM contact_cap)))');
        // With fewer than N contacts the document search must retain its complete original range.
        $fallback = (clone $documents)->whereRaw('NOT EXISTS (SELECT 1 FROM contact_cap)');
        $sql = 'WITH contact_matches AS ('.$contacts->toSql().'), '
            .'contact_ranked AS (SELECT id,name,ROW_NUMBER() OVER (ORDER BY name '.$direction.',id '.$direction.') AS rank_number FROM contact_matches), '
            .'contact_cap AS (SELECT id,name FROM contact_ranked WHERE rank_number = ?) '
            .'SELECT id,name FROM ((SELECT id,name FROM contact_matches) UNION ('.$bounded->toSql().') UNION ('.$fallback->toSql().')) AS combined_matches '
            .'ORDER BY name '.$direction.',id '.$direction.' LIMIT '.$limit;
        // Direction/operators/identifiers/limit are internal validated values; all filter and cursor values remain bindings.
        $bindings = array_merge($contacts->getBindings(), [$limit], $bounded->getBindings(), $fallback->getBindings());

        return DB::query()->fromRaw('('.$sql.') AS bounded_customer_matches', $bindings)->select(['id', 'name']);

    }

    private static function window($query, string $direction, ?array $boundary, ?int $snapshotId): void {

        if($snapshotId !== null) $query->where('customers.id', '<=', $snapshotId);
        if($boundary === null) return;
        $operator = $direction === 'asc' ? '>' : '<';
        $query->where(fn($where) => $where->where('customers.name', $operator, $boundary['name'])
            ->orWhere(fn($sameName) => $sameName->where('customers.name', '=', $boundary['name'])->where('customers.id', $operator, $boundary['id'])));

    }

}

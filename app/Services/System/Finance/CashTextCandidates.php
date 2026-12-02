<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Database\Query\{Builder as QueryBuilder, Expression};

/** Bounded candidate rows share the page order; models and business filters remain with each service. */
final class CashTextCandidates {

    public static function part(Builder $source, string $date, string $direction, int $limit, array $constantOrder = []): QueryBuilder {

        $model = $source->getModel();
        $source = clone $source;
        $source->setEagerLoads([])->select([
            $model->qualifyColumn("id")." as search_id", $model->qualifyColumn($date)." as search_date",
        ])->reorder();

        foreach($constantOrder as $column) $source->orderBy($model->qualifyColumn($column), $direction);

        return $source->orderBy($model->qualifyColumn($date), $direction)
            ->orderBy($model->qualifyColumn("id"), $direction)->limit($limit)->toBase();

    }

    public static function merge(Builder $base, array $parts, string $direction, int $limit): QueryBuilder {

        $union = clone array_shift($parts);

        foreach($parts as $part) $union->unionAll($part);

        // Every global top-K row belongs to one source's top K. Deduplicate before the final limit.
        return $base->getQuery()->newQuery()->fromSub($union, "cash_search_sources")
            ->select(["search_id", "search_date"])->distinct()
            ->orderBy("search_date", $direction)->orderBy("search_id", $direction)->limit($limit);

    }

    public static function hydrate(Builder $base, QueryBuilder $candidates, string $date, string $direction, int $limit): Builder {

        $model = $base->getModel();

        return (clone $base)->joinSub($candidates, "cash_search_page", fn($join) => $join
            ->on($model->qualifyColumn("id"), "=", "cash_search_page.search_id"))
            ->reorder()->orderBy($model->qualifyColumn($date), $direction)
            ->orderBy($model->qualifyColumn("id"), $direction)->limit($limit);

    }

    public static function lateral(QueryBuilder $parent, QueryBuilder $inner, string $alias, string $direction, int $limit): QueryBuilder {

        $parent->join(new Expression("LATERAL (".$inner->toSql().") as ".$alias), fn($join) => $join->whereRaw("1 = 1"));
        $parent->addBinding($inner->getBindings(), "join");

        return $parent->select(["{$alias}.search_id as search_id", "{$alias}.search_date as search_date"])
            ->orderBy("search_date", $direction)->orderBy("search_id", $direction)->limit($limit);

    }

    public static function forceIndex(Builder $source, string $name): void {

        $source->forceIndex($source->getQuery()->getGrammar()->wrap($name));

    }

}

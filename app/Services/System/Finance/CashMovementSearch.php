<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Models\System\Finance\{CashRegister, CashSession};
use App\Models\System\Organizations\{User};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Database\Query\{Builder as QueryBuilder, Expression};

final class CashMovementSearch {

    private const TEXT_INDEX = "cash_movements_text_page_idx";
    private const ASCII_INDEX = "cash_movements_ascii_page_idx";
    private const USER_INDEX = "cash_movements_user_text_page_idx";

    public function __construct(private readonly string $search, private readonly bool $preferSessionIndex = false) {

    }

    public function page(Builder $base, string $direction, int $limit): Builder {

        $candidates = $this->candidates($base, $direction, $limit);

        return (clone $base)
            ->joinSub($candidates, "cash_text_page", fn($join) => $join->on("cash_movements.id", "=", "cash_text_page.search_id"))
            ->reorder()->orderBy("cash_movements.occurred_at", $direction)->orderBy("cash_movements.id", $direction)
            ->limit($limit);

    }

    public function maximumId(Builder $base): ?int {

        $id = $this->candidates($base, "desc", 1, true)->value("search_id");

        return $id === null ? null : (int) $id;

    }

    public function exceedsTextLimit(Builder $base, int $limit): bool {

        // CSV only: a bounded direct-text set already exceeding the report limit needs no catalog probes.
        $direct = $this->mergeParts($base, $this->textSources($base, "desc", $limit + 1, false), "desc", $limit + 1);

        return $base->getQuery()->newQuery()->fromSub($direct, "cash_text_export_limit")->count() > $limit;

    }

    private function candidates(Builder $base, string $direction, int $limit, bool $byId = false): QueryBuilder {

        $parts = $this->textSources($base, $direction, $limit, $byId);

        // DISTINCT/LIMIT materializes this CTE once, shared by the result and its optional Kth-row bound.
        $direct = $this->mergeParts($base, $parts, $direction, $limit, $byId);

        $directRows = $base->getQuery()->newQuery()->from("cash_text_direct")->select(["search_id", "search_occurred_at"]);
        $order = $byId ? "search_id ".strtoupper($direction) : "search_occurred_at ".strtoupper($direction).", search_id ".strtoupper($direction);
        $ranked = $base->getQuery()->newQuery()->from("cash_text_direct")
            ->select(["search_id", "search_occurred_at"])->selectRaw("ROW_NUMBER() OVER (ORDER BY {$order}) as search_rank");

        $threshold = $base->getQuery()->newQuery()->fromSub($ranked, "cash_text_ranked")
            ->select(["search_id", "search_occurred_at"])->where("search_rank", $limit);

        $catalogBase = $this->withThreshold($base, $direction, $byId);
        $candidates = $this->mergeParts($base, [
            $directRows,
            $this->registerSource($catalogBase, $direction, $limit, $byId),
            $this->userSource($catalogBase, $direction, $limit, $byId),
        ], $direction, $limit, $byId);

        // Only grammar-generated SQL enters WITH; values remain in declaration/reference binding order.

        $sql = "WITH cash_text_direct AS (".$direct->toSql()."), cash_text_threshold AS (".$threshold->toSql().") ".$candidates->toSql();

        $bindings = array_merge($direct->getBindings(), $threshold->getBindings(), $candidates->getBindings());

        return $base->getQuery()->newQuery()->fromRaw("(".$sql.") as cash_text_candidates", $bindings)
            ->select(["search_id", "search_occurred_at"]);

    }

    private function withThreshold(Builder $base, string $direction, bool $byId): Builder {

        $id = new Expression("(SELECT search_id FROM cash_text_threshold)");
        $date = new Expression("(SELECT search_occurred_at FROM cash_text_threshold)");
        $better = strtolower($direction) === "asc" ? "<" : ">";

        // K direct matches already fill the page: catalog rows below their inclusive last tuple cannot enter it.
        // With fewer than K, the CTE is empty and every catalog candidate remains eligible.
        return (clone $base)->where(function($bound) use ($id, $date, $better, $byId) {

            $bound->whereRaw("NOT EXISTS (SELECT 1 FROM cash_text_threshold)");

            if($byId) {

                $bound->orWhere("cash_movements.id", $better."=", $id);

            }else {

                $bound->orWhere("cash_movements.occurred_at", $better, $date)
                    ->orWhere(fn($sameDate) => $sameDate->where("cash_movements.occurred_at", "=", $date)
                        ->where("cash_movements.id", $better."=", $id));

            }

        });

    }

    private function mergeParts(Builder $base, array $parts, string $direction, int $limit, bool $byId = false): QueryBuilder {

        $union = array_shift($parts);

        foreach($parts as $part) {

            $union->unionAll($part);

        }

        // A global top-K row belongs to a source's top K, including each catalog parent's top K.
        $candidates = $base->getQuery()->newQuery()->fromSub($union, "cash_text_sources")
            ->select(["search_id", "search_occurred_at"])->distinct();

        return $this->orderCandidates($candidates, $direction, $limit, $byId);

    }

    private function textSources(Builder $base, string $direction, int $limit, bool $byId): array {

        $pattern = "%".$this->search."%";

        $sources = [];

        $asciiPattern = $this->asciiPattern();

        foreach([0, 1] as $ascii) {

            foreach([0, 1] as $long) {

                $source = (clone $base)->where("cash_movements.search_text_is_ascii", $ascii)
                    ->where("cash_movements.search_note_is_long", $long);

                $useAscii = $ascii === 1 && $long === 0 && $asciiPattern !== null;

                if($useAscii) {

                    // Printable ASCII LIKE has the same literals/wildcards after ASCII case folding.
                    // Both complete original fields are ASCII; the prefix covers the complete short note.
                    $source->where(fn($text) => $text
                        ->whereRaw("cash_movements.search_reference_ascii LIKE CONVERT(? USING ascii) COLLATE ascii_bin", [$asciiPattern])
                        ->orWhereRaw("cash_movements.search_note_ascii LIKE CONVERT(? USING ascii) COLLATE ascii_bin", [$asciiPattern]));

                }else {

                    $note = $long === 0 ? "cash_movements.search_note_prefix" : "cash_movements.note";
                    $source->where(fn($text) => $text->where("cash_movements.reference", "like", $pattern)->orWhere($note, "like", $pattern));

                }

                if($long === 0) {

                    // The measured optimizer otherwise chose a noncovering status/date scan for rare contains.
                    $this->forceIndex($source, $useAscii ? self::ASCII_INDEX : self::TEXT_INDEX);

                }

                $sources[] = $this->part($source, $direction, $limit, $byId);

            }

        }

        return $sources;

    }

    private function userSource(Builder $base, string $direction, int $limit, bool $byId): QueryBuilder {

        $users = User::query()->select("users.id as search_user_id")
            ->where("users.name", "like", "%".$this->search."%")->setEagerLoads([]);

        $source = (clone $base)->whereColumn("cash_movements.user_id", "cash_text_user_matches.search_user_id");

        if(!$byId) {

            $this->forceIndex($source, self::USER_INDEX);

        }

        $parent = $base->getQuery()->newQuery()->fromSub($users, "cash_text_user_matches");

        $part = $this->part($source, $direction, $limit, $byId);

        if(!$byId) {

            // These first two values are constant per parent. Naming the complete index prefix
            // lets MySQL retain index order for its correlated ref lookup instead of sorting its history.
            $part->reorder()->orderBy("cash_movements.user_id", $direction)->orderBy("cash_movements.status", $direction)
                ->orderBy("cash_movements.occurred_at", $direction)->orderBy("cash_movements.id", $direction);

        }

        return $this->lateralPart($parent, $part, "cash_text_user_rows", $direction, $limit, $byId);

    }

    private function registerSource(Builder $base, string $direction, int $limit, bool $byId): QueryBuilder {

        $registers = CashRegister::query()->select("cash_registers.id as search_register_id")
            ->where(fn($names) => $names->where("cash_registers.name", "like", "%".$this->search."%")->orWhere("cash_registers.code", "like", "%".$this->search."%"));

        // Necessary preguard only: a matching movement has a scoped session in this register.
        // This does not establish movement eligibility or scan sessions against the movement cursor.
        // The lateral children retain every movement filter and the complete cursor boundary.

        $presence = CashSession::query()->selectRaw("1")
            ->whereColumn("cash_sessions.cash_register_id", "cash_registers.id")
            ->limit(1);

        $registers->whereExists($presence->toBase())->distinct();

        $session = CashSession::query()->selectRaw("1")
            ->whereColumn("cash_sessions.id", "cash_movements.cash_session_id")
            ->whereColumn("cash_sessions.cash_register_id", "cash_text_register_matches.search_register_id")
            ->limit(1);

        $source = (clone $base)->where($session, 1);
        $parent = $base->getQuery()->newQuery()->fromSub($registers, "cash_text_register_matches");

        if($byId) {

            // The base schema's incrementing ID is the primary key; this snapshot is ordered by ID, not date.
            $this->forceIndex($source, "PRIMARY");

            $part = $this->part($source, $direction, $limit, true);

        }else {

            $parts = [];

            foreach([0, 1] as $ascii) {

                foreach([0, 1] as $long) {

                    $partition = (clone $source)->where("cash_movements.search_text_is_ascii", $ascii)
                        ->where("cash_movements.search_note_is_long", $long);
                    // Fixed status/flags make the covering date range skip canceled groups before its top-K.

                    $this->forceIndex($partition, self::ASCII_INDEX);

                    $parts[] = $this->part($partition, $direction, $limit, false);

                }

            }

            $part = $this->mergeParts($base, $parts, $direction, $limit);

        }

        return $this->lateralPart($parent, $part, "cash_text_register_rows", $direction, $limit, $byId);

    }

    private function lateralPart(QueryBuilder $parent, QueryBuilder $inner, string $alias, string $direction, int $limit, bool $byId): QueryBuilder {

        // Laravel 10 has no joinLateral; SQL comes from its grammar and values retain join bindings.
        $parent->join(new Expression("LATERAL (".$inner->toSql().") as ".$alias), fn($join) => $join->whereRaw("1 = 1"));

        $parent->addBinding($inner->getBindings(), "join");
        $parent->select(["{$alias}.search_id as search_id", "{$alias}.search_occurred_at as search_occurred_at"]);

        return $this->orderCandidates($parent, $direction, $limit, $byId);

    }

    private function part(Builder $source, string $direction, int $limit, bool $byId): QueryBuilder {

        $source->setEagerLoads([])->select(["cash_movements.id as search_id", "cash_movements.occurred_at as search_occurred_at"])->reorder();

        if(!$byId) {

            $source->orderBy("cash_movements.occurred_at", $direction);

        }

        return $source->orderBy("cash_movements.id", $direction)->limit($limit)->toBase();

    }

    private function orderCandidates(QueryBuilder $query, string $direction, int $limit, bool $byId): QueryBuilder {

        if(!$byId) {

            $query->orderBy("search_occurred_at", $direction);

        }

        return $query->orderBy("search_id", $direction)->limit($limit);

    }

    private function asciiPattern(): ?string {

        if(!preg_match("/^[\\x20-\\x7e]*$/D", $this->search) || str_contains($this->search, "\\")) {

            return null;

        }

        // PHP 8.1 strtolower depends on locale; this mapping always folds only ASCII A-Z.
        return "%".strtr($this->search, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")."%";

    }

    private function forceIndex(Builder $source, string $name): void {

        // An exact session predicate already has a selective FK/date access path, including MAX by ID.
        // Do not override that choice with a historical text/user range or the primary-key scan.
        if(!$this->preferSessionIndex) {

            $source->forceIndex($source->getQuery()->getGrammar()->wrap($name));

        }

    }

}

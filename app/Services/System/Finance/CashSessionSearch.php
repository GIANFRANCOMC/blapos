<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Models\System\Finance\{CashRegister};
use App\Models\System\Organizations\{User};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Database\Query\{Expression};

final class CashSessionSearch {

    private const TEXT_INDEX = "cash_sessions_text_page_idx";
    private const ASCII_INDEX = "cash_sessions_ascii_page_idx";
    private const OPENED_INDEX = "cash_sessions_opened_text_page_idx";
    private const CLOSED_INDEX = "cash_sessions_closed_text_page_idx";

    public function __construct(
        private readonly string $term,
        private readonly ?string $status = null,
        private readonly bool $preferRegisterIndex = false,
    ) {

    }

    public function page(Builder $base, string $direction, int $limit): Builder {

        // Catalog FK/date lookups are cheap even when a session has a long observation.
        $catalogs = CashTextCandidates::merge($base, $this->catalogSources($base, $direction, $limit), $direction, $limit);
        $catalogRows = $base->getQuery()->newQuery()->from("cash_session_catalog")
            ->select(["search_id", "search_date"]);
        $order = "search_date ".strtoupper($direction).", search_id ".strtoupper($direction);
        $ranked = $base->getQuery()->newQuery()->from("cash_session_catalog")
            ->select(["search_id", "search_date"])->selectRaw("ROW_NUMBER() OVER (ORDER BY {$order}) as search_rank");
        $threshold = $base->getQuery()->newQuery()->fromSub($ranked, "cash_session_ranked")
            ->select(["search_id", "search_date"])->where("search_rank", $limit)->limit(1);
        $parts = $this->textSources($this->withThreshold($base, $direction), $direction, $limit);
        $candidates = CashTextCandidates::merge($base, [$catalogRows, ...$parts], $direction, $limit);
        $sql = "WITH cash_session_catalog AS (".$catalogs->toSql()."), cash_session_threshold AS (".$threshold->toSql().") ".$candidates->toSql();
        $bindings = array_merge($catalogs->getBindings(), $threshold->getBindings(), $candidates->getBindings());
        $result = $base->getQuery()->newQuery()->fromRaw("(".$sql.") as cash_session_candidates", $bindings)
            ->select(["search_id", "search_date"]);

        return CashTextCandidates::hydrate($base, $result, "opened_at", $direction, $limit);

    }

    /** The caller owns a new REPEATABLE READ transaction covering candidates and hydration. */
    public function pageInSnapshot(Builder $base, string $direction, int $limit): Builder {

        if($base->getConnection()->transactionLevel() === 0) {

            throw new \LogicException("Session candidate reads require the caller's REPEATABLE READ transaction.");

        }

        $catalogs = CashTextCandidates::merge($base, $this->catalogSources($base, $direction, $limit), $direction, $limit)->get()->all();
        $textBase = clone $base;

        if(count($catalogs) === $limit) {

            $threshold = $catalogs[$limit - 1];
            $better = $direction === "asc" ? "<" : ">";
            $textBase->where("cash_sessions.opened_at", $better."=", $threshold->search_date)
                ->where(fn($bound) => $bound
                    ->where("cash_sessions.opened_at", $better, $threshold->search_date)
                    ->orWhere("cash_sessions.id", $better."=", $threshold->search_id));

        }

        $texts = CashTextCandidates::merge($base, $this->textSources($textBase, $direction, $limit), $direction, $limit)->get()->all();
        $rows = [];

        // Each side is already distinct and limited to K; retain at most 2K scalar tuples.
        foreach([...$catalogs, ...$texts] as $row) $rows[(string) $row->search_id] = $row;

        usort($rows, static function($left, $right) use ($direction): int {

            $dateOrder = strcmp($left->search_date, $right->search_date);
            $leftId = (string) $left->search_id;
            $rightId = (string) $right->search_id;
            $idOrder = (strlen($leftId) <=> strlen($rightId)) ?: strcmp($leftId, $rightId);
            $order = $dateOrder ?: $idOrder;

            return $direction === "asc" ? $order : -$order;

        });

        $ids = array_map(static fn($row) => $row->search_id, array_slice($rows, 0, $limit));

        return (clone $base)->whereIn("cash_sessions.id", $ids)->reorder()
            ->orderBy("cash_sessions.opened_at", $direction)->orderBy("cash_sessions.id", $direction)->limit($limit);

    }

    private function statuses(): array {

        return $this->status === null ? ["open", "closed", "canceled"] : [$this->status];

    }

    private function textSources(Builder $base, string $direction, int $limit): array {

        $parts = [];
        $pattern = "%".$this->term."%";
        $asciiPattern = CashLikePattern::asciiContains($this->term);

        foreach($this->statuses() as $status) {

            foreach([0, 1] as $ascii) {

                if($ascii === 1 && $asciiPattern === false) continue;

                foreach([0, 1] as $long) {

                    $source = (clone $base)->where("cash_sessions.status", $status)
                        ->where("cash_sessions.search_observation_is_ascii", $ascii)
                        ->where("cash_sessions.search_observation_is_long", $long);
                    $useAscii = $ascii === 1 && $long === 0 && is_string($asciiPattern);

                    if($useAscii) {

                        $source->whereRaw("cash_sessions.search_observation_ascii LIKE CONVERT(? USING ascii) COLLATE ascii_bin", [$asciiPattern]);

                    }else {

                        $column = $long === 0 ? "search_observation_prefix" : "observation";
                        $source->where("cash_sessions.".$column, "like", $pattern);

                    }

                    $this->forceIndex($source, $useAscii || $long === 1 ? self::ASCII_INDEX : self::TEXT_INDEX);
                    $parts[] = CashTextCandidates::part($source, "opened_at", $direction, $limit);

                }

            }

        }

        return $parts;

    }

    private function catalogSources(Builder $base, string $direction, int $limit): array {

        $registers = CashRegister::query()->select("cash_registers.id as catalog_id")
            ->where(fn($names) => $names->where("cash_registers.name", "like", "%".$this->term."%")
                ->orWhere("cash_registers.code", "like", "%".$this->term."%"));
        $users = User::query()->select("users.id as catalog_id")
            ->where("users.name", "like", "%".$this->term."%")->setEagerLoads([]);
        $parts = [];

        foreach([
            ["cash_register_id", $registers, "cash_sessions_register_open_idx"],
            ["opened_by", $users, self::OPENED_INDEX],
            ["closed_by", $users, self::CLOSED_INDEX],
        ] as [$column, $catalog, $index]) {

            $sourceParts = [];

            foreach($this->statuses() as $status) {

                $source = (clone $base)->where("cash_sessions.status", $status)
                    ->whereColumn("cash_sessions.".$column, "cash_session_parent.catalog_id");
                $this->forceIndex($source, $index);
                $sourceParts[] = CashTextCandidates::part($source, "opened_at", $direction, $limit, [$column, "status"]);

            }

            $inner = CashTextCandidates::merge($base, $sourceParts, $direction, $limit);
            $parent = $base->getQuery()->newQuery()->fromSub(clone $catalog, "cash_session_parent");
            $parts[] = CashTextCandidates::lateral($parent, $inner, "cash_session_rows", $direction, $limit);

        }

        return $parts;

    }

    private function forceIndex(Builder $source, string $index): void {

        // An exact register filter can be much narrower than a status/text partition.
        if(!$this->preferRegisterIndex) CashTextCandidates::forceIndex($source, $index);

    }

    private function withThreshold(Builder $base, string $direction): Builder {

        $id = new Expression("(SELECT search_id FROM cash_session_threshold)");
        $date = new Expression("(SELECT search_date FROM cash_session_threshold)");
        $better = $direction === "asc" ? "<" : ">";

        return (clone $base)->where(fn($bound) => $bound
            ->whereRaw("NOT EXISTS (SELECT 1 FROM cash_session_threshold)")
            ->orWhere("cash_sessions.opened_at", $better, $date)
            ->orWhere(fn($sameDate) => $sameDate->where("cash_sessions.opened_at", "=", $date)
                ->where("cash_sessions.id", $better."=", $id)));

    }

}

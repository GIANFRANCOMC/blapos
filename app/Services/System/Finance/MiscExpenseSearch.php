<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use Illuminate\Database\Eloquent\{Builder};

final class MiscExpenseSearch {

    private const TEXT_INDEX = "misc_expenses_text_page_idx";
    private const ASCII_INDEX = "misc_expenses_ascii_page_idx";

    public function __construct(
        private readonly string $term,
        private readonly ?string $status = null,
        private readonly bool $preferScopeIndex = false,
    ) {

    }

    public function page(Builder $base, string $direction, int $limit): Builder {

        $parts = [];
        $pattern = "%".$this->term."%";
        $asciiPattern = CashLikePattern::asciiContains($this->term);

        foreach($this->status === null ? ["active", "canceled"] : [$this->status] as $status) {

            foreach([0, 1] as $ascii) {

                if($ascii === 1 && $asciiPattern === false) continue;

                foreach([0, 1] as $long) {

                    $source = (clone $base)->where("misc_expenses.status", $status)
                        ->where("misc_expenses.search_text_is_ascii", $ascii)
                        ->where("misc_expenses.search_details_are_long", $long);
                    $useAscii = $ascii === 1 && $long === 0 && is_string($asciiPattern);
                    $source->where(function($text) use ($pattern, $asciiPattern, $long, $useAscii): void {

                        foreach(["concept", "reference", "description", "observation"] as $column) {

                            if($useAscii) {

                                $text->orWhereRaw("misc_expenses.search_{$column}_ascii LIKE CONVERT(? USING ascii) COLLATE ascii_bin", [$asciiPattern]);

                            }else {

                                $field = $long === 0 && in_array($column, ["description", "observation"], true)
                                    ? "search_{$column}_prefix" : $column;
                                $text->orWhere("misc_expenses.".$field, "like", $pattern);

                            }

                        }

                    });
                    // Empty allowed-ID sets retain only NULL-linked expenses. Let their FK indexes
                    // win instead of forcing a complete historical text partition to find a few rows.
                    if(!$this->preferScopeIndex) CashTextCandidates::forceIndex($source, $useAscii || $long === 1 ? self::ASCII_INDEX : self::TEXT_INDEX);
                    $parts[] = CashTextCandidates::part($source, "expense_date", $direction, $limit);

                }

            }

        }

        return CashTextCandidates::hydrate($base, CashTextCandidates::merge($base, $parts, $direction, $limit), "expense_date", $direction, $limit);

    }

}

<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use Illuminate\Database\Eloquent\{Model};
use Illuminate\Pagination\{Cursor, CursorPaginator};

final class CashCursorPaginator extends CursorPaginator {

    private array $signedCursors = [];

    public function __construct($items, int $perPage, ?Cursor $cursor, array $options, private readonly string $entity, private readonly array $filters, private readonly ?int $actorId) {

        parent::__construct($items, $perPage, $cursor, $options);

    }

    public function getParametersForItem($item) {

        if($item instanceof Model) {

            $date = CashCursorPagination::dateColumn($this->entity);

            // SQL DATE columns must stay dates, independent of Eloquent's Carbon presentation.
            return [$date => $item->getRawOriginal($date), "id" => $item->getRawOriginal("id")];

        }

        return parent::getParametersForItem($item);

    }

    public function url($cursor) {

        $token = $this->signedCursor($cursor);

        return $this->path()."?".http_build_query(array_merge($this->query, ["cursor" => $token]), "", "&", PHP_QUERY_RFC3986).$this->buildFragment();

    }

    public function toArray() {

        $next = $this->nextCursor();
        $previous = $this->previousCursor();

        return [
            "pagination_type" => "cursor", "data" => $this->items->toArray(),
            "path" => $this->path(), "per_page" => $this->perPage(), "count" => $this->count(),
            "next_cursor" => $next === null ? null : $this->signedCursor($next),
            "prev_cursor" => $previous === null ? null : $this->signedCursor($previous),
            "next_page_url" => $next === null ? null : $this->url($next),
            "prev_page_url" => $previous === null ? null : $this->url($previous),
            "has_next_page" => $next !== null, "has_previous_page" => $previous !== null,
        ];

    }

    private function signedCursor(Cursor $cursor): string {

        $key = $cursor->encode();

        return $this->signedCursors[$key] ??= CashCursorPagination::encode($cursor, $this->entity, $this->filters, $this->perPage, $this->actorId);

    }

}

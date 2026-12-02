<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use Illuminate\Pagination\{Cursor, CursorPaginator};

final class CustomerCursorPaginator extends CursorPaginator {

    private array $tokens = [];

    public function __construct($items, int $perPage, ?Cursor $cursor, array $options, private readonly string $context, private readonly int $expires) {

        parent::__construct($items, $perPage, $cursor, $options);

    }

    public function url($cursor) {

        return $this->path()."?".http_build_query(array_merge($this->query, ["cursor" => $this->token($cursor)]), "", "&", PHP_QUERY_RFC3986).$this->buildFragment();

    }

    public function toArray() {

        $next = $this->nextCursor();
        $previous = $this->previousCursor();

        return [
            "pagination_type" => "cursor", "data" => $this->items->toArray(), "path" => $this->path(), "per_page" => $this->perPage(), "count" => $this->count(),
            "next_cursor" => $next === null ? null : $this->token($next), "prev_cursor" => $previous === null ? null : $this->token($previous),
            "next_page_url" => $next === null ? null : $this->url($next), "prev_page_url" => $previous === null ? null : $this->url($previous),
            "has_next_page" => $next !== null, "has_previous_page" => $previous !== null,
        ];

    }

    private function token(Cursor $cursor): string {

        return $this->tokens[$cursor->encode()] ??= CustomerCursorPagination::encode($cursor, $this->context, $this->expires);

    }

}

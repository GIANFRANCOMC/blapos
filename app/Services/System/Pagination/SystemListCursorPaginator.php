<?php

declare(strict_types=1);

namespace App\Services\System\Pagination;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\{Cursor, CursorPaginator};
use Illuminate\Support\Str;

final class SystemListCursorPaginator extends CursorPaginator {

    private readonly ?Cursor $nextBoundary;
    private readonly ?Cursor $previousBoundary;
    private array $tokens = [];

    public function __construct($items, int $size, ?Cursor $cursor, array $options, private readonly Closure $encode) {
        parent::__construct($items, $size, $cursor, $options);
        // Directories can decorate or replace rows after the SQL query.
        $this->nextBoundary = parent::nextCursor();
        $this->previousBoundary = parent::previousCursor();
    }

    public function nextCursor(): ?Cursor { return $this->nextBoundary; }

    public function previousCursor(): ?Cursor { return $this->previousBoundary; }

    public function getParametersForItem($item): array {
        if(!$item instanceof Model) return parent::getParametersForItem($item);

        // A model cast can change the comparison value, for example DATE to a datetime.
        $attributes = $item->getRawOriginal();
        $keys = [];
        foreach($this->parameters as $parameter) {
            $key = array_key_exists($parameter, $attributes) ? $parameter : Str::afterLast($parameter, ".");
            if(!array_key_exists($key, $attributes)) return parent::getParametersForItem($item);
            $keys[$parameter] = $attributes[$key];
        }
        return $keys;
    }

    public function url($cursor): ?string {
        if($cursor === null) return null;

        $parameters = array_merge($this->query, [$this->getCursorName() => $this->token($cursor)]);
        return $this->path()."?".http_build_query($parameters, "", "&", PHP_QUERY_RFC3986).$this->buildFragment();
    }

    public function toArray(): array {
        return [
            "pagination_type" => "cursor",
            "data" => $this->items->toArray(),
            "path" => $this->path(),
            "per_page" => $this->perPage(),
            "count" => $this->count(),
            "next_cursor" => $this->nextBoundary ? $this->token($this->nextBoundary) : null,
            "prev_cursor" => $this->previousBoundary ? $this->token($this->previousBoundary) : null,
            "next_page_url" => $this->url($this->nextBoundary),
            "prev_page_url" => $this->url($this->previousBoundary),
            "has_next_page" => $this->nextBoundary !== null,
            "has_previous_page" => $this->previousBoundary !== null,
        ];
    }

    private function token(Cursor $cursor): string {
        return $this->tokens[$cursor->encode()] ??= ($this->encode)($cursor);
    }
}

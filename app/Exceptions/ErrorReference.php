<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Support\{Str};

/** Request-owned state. Client identifiers are never reused. */
final class ErrorReference {

    public const ATTRIBUTE = "blapos.error_reference";
    public const HTTP_ATTRIBUTE = "blapos.error_reference_http";

    public readonly string $id;
    public bool $logged = false;
    public bool $captured = false;
    /** @var array{exception_class: string, file: string, line: int}|null */
    public ?array $exceptionContext = null;

    public function __construct() {

        $this->id = (string) Str::uuid();

    }

}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\{ErrorReference};
use App\Services\Security\HttpErrors\{HttpErrorDestination};
use App\Services\Security\{ErrorReferenceService};
use Closure;
use Illuminate\Http\{Request};
use Symfony\Component\HttpFoundation\{Response};

/** Outermost wrapper covers responses returned before tenant/routing middleware completes. */
final class CorrelateHttpErrors {

    public function __construct(private readonly ErrorReferenceService $references) {

    }

    public function handle(Request $request, Closure $next): Response {

        $request->attributes->remove(ErrorReference::ATTRIBUTE);
        $request->attributes->set(ErrorReference::HTTP_ATTRIBUTE, true);
        $request->attributes->set(HttpErrorDestination::ATTRIBUTE, HttpErrorDestination::central());

        return $this->references->attach($request, $next($request));

    }

}

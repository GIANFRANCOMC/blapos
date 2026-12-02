<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Concerns;

use App\Services\Security\{ErrorReferenceService};
use Exception;
use Illuminate\Http\{JsonResponse};

/**
 * Trait for handling exceptions in controllers
 * Provides centralized exception handling
 */
trait HandlesExceptions {

    /**
     * Handle exception and return error response
     *
     * @param  Exception  $e Exception instance
     * @param  string  $operation Operation name (create, update, delete, etc.)
     */
    protected function handleException(Exception $e, string $operation = "operation"): JsonResponse {

        return app(ErrorReferenceService::class)->attach(
            request(),
            $this->errorResponse("exception_{$operation}", ["message" => "No pudimos completar la operación. Revisa su estado antes de volver a intentarlo."]),
            $e
        );

    }

}

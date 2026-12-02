<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Services\Security\HttpErrors\{HttpErrorPersistenceService};
use Illuminate\Foundation\Http\Events\{RequestHandled};

final class PersistHttpError {

    public function __construct(private readonly HttpErrorPersistenceService $persistence) {

    }

    public function handle(RequestHandled $event): void {

        $this->persistence->capture($event->request, $event->response);

    }

}

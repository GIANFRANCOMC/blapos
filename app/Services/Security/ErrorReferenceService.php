<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Exceptions\{ErrorReference};
use App\Services\Security\HttpErrors\{HttpErrorDestination, HttpErrorSpool};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Log\{LogManager, Logger};
use Illuminate\Routing\{Route};
use Illuminate\Support\Facades\{Log};
use Symfony\Component\HttpFoundation\{JsonResponse as SymfonyJsonResponse, Response};
use Throwable;

/** Correlates HTTP errors without database queries or request/exception contents. */
final class ErrorReferenceService {

    public function reference(Request $request): ErrorReference {

        $reference = $request->attributes->get(ErrorReference::ATTRIBUTE);

        if(!$reference instanceof ErrorReference) {

            $reference = new ErrorReference;
            $request->attributes->set(ErrorReference::ATTRIBUTE, $reference);

        }

        return $reference;

    }

    public function remember(Request $request, Throwable $exception): ErrorReference {

        $reference = $this->reference($request);

        if($reference->exceptionContext === null) {

            $file = str_replace("\\", "/", $exception->getFile());
            $base = rtrim(str_replace("\\", "/", base_path()), "/")."/";
            $reference->exceptionContext = [
                "exception_class" => explode("\0", get_class($exception), 2)[0],
                "file" => str_starts_with($file, $base) ? substr($file, strlen($base)) : basename($file),
                "line" => $exception->getLine(),
            ];

        }

        return $reference;

    }

    public function attach(Request $request, Response $response, ?Throwable $exception = null): Response {

        $status = $response->getStatusCode();

        if($status < 400 || $status > 599) return $response;

        $reference = $exception === null ? $this->reference($request) : $this->remember($request, $exception);
        $response->headers->set("X-Error-ID", $reference->id);
        $response->headers->set("Cache-Control", "no-store, private");
        $response->headers->set("Pragma", "no-cache");
        $response->headers->remove("ETag");
        $response->headers->remove("Last-Modified");

        if($response instanceof SymfonyJsonResponse) {

            $payload = $response instanceof JsonResponse ? $response->getData() : json_decode($response->getContent());

            if(is_object($payload)) {

                $payload->error_id = $reference->id;
                $response->setData($payload);
                $response->headers->remove("Content-Length");

            }

        }

        // Illuminate JSON retains its original data after Router::prepareResponse clears a HEAD body.
        // setData above must not reintroduce that representation during either middleware finalization.

        if($request->isMethod("HEAD")) {

            $response->setContent(null);

            // Symfony may already have cleared the JSON representation; its old length cannot describe error_id.

            if($response instanceof SymfonyJsonResponse) $response->headers->remove("Content-Length");

        }

        return $response;

    }

    /** Called once when RequestHandled exposes the final response, including middleware transformations. */
    public function log(Request $request, int $status): void {

        $reference = $this->reference($request);

        if(!$reference->logged) {

            // SQL failures can embed credentials and request values in messages and trace arguments.
            $context = ["error_id" => $reference->id, "status" => $status, "method" => $request->method()];

            $route = $request->route();

            if($route instanceof Route) {

                $context["route_name"] = $route->getName();
                $context["route_template"] = $route->uri();

            }

            $destination = $request->attributes->get(HttpErrorDestination::ATTRIBUTE);

            if($destination instanceof HttpErrorDestination && $destination->type === "tenant") $context["tenant_id"] = $destination->tenantUuid;

            if($reference->exceptionContext !== null) $context += $reference->exceptionContext;

            $reference->logged = true;

            try {

                // Bypass Laravel's inherited shared context without mutating business logging state.
                $logger = Log::getFacadeRoot();

                $logger = $logger instanceof LogManager ? $logger->driver() : $logger;
                $logger = $logger instanceof Logger ? $logger->getLogger() : $logger;
                $logger->log($status >= 500 ? "error" : "warning", "http_error", $context);

            }catch(Throwable $failure) {

                HttpErrorSpool::alarm("safe_log_failed");

            }

        }

    }

}

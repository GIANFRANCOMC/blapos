<?php

namespace App\Exceptions;

use App\Services\Security\{ErrorReferenceService};
use Illuminate\Auth\{AuthenticationException};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Foundation\Exceptions\{Handler as ExceptionHandler};
use Illuminate\Http\{Request};
use Illuminate\Routing\Exceptions\{InvalidSignatureException};
use Illuminate\Support\{ViewErrorBag};
use Symfony\Component\HttpKernel\Exception\{HttpException, HttpExceptionInterface, NotFoundHttpException};
use Throwable;
use WeakMap;

class Handler extends ExceptionHandler {

    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        "current_password",
        "password",
        "password_confirmation",
        "admin_password",
        "admin_password_confirmation",
    ];

    /** Keys expire with the exception; no Request or payload is placed in shared view state. */
    private ?WeakMap $errorReferences = null;

    public function report(Throwable $e) {

        $request = $this->container->bound("request") ? $this->container->make("request") : null;

        if($request instanceof Request && (!$this->container->runningInConsole() || $request->attributes->get(ErrorReference::HTTP_ATTRIBUTE) === true)) {

            // Custom renderers determine the actual status; finalization logs it once instead of logging twice.
            app(ErrorReferenceService::class)->remember($request, $e);

            return;

        }

        parent::report($e);

    }

    public function render($request, Throwable $e) {

        $reference = app(ErrorReferenceService::class)->remember($request, $e);
        $this->errorReferences ??= new WeakMap;
        $this->errorReferences[$e] = $reference;

        return app(ErrorReferenceService::class)->attach($request, parent::render($request, $e), $e);

    }

    protected function prepareException(Throwable $e) {

        $prepared = parent::prepareException($e);

        if(isset($this->errorReferences[$e])) $this->errorReferences[$prepared] = $this->errorReferences[$e];

        return $prepared;

    }

    protected function prepareResponse($request, Throwable $e) {

        // Public environments remain safe if debug was accidentally enabled.
        if(!$this->isHttpException($e) && !$this->allowsDevelopmentDiagnostics()) {

            $original = $e;
            $e = new HttpException(500, trans("http.500"), $original);
            $this->errorReferences ??= new WeakMap;
            $this->errorReferences[$e] = app(ErrorReferenceService::class)->reference($request);

        }

        return parent::prepareResponse($request, $e);

    }

    protected function renderHttpException(HttpExceptionInterface $e) {

        $this->registerErrorViewPaths();

        $specific = "errors.".$e->getStatusCode();
        $fallback = "errors.".intdiv($e->getStatusCode(), 100)."xx";
        // Laravel ships extra numeric pages (for example 402). Prefer the application's correlated UI.
        $view = view()->exists($specific) ? $specific : (view()->exists($fallback) ? $fallback : $this->getHttpExceptionView($e));

        if($view) {

            try {

                return response()->view($view, [
                    "errors" => new ViewErrorBag,
                    "exception" => $e,
                    "_errorReferenceState" => $this->errorReferences[$e] ?? null,
                    "statusCode" => $e->getStatusCode(),
                ], $e->getStatusCode(), $e->getHeaders());

            }catch(Throwable $failure) {

                if($this->allowsDevelopmentDiagnostics()) throw $failure;

                $this->report($failure);

            }

        }

        return $this->convertExceptionToResponse($e);

    }

    protected function renderExceptionContent(Throwable $e) {

        return $this->allowsDevelopmentDiagnostics()
            ? parent::renderExceptionContent($e)
            : $this->renderExceptionWithSymfony($e, false);

    }

    protected function unauthenticated($request, AuthenticationException $exception) {
        return $this->shouldReturnJson($request, $exception)
            ? response()->json(["message" => trans("http.401")], 401)
            : parent::unauthenticated($request, $exception);
    }

    protected function convertExceptionToArray(Throwable $e) {

        if(!$this->isHttpException($e) && $this->allowsDevelopmentDiagnostics()) return parent::convertExceptionToArray($e);

        if(!$this->isHttpException($e) || $e->getStatusCode() >= 500) {
            return ["message" => trans("http.500")];
        }

        if($e instanceof InvalidSignatureException) {
            return ["message" => trans("http.invalid_signature")];
        }

        $status = $e->getStatusCode();
        $message = $e->getMessage();
        $previous = $e->getPrevious();
        $useDefault = match (true) {
            $message === "", in_array($status, [405, 419, 429], true) => true,
            $e instanceof NotFoundHttpException => $previous !== null || str_starts_with($message, "The route "),
            $previous instanceof AuthorizationException => $message === (new AuthorizationException)->getMessage()
                || ($previous->hasStatus() && !$previous->response()?->message()),
            default => false,
        };

        if(!$useDefault) return ["message" => $message];

        return ["message" => trans("http")[$status] ?? trans("http.request_failed")];

    }

    private function allowsDevelopmentDiagnostics(): bool {

        return config("app.debug") && app()->environment(["local", "testing"]);

    }

}

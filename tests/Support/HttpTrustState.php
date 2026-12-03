<?php

declare(strict_types=1);

namespace Tests\Support;

use ReflectionProperty;
use Symfony\Component\HttpFoundation\{Request};

/** Restore process-wide HTTP trust settings after tests exercising real middleware. */
final class HttpTrustState {

    private array $hostPatterns;
    private array $hostCache;
    private array $proxies;
    private int $headers;

    public function __construct() {

        // The public getter returns wrapped regexes, which cannot be passed back to
        // setTrustedHosts without changing them. Preserve those two exact arrays.
        $this->hostPatterns = self::hostProperty('trustedHostPatterns')->getValue();
        $this->hostCache = self::hostProperty('trustedHosts')->getValue();
        $this->proxies = Request::getTrustedProxies();
        $this->headers = Request::getTrustedHeaderSet();

    }

    public function restore(): void {

        self::hostProperty('trustedHostPatterns')->setValue(null, $this->hostPatterns);
        self::hostProperty('trustedHosts')->setValue(null, $this->hostCache);
        Request::setTrustedProxies($this->proxies, $this->headers);

    }

    private static function hostProperty(string $name): ReflectionProperty {

        $property = new ReflectionProperty(Request::class, $name);
        $property->setAccessible(true);
        return $property;

    }

}

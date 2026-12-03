<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use Illuminate\Http\{Request};
use Symfony\Component\HttpFoundation\Exception\{SuspiciousOperationException};
use Tests\Support\{HttpTrustState};
use Tests\{TestCase};

final class HttpTrustStateTest extends TestCase {

    public function test_restore_keeps_prior_patterns_cache_proxies_and_header_flags_exactly(): void {

        $original = new HttpTrustState;
        try {

            Request::setTrustedHosts(['^before\\.example\\.test$']);
            Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO);
            $this->assertSame('before.example.test', Request::create('http://before.example.test/')->getHost());
            $patterns = Request::getTrustedHosts();
            $proxies = Request::getTrustedProxies();
            $headers = Request::getTrustedHeaderSet();
            $before = new HttpTrustState;

            Request::setTrustedHosts(['^alpha\\.blapos\\.test$']);
            Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
            $this->assertSame('alpha.blapos.test', Request::create('http://alpha.blapos.test/')->getHost());
            $before->restore();
            $this->assertSame($patterns, Request::getTrustedHosts());
            $this->assertSame($proxies, Request::getTrustedProxies());
            $this->assertSame($headers, Request::getTrustedHeaderSet());
            $this->assertSame('before.example.test', Request::create('http://before.example.test/')->getHost());

        }finally {

            $original->restore();

        }

    }

    public function test_tenant_host_middleware_cannot_poison_a_later_local_error_page(): void {

        $original = new HttpTrustState;
        $request = $this->app->make('request');
        try {

            Request::setTrustedHosts(['^alpha\\.blapos\\.test$']);
            try {

                Request::create('http://localhost/error-check')->getHost();
                $this->fail('A tenant-only host policy should reject localhost before cleanup.');

            }catch(SuspiciousOperationException $failure) {

                $this->assertStringContainsString('Untrusted Host', $failure->getMessage());

            }
            $original->restore();
            $this->app->instance('request', Request::create('http://localhost/error-check'));
            $this->assertStringContainsString('<title>Error 404</title>', view('errors.404')->render());

        }finally {

            $original->restore();
            $this->app->instance('request', $request);

        }

    }

}

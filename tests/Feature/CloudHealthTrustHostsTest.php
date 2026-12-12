<?php

namespace Tests\Feature;

use App\Http\Middleware\CloudHealthTrustHosts;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Tests\TestCase;

class CloudHealthTrustHostsTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);
        TrustHosts::flushState();

        parent::tearDown();
    }

    public function test_cloud_health_probe_ipv6_host_is_allowed_only_for_up(): void
    {
        TrustHosts::at(['^sleeve\.test$'], subdomains: false);
        $middleware = new class(app()) extends CloudHealthTrustHosts
        {
            protected function shouldSpecifyTrustedHosts()
            {
                return true;
            }
        };

        $probe = Request::create('/up', 'GET', [], [], [], [
            'HTTP_HOST' => '[2a05:d014:145b:5611:9b5c::c2]',
        ]);
        $middleware->handle($probe, fn () => new Response('ok'));
        $this->assertSame('[2a05:d014:145b:5611:9b5c::c2]', $probe->getHost());

        $appRequest = Request::create('/login', 'GET', [], [], [], [
            'HTTP_HOST' => 'sleeve.test',
        ]);
        $middleware->handle($appRequest, fn () => new Response('ok'));
        $this->assertSame('sleeve.test', $appRequest->getHost());

        $untrustedRequest = Request::create('/login', 'GET', [], [], [], [
            'HTTP_HOST' => '[2a05:d014:145b:5611:9b5c::c2]',
        ]);
        $middleware->handle($untrustedRequest, fn () => new Response('ok'));
        $this->expectException(SuspiciousOperationException::class);
        $untrustedRequest->getHost();
    }
}

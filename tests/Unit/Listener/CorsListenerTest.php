<?php

declare(strict_types=1);

namespace nlxNeosContent\Tests\Unit\Listener;

use nlxNeosContent\Listener\CorsListener;
use nlxNeosContent\Service\ConfigService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class CorsListenerTest extends TestCase
{
    private const NEOS = 'https://neos.example';

    public function testResponsesForNeosAllowTheNeosOriginOnly(): void
    {
        $response = $this->respond($this->request('GET', self::NEOS));

        static::assertSame(self::NEOS, $response->headers->get('Access-Control-Allow-Origin'));
        static::assertContains('Origin', $response->getVary());
    }

    public function testResponsesForOtherOriginsGetNoCorsHeaders(): void
    {
        $response = $this->respond($this->request('GET', 'https://attacker.example'));

        static::assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function testResponsesGetNoCorsHeadersWhileThePluginIsNotConfigured(): void
    {
        $response = $this->respond($this->request('GET', self::NEOS), '');

        static::assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    private function respond(Request $request, string $neosBaseUrl = self::NEOS): Response
    {
        $response = new Response();
        $this->listener($neosBaseUrl)->onKernelResponse(
            new ResponseEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response)
        );

        return $response;
    }

    private function request(string $method, string $origin): Request
    {
        $request = Request::create('https://shop.example/widgets/foo', $method);
        $request->headers->set('Origin', $origin);

        return $request;
    }

    private function listener(string $neosBaseUrl = self::NEOS): CorsListener
    {
        $configService = $this->createMock(ConfigService::class);
        $configService->method('getBaseUrl')->willReturn($neosBaseUrl);
        $configService->method('isEnabled')->willReturn($neosBaseUrl !== '');

        return new CorsListener($configService);
    }
}

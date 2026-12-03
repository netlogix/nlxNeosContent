<?php

declare(strict_types=1);

namespace nlxNeosContent\Listener;

use nlxNeosContent\Service\ConfigService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Shopware's own CorsListener answers every OPTIONS request and strips CORS headers from storefront
 * responses. This adds them back for the configured Neos origin, so the Neos backend preview can use
 * storefront routes.
 */
#[AsEventListener(method: 'onKernelResponse', priority: -10000)]
readonly class CorsListener
{
    function __construct(private ConfigService $configService)
    {
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!$this->checkOrigin($request)) {
            return;
        }

        $response = $event->getResponse();
        $response->headers->set('Access-Control-Allow-Origin', (string) $request->headers->get('origin'));
        $response->setVary('Origin', false);
        $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,PUT,PATCH,DELETE');
        $response->headers->set('Access-Control-Allow-Headers', '*');
        $response->headers->set('Access-Control-Expose-Headers', '*');
    }

    function checkOrigin(Request $request): bool
    {
        if (!$this->configService->isEnabled()) {
            return false;
        }
        $origin = $request->headers->get('origin');

        return $origin === $this->configService->getBaseUrl();
    }
}

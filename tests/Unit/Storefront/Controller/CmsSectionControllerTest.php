<?php

declare(strict_types=1);

namespace nlxNeosContent\Tests\Unit\Storefront\Controller;

use League\OAuth2\Server\Exception\OAuthServerException;
use nlxNeosContent\Service\ContentExchangeService;
use nlxNeosContent\Service\ResolverContextService;
use nlxNeosContent\Storefront\Controller\CmsSectionController;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Api\OAuth\SymfonyBearerTokenValidator;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

class CmsSectionControllerTest extends TestCase
{
    public function testRequestsWithoutAValidShopwareTokenAreRejected(): void
    {
        $validator = $this->createMock(SymfonyBearerTokenValidator::class);
        $validator->method('validateAuthorization')->willThrowException(OAuthServerException::accessDenied('Missing "Authorization" header'));
        $productRepository = $this->createMock(SalesChannelRepository::class);
        $productRepository->expects(static::never())->method('search');

        $response = $this->controller($validator, $productRepository)->cmsSection($this->request(), $this->createMock(SalesChannelContext::class));

        static::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        static::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    }

    public function testRequestsWithAValidShopwareTokenAreRenderedWithoutOAuthAttributes(): void
    {
        $validator = $this->createMock(SymfonyBearerTokenValidator::class);
        $validator->method('validateAuthorization')->willReturnCallback(
            static fn (Request $request) => $request->attributes->set('oauth_user_id', 'user-1')
        );
        $productRepository = $this->createMock(SalesChannelRepository::class);
        // Rendering itself is out of scope here, reaching the entity lookup is enough
        $productRepository->expects(static::atLeastOnce())->method('search')->willThrowException(new \RuntimeException('lookup reached'));
        $request = $this->request();

        try {
            $this->controller($validator, $productRepository)->cmsSection($request, $this->createMock(SalesChannelContext::class));
            static::fail('The entity lookup should have been reached');
        } catch (\RuntimeException $exception) {
            static::assertStringContainsString('lookup reached', $exception->getMessage());
        }

        static::assertFalse($request->attributes->has('oauth_user_id'));
    }

    private function controller(SymfonyBearerTokenValidator $validator, SalesChannelRepository $productRepository): CmsSectionController
    {
        return new CmsSectionController(
            $productRepository,
            $this->createMock(SalesChannelRepository::class),
            $this->createMock(ContentExchangeService::class),
            $this->createMock(ResolverContextService::class),
            $this->createMock(DenormalizerInterface::class),
            $validator,
        );
    }

    private function request(): Request
    {
        return new Request(
            query: ['sw-entity-name' => 'product', 'sw-entity-id' => '0191a3b1c2d34e5f8a9b0c1d2e3f4a5b'],
            content: '{"blocks":[]}',
        );
    }
}

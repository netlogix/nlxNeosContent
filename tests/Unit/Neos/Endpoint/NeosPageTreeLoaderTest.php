<?php

declare(strict_types=1);

namespace nlxNeosContent\Tests\Unit\Neos\Endpoint;

use nlxNeosContent\HttpClient\NeosClientFactory;
use nlxNeosContent\Neos\DTO\NeosPageCollection;
use nlxNeosContent\Neos\Endpoint\NeosPageTreeLoader;
use nlxNeosContent\Service\ConfigService;
use nlxNeosContent\Service\NeosPageSeoUrlTemplateRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Serializer\SerializerInterface;

class NeosPageTreeLoaderTest extends TestCase
{
    /**
     * @var list<float>
     */
    private array $timeouts = [];

    public function testPageTreeRequestsGetThePageTreeTimeout(): void
    {
        $loader = $this->loader(fn () => new MockResponse('{"pages":[]}'));

        $loader->load('sales-channel', 'language');
        $loader->loadMany([['sales-channel', 'language']]);
        $loader->loadMany([['sales-channel', 'de'], ['sales-channel', 'en']]);

        static::assertSame(
            [NeosClientFactory::PAGE_TREE_TIMEOUT, NeosClientFactory::PAGE_TREE_TIMEOUT, 3.0, 3.0],
            $this->timeouts
        );
    }

    private function loader(\Closure $response): NeosPageTreeLoader
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            $this->timeouts[] = $options['timeout'];

            return $response();
        }, 'https://neos.example');

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->method('deserialize')->willReturn(new NeosPageCollection());

        return new NeosPageTreeLoader(
            $client,
            $serializer,
            new NullLogger(),
            $this->createMock(ConfigService::class),
            $this->createMock(NeosPageSeoUrlTemplateRenderer::class),
        );
    }
}

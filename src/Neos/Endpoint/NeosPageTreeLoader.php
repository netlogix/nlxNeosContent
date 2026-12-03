<?php

declare(strict_types=1);

namespace nlxNeosContent\Neos\Endpoint;

use nlxNeosContent\HttpClient\NeosClientFactory;
use nlxNeosContent\Neos\DTO\NeosPageCollection;
use nlxNeosContent\Service\ConfigService;
use nlxNeosContent\Service\NeosPageSeoUrlTemplateRenderer;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Normalizer\UnwrappingDenormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Twig\Error\Error as TwigError;

#[AsAlias(AbstractNeosPageTreeLoader::class)]
readonly class NeosPageTreeLoader extends AbstractNeosPageTreeLoader
{
    /**
     * Bounds a single tree's worst-case latency when fetching SEVERAL concurrently
     * (loadMany() with more than one request) - without it, one slow/cold domain
     * could block the whole batch. A lone request (the common real-storefront-404
     * fast path) gets NeosClientFactory::PAGE_TREE_TIMEOUT, same as load().
     */
    private const CONCURRENT_REQUEST_TIMEOUT = 3.0;

    function __construct(
        #[Autowire(service: 'nlx-neos-content.neos-client')]
        private HttpClientInterface $neosClient,
        #[Autowire(service: 'serializer')]
        private SerializerInterface $serializer,
        private LoggerInterface $logger,
        private ConfigService $configService,
        private NeosPageSeoUrlTemplateRenderer $seoUrlTemplateRenderer,
    ) {
    }

    public function getDecorated(): AbstractNeosPageTreeLoader
    {
        throw new DecorationPatternException(self::class);
    }

    public function load(string $salesChannelId, string $languageId): NeosPageCollection
    {
        $response = $this->neosClient->request('GET', 'neos/shopware-api/pagetree', [
            'headers' => [
                'x-sw-sales-channel-id' => $salesChannelId,
                'x-sw-language-id' => $languageId,
            ],
            'timeout' => NeosClientFactory::PAGE_TREE_TIMEOUT,
        ]);

        $tree = $this->serializer->deserialize($response->getContent(), NeosPageCollection::class, 'json', [
            UnwrappingDenormalizer::UNWRAP_PATH => '[pages]'
        ]);

        return $this->applySeoUrlTemplate($tree, $salesChannelId);
    }

    public function loadMany(array $requests): array
    {
        $concurrent = count($requests) > 1;
        $requestOptions = ['timeout' => $concurrent ? self::CONCURRENT_REQUEST_TIMEOUT : NeosClientFactory::PAGE_TREE_TIMEOUT];

        $pending = [];
        foreach ($requests as $request) {
            [$salesChannelId, $languageId] = $request;
            $response = $this->neosClient->request('GET', 'neos/shopware-api/pagetree', [
                'headers' => [
                    'x-sw-sales-channel-id' => $salesChannelId,
                    'x-sw-language-id' => $languageId,
                ],
                ...$requestOptions,
            ]);
            $pending[] = [$request, $response];
        }

        // Requests above were only started, not awaited - Symfony's HttpClient runs them
        // concurrently under the hood, so this loop's total wait is ~one round trip, not N.
        $results = [];
        foreach ($pending as [$request, $response]) {
            [$salesChannelId, $languageId] = $request;

            try {
                $tree = $this->serializer->deserialize($response->getContent(), NeosPageCollection::class, 'json', [
                    UnwrappingDenormalizer::UNWRAP_PATH => '[pages]'
                ]);
                $results[] = new NeosPageTreeLoadResult($salesChannelId, $languageId, $this->applySeoUrlTemplate($tree, $salesChannelId));
            } catch (\Throwable $e) {
                // Signals a failed fetch, not a genuinely empty tree - CachedNeosPageTreeLoader
                // must not cache this as if Neos really had no pages here. Logged here, same as
                // load()'s single-tree failures are by CachedNeosPageTreeLoader's own catch -
                // loadMany()'s per-candidate failures never reach that one.
                $this->logger->error($e, ['salesChannelId' => $salesChannelId, 'languageId' => $languageId]);
                $results[] = new NeosPageTreeLoadResult(
                    $salesChannelId,
                    $languageId,
                    new NeosPageCollection(),
                    failed: true,
                    // Hitting the shortened concurrent timeout only means the tree is slow, not that Neos is down.
                    cacheFailure: !($concurrent && $e instanceof TimeoutExceptionInterface),
                );
            }
        }

        return $results;
    }

    private function applySeoUrlTemplate(NeosPageCollection $tree, string $salesChannelId): NeosPageCollection
    {
        $template = $this->configService->getNeosPageSeoUrlTemplate($salesChannelId);
        if ($template === '') {
            return $tree;
        }

        try {
            return $this->seoUrlTemplateRenderer->apply($tree, $template);
        } catch (TwigError $e) {
            // A broken template must not take the storefront down - keep serving the Neos paths instead.
            $this->logger->error('Invalid Neos page SEO URL template, falling back to Neos paths', [
                'exception' => $e,
                'salesChannelId' => $salesChannelId,
                'template' => $template,
            ]);

            return $tree;
        }
    }
}

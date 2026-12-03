<?php

declare(strict_types=1);

namespace nlxNeosContent\Neos\Endpoint;

use nlxNeosContent\Neos\DTO\NeosPageCollection;

/**
 * Pairs a loadMany() result with the request that produced it, so a caller checking
 * several candidates doesn't have to track that association itself via array position.
 */
final readonly class NeosPageTreeLoadResult
{
    /**
     * @param bool $failed True when $tree is a stand-in empty collection because the
     *             fetch itself failed (error/timeout), not because Neos genuinely has
     *             no pages - callers must not cache a failed result as long as a real one.
     * @param bool $cacheFailure Whether a failed result may be cached briefly at all. False when
     *             the failure doesn't indicate that Neos is down, so the next request should retry.
     */
    public function __construct(
        public string $salesChannelId,
        public string $languageId,
        public NeosPageCollection $tree,
        public bool $failed = false,
        public bool $cacheFailure = true,
    ) {
    }
}

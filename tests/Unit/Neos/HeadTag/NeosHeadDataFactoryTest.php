<?php

declare(strict_types=1);

namespace nlxNeosContent\Tests\Unit\Neos\HeadTag;

use nlxNeosContent\Neos\HeadTag\AlternateLanguageLinkRule;
use nlxNeosContent\Neos\HeadTag\CanonicalTagRule;
use nlxNeosContent\Neos\HeadTag\DescriptionTagRule;
use nlxNeosContent\Neos\HeadTag\HardcodedHeadTagAllowListProvider;
use nlxNeosContent\Neos\HeadTag\HeadTagParser;
use nlxNeosContent\Neos\HeadTag\JsonLdScriptRule;
use nlxNeosContent\Neos\HeadTag\NeosHeadDataFactory;
use nlxNeosContent\Neos\HeadTag\RobotsTagRule;
use nlxNeosContent\Neos\HeadTag\TitleTagRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NeosHeadDataFactoryTest extends TestCase
{
    public function testAllowedTagIsKept(): void
    {
        $headData = $this->factory()->createHeadData(['<meta name="google-site-verification" content="abc">']);

        static::assertSame(['<meta name="google-site-verification" content="abc">'], $headData->getRemainingHeadData());
    }

    public function testTagNotOnTheAllowListIsDropped(): void
    {
        $headData = $this->factory()->createHeadData(['<script>alert(1)</script>']);

        static::assertSame([], $headData->getRemainingHeadData());
    }

    public static function smuggledTags(): iterable
    {
        yield 'script after an allowed tag' => ['<meta name="google-site-verification" content="abc"><script>alert(1)</script>'];
        yield 'body element after an allowed tag' => ['<meta name="google-site-verification" content="abc"><img src=x onerror=alert(1)>'];
        yield 'text after an allowed tag' => ['<meta name="google-site-verification" content="abc">"><script>alert(1)</script>'];
    }

    #[DataProvider('smuggledTags')]
    public function testOnlyTheCheckedTagOfAStringIsKept(string $rawHeadTag): void
    {
        $headData = $this->factory()->createHeadData([$rawHeadTag]);

        static::assertSame(['<meta name="google-site-verification" content="abc">'], $headData->getRemainingHeadData());
    }

    public function testNonAsciiAttributeValuesSurvive(): void
    {
        $headData = $this->factory()->createHeadData(['<meta property="og:locale" content="de_DE-Ä">']);

        static::assertSame(['<meta property="og:locale" content="de_DE-Ä">'], $headData->getRemainingHeadData());
    }

    private function factory(): NeosHeadDataFactory
    {
        return new NeosHeadDataFactory(
            new HardcodedHeadTagAllowListProvider(),
            new HeadTagParser(),
            new TitleTagRule(),
            new DescriptionTagRule(),
            new CanonicalTagRule(),
            new RobotsTagRule(),
            new AlternateLanguageLinkRule(),
            new JsonLdScriptRule(),
        );
    }
}

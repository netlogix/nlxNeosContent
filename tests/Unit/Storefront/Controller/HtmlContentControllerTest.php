<?php

declare(strict_types=1);

namespace nlxNeosContent\Tests\Unit\Storefront\Controller;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use nlxNeosContent\Storefront\Controller\HtmlContentController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class HtmlContentControllerTest extends TestCase
{
    public static function servedResources(): iterable
    {
        yield 'theme stylesheet' => ['theme/abc/css/all.css', 'text/css'];
        yield 'theme script' => ['theme/abc/js/storefront.js', 'text/javascript'];
        yield 'theme font' => ['theme/abc/assets/font.woff2', 'font/woff2'];
        yield 'media image' => ['media/a1/b2/image.JPG', 'image/jpeg'];
        yield 'media svg' => ['media/a1/b2/icon.svg', 'image/svg+xml'];
    }

    #[DataProvider('servedResources')]
    public function testThemeAndMediaResourcesAreServed(string $path, string $contentType): void
    {
        $response = $this->controller([$path])->getResource($this->request($path));

        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
        static::assertSame($contentType, $response->headers->get('Content-Type'));
        static::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        static::assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
    }

    public static function refusedResources(): iterable
    {
        yield 'outside theme and media' => ['sitemap/salesChannel-1/sitemap.xml.gz'];
        yield 'html file in media' => ['media/a1/b2/page.html'];
        yield 'no extension' => ['media/a1/b2/file'];
        yield 'dot segments' => ['media/../sitemap/file.css'];
        yield 'missing file' => ['theme/abc/css/missing.css'];
        yield 'empty path' => [''];
    }

    #[DataProvider('refusedResources')]
    public function testOtherFilesAreNotFound(string $path): void
    {
        $existing = ['sitemap/salesChannel-1/sitemap.xml.gz', 'media/a1/b2/page.html', 'media/a1/b2/file', 'sitemap/file.css'];

        $response = $this->controller($existing)->getResource($this->request($path));

        static::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    /**
     * @param list<string> $files
     */
    private function controller(array $files): HtmlContentController
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        foreach ($files as $file) {
            $filesystem->write($file, 'content');
        }

        return new HtmlContentController($filesystem);
    }

    private function request(string $path): Request
    {
        return new Request(attributes: ['path' => $path]);
    }
}

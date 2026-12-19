<?php

declare(strict_types=1);

namespace Sitekit\Shop\Tests;

use PHPUnit\Framework\TestCase;
use Sitekit\Shop\Middleware\OrderTokenSecurityMiddleware;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class OrderTokenSecurityMiddlewareTest extends TestCase
{
    public function testAddsPrivateHeadersForTokenPagesAndLookup(): void
    {
        $uris = [
            '/shop/order/abc',
            '/shop/order/abc/pay',
            '/index.php/shop/order/abc',
            '/api/shop/order/find?orderNo=SK1&contact=13800000000',
        ];

        foreach ($uris as $uri) {
            $response = $this->handle($uri);

            self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'), $uri);
            self::assertSame('no-store, private', $response->headers->get('Cache-Control'), $uri);
            self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'), $uri);
        }
    }

    public function testKeepsDefaultHeadersForOtherPages(): void
    {
        $response = $this->handle('/shop/cart');

        self::assertFalse($response->headers->has('Referrer-Policy'));
        self::assertFalse($response->headers->has('X-Robots-Tag'));
        self::assertNotSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    private function handle(string $uri): Response
    {
        $middleware = new OrderTokenSecurityMiddleware();

        return $middleware->process(
            Request::create($uri),
            static fn (Request $request): Response => new Response('ok')
        );
    }
}

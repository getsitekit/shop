<?php

declare(strict_types=1);

namespace Sitekit\Shop\Middleware;

use Sitekit\Contracts\Http\MiddlewareContract;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 订单 token 页面与匿名查询接口的防泄漏响应头。
 *
 * 这些 URL 携带可访问订单 PII 的凭据：禁止通过 Referer 外泄、禁止缓存，
 * 并阻止搜索引擎收录。
 */
final class OrderTokenSecurityMiddleware implements MiddlewareContract
{
    #[\Override]
    public function process(Request $request, callable $next): Response
    {
        $response = $next($request);

        if (!$this->isSensitive($request)) {
            return $response;
        }

        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function isSensitive(Request $request): bool
    {
        $path = (string) preg_replace('#^/index\.php#', '', (string) $request->getPathInfo());
        $path = rtrim($path, '/');

        return (bool) preg_match('#^/shop/order/[^/]+$#', $path)
            || (bool) preg_match('#^/shop/order/[^/]+/pay$#', $path)
            || $path === '/api/shop/order/find';
    }
}

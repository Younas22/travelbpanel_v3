<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps our public demo (demo.travelbookingpanel.com) out of search engines.
 *
 * Only hosts listed in config('app.noindex_hosts') are affected, so client
 * installations of this software are never noindexed.
 */
class NoindexHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $hosts = array_filter(array_map(
            fn ($h) => strtolower(trim($h)),
            // The default also covers a server whose config cache predates this setting
            explode(',', (string) config('app.noindex_hosts', 'demo.travelbookingpanel.com'))
        ));
        if (!in_array(strtolower($request->getHost()), $hosts, true)) {
            return $response;
        }

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        // The same rule as a <meta> tag on HTML pages
        $type = (string) $response->headers->get('Content-Type');
        $html = $response->getContent();
        if (str_contains($type, 'text/html') && is_string($html) && $html !== '') {
            $tag = '<meta name="robots" content="noindex, nofollow">';
            $html = preg_replace('~<meta\s+name=["\']robots["\'][^>]*>~i', $tag, $html, -1, $replaced);
            if (!$replaced) {
                $html = preg_replace('~<head(\s[^>]*)?>~i', "$0\n    $tag", $html, 1);
            }
            $response->setContent($html);
        }

        return $response;
    }
}

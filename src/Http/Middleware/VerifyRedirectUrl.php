<?php

namespace Laravel\Cashier\Http\Middleware;

use Closure;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class VerifyRedirectUrl
{
    /**
     * Handle the incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return \Illuminate\Http\Response
     *
     * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
     */
    public function handle($request, Closure $next)
    {
        if (! $redirect = $request->get('redirect')) {
            return $next($request);
        }

        if (preg_match('/[\\\\\x00-\x1F\x7F]/', $redirect) || ($url = parse_url($redirect)) === false) {
            throw new AccessDeniedHttpException('Redirect URL not allowed.');
        }

        if (isset($url['scheme']) && ! in_array(strtolower($url['scheme']), ['http', 'https'], true)) {
            throw new AccessDeniedHttpException('Redirect scheme not allowed.');
        }

        if ((isset($url['scheme']) || isset($url['host'])) && ($url['host'] ?? null) !== $request->getHost()) {
            throw new AccessDeniedHttpException('Redirect host mismatch.');
        }

        return $next($request);
    }
}

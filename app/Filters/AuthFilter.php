<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * 로그인한 사용자만 접근 허용
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();

        if (! $session->get('user_id')) {
            if ($request->isAJAX()) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON(['ok' => false, 'message' => '로그인이 필요합니다.']);
            }

            $session->set('redirect_to', current_url());

            // 로그인 창 전에 관리 사이트(www)에 로그인돼 있는지 한 번 물어본다 (SSO, 2026-12-16). 쿠키 sso_chk 로 5분에 한 번만
            if (\App\Libraries\Sso::enabled() && $request->getMethod() === 'GET' && $request->getCookie('sso_chk') === null) {
                $next = '/' . ltrim((string) $request->getUri()->getPath(), '/');
                $q    = (string) $request->getUri()->getQuery();
                if ($q !== '') { $next .= '?' . $q; }
                $response = redirect()->to(\App\Libraries\Sso::siteUrl('main') . '/sso/check?to=edu&next=' . rawurlencode(\App\Libraries\Sso::safeNext($next)));
                $response->setCookie('sso_chk', '1', 300, '', '/', '', false, true);

                return $response;
            }

            return redirect()->to('/login')->with('error', '로그인 후 이용하실 수 있습니다.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}

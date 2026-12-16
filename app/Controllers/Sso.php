<?php

namespace App\Controllers;

use App\Libraries\Sso as SsoToken;
use App\Models\UserModel;

/**
 * 세 사이트 자동 로그인(SSO). 2026-12-16
 *  GET sso/go?to=main|order&next= : 여기 로그인된 사람을 상대 사이트로. 상대는 본사 user.num 을 쓰므로 본사 DB(booktree 연결)에서 번호를 찾는다
 *  GET sso/in?token=              : 관리·주문 사이트에서 온 토큰으로 여기 세션을 만든다. 본사 user 한 줄을 로컬 users 에 비춰 넣는 것은
 *                                   UserModel::upsertFromRemote (일반 로그인의 authenticateRemote 와 같다)
 */
class Sso extends BaseController
{
    public function go()
    {
        $to = (string) $this->request->getGet('to');
        if (! in_array($to, ['main', 'order'], true)) {
            return $this->response->setStatusCode(404)->setBody('not found');
        }
        $next = SsoToken::safeNext($this->request->getGet('next'));
        $url  = SsoToken::siteUrl($to);
        $num  = is_logged_in() && SsoToken::enabled() ? model(UserModel::class)->remoteNumOf((int) session('user_id')) : 0;
        if ($num <= 0) {
            return redirect()->to($url . $next);
        }

        return redirect()->to($url . '/sso/in?token=' . rawurlencode(SsoToken::makeToken($num, $to, $next)));
    }

    public function in()
    {
        $err = '';
        $d   = SsoToken::parseToken($this->request->getGet('token'), $err);
        if (! $d) {
            return redirect()->to('/login?sso=0')->with('error', '자동 로그인 실패: ' . $err);
        }
        $users = model(UserModel::class);
        $user  = $users->loginFromRemoteNum((int) $d['u']);
        if (! $user) {
            return redirect()->to('/login?sso=0')->with('error', '자동 로그인 실패: 본사 계정을 찾지 못했거나 쓸 수 없는 계정입니다');
        }
        $users->update($user['id'], ['last_login_at' => date('Y-m-d H:i:s')]);

        $session = session();
        $session->regenerate(true);
        $session->set([
            'user_id'     => (int) $user['id'],
            'user_name'   => $user['name'],
            'user_type'   => (int) $user['type'],
            'user_branch' => $user['branch_name'],
        ]);
        $session->remove('redirect_to');

        if ($d['next'] !== '') {
            return redirect()->to($d['next']);
        }

        return redirect()->to((int) $user['type'] === USER_TYPE_ADMIN ? '/admin' : '/academy');
    }
}

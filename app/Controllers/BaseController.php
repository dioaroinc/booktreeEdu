<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * BaseController provides a convenient place for loading components
 * and performing functions that are needed by all your controllers.
 *
 * Extend this class in any new controllers:
 * ```
 *     class Home extends BaseController
 * ```
 *
 * For security, be sure to declare any new methods as protected or private.
 */
abstract class BaseController extends Controller
{
    /**
     * Be sure to declare properties for any property fetch you initialized.
     * The creation of dynamic property is deprecated in PHP 8.2.
     */

    // protected $session;

    /**
     * @param CLIRequest|IncomingRequest $request
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        // Load here all helpers you want to be available in your controllers that extend BaseController.
        // Caution: Do not put the this below the parent::initController() call below.
        // $this->helpers = ['form', 'url'];

        // Caution: Do not edit this line.
        parent::initController($request, $response, $logger);

        // Preload any models, libraries, etc, here.
        // $this->session = service('session');

        $this->relaxSqlMode();
    }

    // MariaDB 10 / MySQL 5.7+ 의 기본 sql_mode(STRICT_TRANS_TABLES 등)에서는 숫자 칸에 '' 를 넣는 예전 질의가 오류가 된다.
    // 요청마다 접속 직후 세션 sql_mode 를 예전(MySQL 5.1)과 같은 느슨한 값으로 맞춘다. 5.1 서버에서는 아무 일도 하지 않는다.
    // 본사 사이트(booktree) application/hooks/Db_compat.php 와 같은 처리. 2026-12-22 서버 이전(MariaDB 10.x) 대비.
    // spark 명령(Commands)은 컨트롤러를 거치지 않으므로 여기 해당 없음 - 필요하면 그 명령 안에서 같은 SET 을 한 번 실행할 것.
    private function relaxSqlMode(): void
    {
        try {
            $db      = db_connect();
            $version = (string) $db->getVersion();
            if ($version === '' || version_compare($version, '5.7.0', '<')) {
                return;
            }
            $db->query("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
        } catch (\Throwable $e) {
            log_message('error', 'relaxSqlMode: ' . $e->getMessage());
        }
    }
}

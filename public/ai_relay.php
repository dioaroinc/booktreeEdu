<?php
/*
 * AI 서버 중계 (교육 서버 booktreeedu.mycafe24.com 전용 (주문 서버 경로는 새 서버에서 자주 끊겨 옮김), 2026-12-23 밤)
 * 책나무 새 운영 서버(newbooktreei, 172.233.82.210)에서 AI 서버(booktreeai.mycafe24.com, 112.175.247.178)로 가는 연결이
 * 카페24 망에서 막혀 있어, 운영의 AI 요청을 여기서 받아 AI 서버에 대신 POST 하고 응답(본문 + X-AI-* 머리글)을 그대로 돌려준다.
 * CI4 와 무관한 독립 파일. 부르는 쪽: booktree/application/helpers/ai_helper.php ai_server_setopt()
 * 보호: 이 호스트에서만, AI 서버 안 경로만, .env 의 sso.secret(세 사이트 공통) 으로 만든 HMAC 서명(path+ts+fields) + 5분 제한.
 * 카페24가 대역을 열어 주면 booktree config/ai_relay.php 를 비우고 이 파일은 지운다.
 */
@set_time_limit(300);
@ignore_user_abort(true);

function relay_fail(string $msg, int $code = 502): void {
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['ok' => false, 'error' => 'AI 중계 실패: '.$msg], JSON_UNESCAPED_UNICODE);
	exit;
}

$host_now = strtolower($_SERVER['HTTP_HOST'] ?? '');
if ($host_now !== 'booktreeedu.mycafe24.com' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	http_response_code(404);
	echo 'not here';
	exit;
}

$key = '';
$env = dirname(__DIR__).'/.env';
foreach (is_file($env) ? file($env, FILE_IGNORE_NEW_LINES) : [] as $line) {
	if (preg_match('/^\s*sso\.secret\s*=\s*(.*?)\s*$/', $line, $m)) {
		$key = trim($m[1], " \t\"'");
	}
}
if ($key === '') relay_fail('.env 에 sso.secret 없음');

// 경로·본문은 base64 (카페24 웹방화벽 ModSecurity 가 한글 본문·경로를 406 으로 막아서, 2026-12-23 23:55)
$path   = (string) base64_decode((string) ($_POST['p'] ?? ''), true);
$ts     = (string) ($_POST['ts']     ?? '');
$sig    = (string) ($_POST['sig']    ?? '');
$json   = (string) base64_decode((string) ($_POST['f'] ?? ''), true);

if ($path === '' || !preg_match('#^[A-Za-z0-9_][A-Za-z0-9_./-]*$#', $path) || strpos($path, '..') !== false) relay_fail('허용되지 않은 경로', 400);
if (!ctype_digit($ts) || abs(time() - (int) $ts) > 300) relay_fail('시간 확인 실패', 403);
if ($sig === '' || !hash_equals(hash_hmac('sha256', $path."\n".$ts."\n".$json, $key), $sig)) relay_fail('서명 확인 실패', 403);
$fields = json_decode($json, true);
if (!is_array($fields)) relay_fail('본문 해석 실패', 400);

// 운영 서버가 보낸 토큰 머리글은 그대로 AI 서버로
$headers = [];
$token = (string) ($_SERVER['HTTP_X_BOOKTREE_TOKEN'] ?? '');
if ($token !== '') $headers[] = 'X-Booktree-Token: '.$token;

$pass_headers = [];
$ch = curl_init();
curl_setopt_array($ch, [
	CURLOPT_URL            => 'https://booktreeai.mycafe24.com/'.$path,
	CURLOPT_POST           => true,
	CURLOPT_RETURNTRANSFER => true,
	CURLOPT_POSTFIELDS     => http_build_query($fields),   // urlencoded 문자열로. 배열(multipart)로 보내니 숫자 칸(grade 등)이 빠져 도착했음 (2026-12-24 00:20)
	CURLOPT_HTTPHEADER     => $headers,
	CURLOPT_CONNECTTIMEOUT => 15,
	CURLOPT_TIMEOUT        => 270,
	CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$pass_headers) {
		if (preg_match('/^(X-AI-[A-Za-z-]+|Content-Type):\s*(.+?)\s*$/i', $line, $m)) $pass_headers[] = $m[1].': '.$m[2];
		return strlen($line);
	},
]);
$ret  = curl_exec($ch);
$err  = curl_error($ch);
$http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($ret === false) relay_fail('AI 서버 연결 실패'.($err ? ' ('.$err.')' : ''));

http_response_code($http > 0 ? $http : 502);
foreach ($pass_headers as $h) header($h);
echo $ret;

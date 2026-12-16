<?php

namespace App\Libraries;

/**
 * 세 사이트(관리 www.booktreei.com / 주문 order / 교육 edu) 자동 로그인(SSO) 토큰. 2026-12-16
 *  토큰 = "v1." + base64url(JSON{u 본사 user.num, from, to, exp, n 1회용, next 돌아갈 경로}) + "." + HMAC-SHA256(hex)
 *  관리 사이트(application/helpers/sso_helper.php)와 같은 형식. 설정은 .env:
 *    sso.secret = 세 사이트가 같은 값 (비어 있으면 SSO 꺼짐)   sso.main / sso.order / sso.edu = 각 사이트 주소
 */
class Sso
{
    public const SELF = "edu";

    public static function enabled(): bool
    {
        return strlen(trim((string) env("sso.secret", ""))) >= 16;
    }

    public static function siteUrl(string $key): string
    {
        $default = ["main" => "https://www.booktreei.com", "order" => "https://order.booktreei.com", "edu" => "https://edu.booktreei.com"];
        $url = trim((string) env("sso." . $key, $default[$key] ?? ""));

        return rtrim($url, "/");
    }

    public static function safeNext(?string $next): string
    {
        $next = (string) $next;
        if ($next === "" || $next[0] !== "/" || str_starts_with($next, "//") || ! preg_match("#^/[A-Za-z0-9_\\-/.?=&%+,:@]*$#", $next) || strlen($next) > 300) {
            return "";
        }

        return $next;
    }

    public static function makeToken(int $userNum, string $to, string $next = ""): string
    {
        $payload = json_encode(["u" => $userNum, "from" => self::SELF, "to" => $to, "exp" => time() + 90, "n" => bin2hex(random_bytes(8)), "next" => self::safeNext($next)]);
        $b       = rtrim(strtr(base64_encode($payload), "+/", "-_"), "=");

        return "v1." . $b . "." . hash_hmac("sha256", $b, (string) env("sso.secret"));
    }

    /** 맞으면 payload 배열, 아니면 null (에러 말은 $err) */
    public static function parseToken(?string $token, ?string &$err = null): ?array
    {
        $err = "";
        if (! self::enabled()) { $err = "SSO 가 설정되지 않았습니다"; return null; }
        $p = explode(".", trim((string) $token));
        if (count($p) !== 3 || $p[0] !== "v1" || ! preg_match("/^[0-9a-f]{64}$/", $p[2])) { $err = "토큰 형식이 맞지 않습니다"; return null; }
        if (! hash_equals(hash_hmac("sha256", $p[1], (string) env("sso.secret")), $p[2])) { $err = "토큰 서명이 맞지 않습니다 (세 사이트의 비밀키가 같은지 확인)"; return null; }
        $d = json_decode(base64_decode(strtr($p[1], "-_", "+/")), true);
        if (! is_array($d) || empty($d["u"]) || empty($d["exp"]) || empty($d["n"])) { $err = "토큰 내용이 비었습니다"; return null; }
        if (($d["to"] ?? "") !== self::SELF) { $err = "이 사이트용 토큰이 아닙니다"; return null; }
        if ((int) $d["exp"] < time() - 30) { $err = "토큰이 만료되었습니다. 다시 눌러 주세요"; return null; }
        $key = "sso_nonce_" . preg_replace("/[^0-9a-f]/", "", (string) $d["n"]);
        if (cache($key) !== null) { $err = "이미 쓴 토큰입니다"; return null; }
        cache()->save($key, 1, 300);
        $d["next"] = self::safeNext($d["next"] ?? "");

        return $d;
    }
}


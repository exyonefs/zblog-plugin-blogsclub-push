<?php
/**
 * BlogsClub 主动推送 —— 接口调用、签名与请求封装
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

function bcp_push($id, $from = 'queue')
{
    $id = (int) $id;
    $cfg = bcp_config();
    if ($id <= 0 || !$cfg['ready']) {
        return null;
    }
    $p = bcp_post($id);
    if (!$p) {
        return bcp_skip('文章不存在（id=' . $id . '）', '', '');
    }
    if ($p['type'] !== 'post') {
        return bcp_skip('仅支持推送文章（article），独立页面不会推送', $p['title'], $p['link']);
    }
    if ($p['status'] !== 'publish') {
        return bcp_skip('仅推送已公开的文章，草稿 / 待审 / 私密文章不推送', $p['title'], $p['link']);
    }
    if ($p['password'] !== '') {
        return bcp_skip('密码保护文章不推送', $p['title'], $p['link']);
    }
    if ($p['created'] > time() + 60) {
        return bcp_skip('文章发布时间在未来，已跳过（定时文章到时间重新发布或手动推送即可）', $p['title'], $p['link']);
    }
    if (bcp_excluded($id, $cfg['exclude'])) {
        return bcp_skip('文章所属分类在插件的排除列表中', $p['title'], $p['link']);
    }
    $desc = ($cfg['desc'] === 'none') ? '' : bcp_excerpt($p['text'], 200);
    $body = http_build_query(array('title' => bcp_cut($p['title'], 200), 'link' => $p['link'], 'description' => $desc, 'date' => (string) $p['created']), '', '&');
    $json = null;
    for ($i = 0; $i < 2; $i++) {
        $resp = bcp_http($cfg['api'], $body, bcp_auth($cfg['id'], $cfg['key'], $body), 5, $cfg['ssl']);
        if (!$resp['ok']) {
            return array('ok' => false, 'msg' => '网络请求失败：' . $resp['err'], 'title' => $p['title'], 'link' => $p['link'], 'json' => null, 'status' => 'error');
        }
        $json = json_decode($resp['body'], true);
        if (!is_array($json)) {
            return array('ok' => false, 'msg' => '接口返回内容无法解析：' . bcp_cut($resp['body'], 120), 'title' => $p['title'], 'link' => $p['link'], 'json' => null, 'status' => 'error');
        }
        if ((int) $resp['http'] === 401 && isset($json['server_ts']) && $i === 0) {
            $off = (int) $json['server_ts'] - time();
            if (abs($off) > 5) {
                bcp_set_ts($off);
            }
            continue;
        }
        break;
    }
    if (!empty($json['code'])) {
        $msg = isset($json['msg']) ? (string) $json['msg'] : '推送成功';
        if (isset($json['inserted']) && (int) $json['inserted'] === 0 && !empty($json['skipped'])) {
            $msg .= '（BlogsClub 已存在该文章，未消耗额度）';
        }
        return array('ok' => true, 'msg' => $msg, 'title' => $p['title'], 'link' => $p['link'], 'json' => $json, 'status' => 'success');
    }
    $msg = isset($json['msg']) ? (string) $json['msg'] : '推送失败';
    $why = bcp_api_reason($json);
    if ($why !== '') {
        $msg .= '；原因：' . $why;
    }
    if (isset($json['server_ts'])) {
        $msg .= '（本机与 BlogsClub 服务器时间差约 ' . (time() - (int) $json['server_ts']) . ' 秒）';
    }
    return array('ok' => false, 'msg' => $msg, 'title' => $p['title'], 'link' => $p['link'], 'json' => $json, 'status' => 'error');
}

function bcp_test()
{
    $cfg = bcp_config();
    if (!$cfg['ready']) {
        return array('ok' => false, 'msg' => '尚未配置 PushID / PushKey，请先到插件设置里填写', 'offset' => 0);
    }
    $body = '';
    $used = 0;
    for ($i = 0; $i < 2; $i++) {
        $resp = bcp_http($cfg['api'], $body, bcp_auth($cfg['id'], $cfg['key'], $body), 8, $cfg['ssl']);
        $used = bcp_ts();
        if (!$resp['ok']) {
            return array('ok' => false, 'msg' => '网络请求失败：' . $resp['err'] . '（请检查博客服务器能否访问 BlogsClub）', 'offset' => $used);
        }
        $json = json_decode($resp['body'], true);
        $msg = is_array($json) && isset($json['msg']) ? (string) $json['msg'] : bcp_cut($resp['body'], 150);
        if ((int) $resp['http'] === 401 && isset($json['server_ts']) && $i === 0) {
            $off = (int) $json['server_ts'] - time();
            if (abs($off) > 5) {
                bcp_set_ts($off);
            }
            continue;
        }
        $tail = (abs(bcp_ts()) > 5) ? '；已自动校准时间偏差 ' . bcp_ts() . ' 秒' : '';
        $missing = is_array($json) && isset($json['code']) && (int) $json['code'] === 0
            && (stripos($msg, '缺少文章数据') !== false || (stripos($msg, 'title') !== false && stripos($msg, 'link') !== false && stripos($msg, '缺少') !== false));
        if ($missing) {
            return array('ok' => true, 'msg' => '通信成功！PushID / PushKey、HMAC-SHA256 签名、时间同步、防重放 Nonce 全部通过，网络链路正常（不消耗额度）。' . $tail, 'offset' => bcp_ts());
        }
        switch ((int) $resp['http']) {
            case 400:
                return array('ok' => true, 'msg' => '通信成功！PushID / PushKey、HMAC 签名、时间同步全部通过（不消耗额度）。' . $tail, 'offset' => bcp_ts());
            case 401:
                return array('ok' => false, 'msg' => $msg . '。请核对 PushID / PushKey 是否填写正确' . $tail, 'offset' => bcp_ts());
            case 403:
                return array('ok' => false, 'msg' => '签名验证通过，但请求被拒绝：' . $msg . '（常见原因：凭证已停用、来源 IP 不在 BlogsClub 白名单、博客未通过审核）', 'offset' => bcp_ts());
            case 429:
                return array('ok' => false, 'msg' => $msg . '（每日额度用完或凭证已被临时锁定，15 分钟后再试）', 'offset' => bcp_ts());
            case 500:
                return array('ok' => false, 'msg' => 'BlogsClub 服务器错误：' . $msg . '（若是"尚未创建防重放 Nonce 表"，请 BlogsClub 站长执行接入文档中的第二张表 SQL）', 'offset' => bcp_ts());
            default:
                return array('ok' => false, 'msg' => 'HTTP ' . $resp['http'] . '：' . $msg, 'offset' => bcp_ts());
        }
    }
    return array('ok' => false, 'msg' => '两次尝试均失败，请稍后重试', 'offset' => $used);
}

function bcp_auth($id, $key, $body, $method = 'POST')
{
    $ts = time() + bcp_ts();
    $nonce = bcp_nonce();
    $canonical = "BC-PUSH-V2\n{$id}\n{$ts}\n{$nonce}\n" . strtoupper($method) . "\n" . hash('sha256', $body);
    return sprintf('Authorization: Bearer %s.%d.%s.%s', $id, $ts, $nonce, hash_hmac('sha256', $canonical, $key));
}

function bcp_nonce()
{
    if (function_exists('random_bytes')) {
        try {
            return bin2hex(random_bytes(16));
        } catch (Exception $e) {
        }
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        $n = openssl_random_pseudo_bytes(16);
        if ($n !== false) {
            return bin2hex($n);
        }
    }
    return md5(uniqid(mt_rand(), true));
}

function bcp_http($url, $body, $auth, $timeout = 5, $ssl = true)
{
    if (!preg_match('#^https?://#i', $url)) {
        return array('ok' => false, 'http' => 0, 'body' => '', 'err' => '接口地址必须以 http:// 或 https:// 开头');
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded', $auth),
            CURLOPT_SSL_VERIFYPEER => $ssl, CURLOPT_SSL_VERIFYHOST => $ssl ? 2 : 0,
        ));
        $res = curl_exec($ch);
        $no = curl_errno($ch);
        $err = curl_error($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res === false) {
            $hint = '';
            switch ($no) {
                case 6:  $hint = '（DNS 解析失败：博客服务器无法解析接口域名，请检查服务器 DNS 配置）'; break;
                case 7:  $hint = '（无法连接到接口服务器：对方拒绝连接或网络不通）'; break;
                case 28: $hint = '（连接超时：接口服务器响应过慢或网络受限）'; break;
                case 35: case 51: case 53: case 54: case 58: case 59: case 60: case 64: case 66: case 77: case 80: case 82: case 83: case 90: case 91:
                    $hint = '（SSL/TLS 握手或证书校验失败：可在插件设置中暂时关闭"HTTPS 证书校验"试试，并尽快更新服务器 CA 证书）'; break;
            }
            return array('ok' => false, 'http' => 0, 'body' => '', 'err' => 'cURL(' . $no . ') ' . $err . $hint);
        }
        return array('ok' => true, 'http' => $http, 'body' => (string) $res, 'err' => '');
    }
    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(array(
            'http' => array('method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n" . $auth . "\r\n", 'content' => $body, 'timeout' => $timeout),
            'ssl' => array('verify_peer' => $ssl, 'verify_peer_name' => $ssl),
        ));
        $res = @file_get_contents($url, false, $ctx);
        if ($res === false) {
            return array('ok' => false, 'http' => 0, 'body' => '', 'err' => '请求失败（allow_url_fopen 模式），建议启用 PHP curl 扩展后重试（若为证书问题可在插件设置中关闭校验）');
        }
        $http = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $h) {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) {
                    $http = (int) $m[1];
                }
            }
        }
        return array('ok' => true, 'http' => $http, 'body' => (string) $res, 'err' => '');
    }
    return array('ok' => false, 'http' => 0, 'body' => '', 'err' => '博客服务器既没有 curl 扩展，也未开启 allow_url_fopen，无法发起推送请求');
}

function bcp_api_reason($json)
{
    if (!is_array($json)) {
        return '';
    }
    $parts = array();
    if (!empty($json['details']) && is_array($json['details'])) {
        foreach ($json['details'] as $d) {
            if (!is_array($d)) {
                continue;
            }
            $reason = '';
            foreach (array('reason', 'msg', 'message', 'error', 'detail') as $k) {
                if (isset($d[$k]) && is_string($d[$k]) && trim($d[$k]) !== '') {
                    $reason = trim($d[$k]);
                    break;
                }
            }
            if ($reason === '' && !empty($d['status'])) {
                $reason = '状态：' . (string) $d['status'];
            }
            if ($reason === '') {
                continue;
            }
            $parts[] = (!empty($d['title']) ? '「' . bcp_cut((string) $d['title'], 40) . '」' : '') . $reason;
            if (count($parts) >= 3) {
                break;
            }
        }
    }
    if (!$parts && !empty($json['rejected'])) {
        $parts[] = '被拒绝 ' . (int) $json['rejected'] . ' 篇';
    }
    return implode('；', $parts);
}

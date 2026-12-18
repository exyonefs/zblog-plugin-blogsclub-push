<?php
/**
 * BlogsClub 主动推送 for Z-BlogPHP（单文件插件）
 * 发布文章后主动推送到 BlogsClub，支持队列、失败重试、存量补推与推送日志。
 */

if (!function_exists('bcp_cfg')) {

foreach (array(
    'BCP_ID'    => 'exyone_blogsclub_push',
    'BCP_VER'   => '1.2.0',
    'BCP_API'   => 'https://www.blogsclub.org/openPush',
    'BCP_AJAX'  => 'blogsclubpush',
    'BCP_RETRY' => 3,
) as $bcp_k => $bcp_v) {
    if (!defined($bcp_k)) {
        define($bcp_k, $bcp_v);
    }
}
unset($bcp_k, $bcp_v);

/* ---------------- 配置 ---------------- */

function bcp_defaults()
{
    return array('push_id' => '', 'push_key' => '', 'auto_push' => '1', 'ssl_verify' => '1', 'desc_mode' => 'auto', 'exclude_cats' => '', 'log_keep' => '200', 'ts_offset' => '0');
}

function bcp_cfg($k, $d = null)
{
    global $zbp;
    $defs = bcp_defaults();
    if ($d === null && array_key_exists($k, $defs)) {
        $d = $defs[$k];
    }
    if (!isset($zbp) || !is_object($zbp) || !method_exists($zbp, 'Config')) {
        return $d;
    }
    if (method_exists($zbp, 'HasConfig') && !$zbp->HasConfig(BCP_ID)) {
        return $d;
    }
    $c = $zbp->Config(BCP_ID);
    return (is_object($c) && isset($c->{$k})) ? $c->{$k} : $d;
}

function bcp_set($k, $v)
{
    global $zbp;
    if (isset($zbp) && is_object($zbp) && method_exists($zbp, 'Config')) {
        $zbp->Config(BCP_ID)->{$k} = $v;
    }
}

function bcp_save_cfg()
{
    global $zbp;
    if (isset($zbp) && is_object($zbp) && method_exists($zbp, 'SaveConfig')) {
        $zbp->SaveConfig(BCP_ID);
    }
}

function bcp_bool($v)
{
    if (is_bool($v)) {
        return $v ? '1' : '0';
    }
    if (is_string($v)) {
        return in_array(strtolower(trim($v)), array('1', 'true', 'yes', 'on', 'checked'), true) ? '1' : '0';
    }
    return ((int) $v === 1) ? '1' : '0';
}

function bcp_init_cfg()
{
    global $zbp;
    if (!isset($zbp) || !is_object($zbp) || !method_exists($zbp, 'Config')) {
        return;
    }
    $c = $zbp->Config(BCP_ID);
    foreach (bcp_defaults() as $k => $v) {
        if (!isset($c->{$k})) {
            $c->{$k} = $v;
        }
    }
    $zbp->SaveConfig(BCP_ID);
}

function bcp_config()
{
    $id = trim((string) bcp_cfg('push_id'));
    $key = trim((string) bcp_cfg('push_key'));
    $cats = array();
    $raw = bcp_cfg('exclude_cats');
    if (is_array($raw)) {
        foreach ($raw as $c) {
            $c = (int) $c;
            if ($c > 0) {
                $cats[] = (string) $c;
            }
        }
    } elseif (trim((string) $raw) !== '') {
        foreach (preg_split('/[,，\s]+/', (string) $raw) as $c) {
            $c = (int) $c;
            if ($c > 0) {
                $cats[] = (string) $c;
            }
        }
    }
    $keep = (int) bcp_cfg('log_keep');
    return array(
        'ready' => ($id !== '' && $key !== ''), 'api' => BCP_API, 'id' => $id, 'key' => $key,
        'auto' => (bcp_bool(bcp_cfg('auto_push')) === '1'), 'ssl' => (bcp_bool(bcp_cfg('ssl_verify')) === '1'),
        'desc' => ((string) bcp_cfg('desc_mode') === 'none') ? 'none' : 'auto',
        'exclude' => $cats, 'keep' => ($keep >= 50) ? $keep : 200,
    );
}

function bcp_ts()
{
    $v = bcp_cfg('ts_offset', '0');
    if ($v === null || $v === '' || !preg_match('/^-?\d+$/', (string) $v)) {
        return 0;
    }
    $n = (int) $v;
    return (abs($n) > 86400) ? 0 : $n;
}

function bcp_set_ts($n)
{
    bcp_set('ts_offset', (string) (int) $n);
    bcp_save_cfg();
}

/* ---------------- 数据表与查询 ---------------- */

function bcp_table()
{
    global $zbp;
    return (isset($zbp) && isset($zbp->db->dbpre) ? (string) $zbp->db->dbpre : '') . 'blogsclub_push_logs';
}

function bcp_ensure()
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        global $zbp;
        if (!isset($zbp) || !isset($zbp->db) || !method_exists($zbp->db, 'ExistTable') || !$zbp->db->ExistTable(bcp_table())) {
            bcp_create_table();
        }
    } catch (Exception $e) {
        try {
            bcp_create_table();
        } catch (Exception $e2) {
        }
    }
}

function bcp_create_table()
{
    global $zbp;
    $t = bcp_table();
    $type = isset($zbp->db->type) ? strtolower((string) $zbp->db->type) : 'mysql';
    $cols = '"id" INTEGER PRIMARY KEY AUTOINCREMENT,"cid" INTEGER NOT NULL DEFAULT 0,"title" TEXT NOT NULL DEFAULT \'\',"link" TEXT NOT NULL DEFAULT \'\',"status" TEXT NOT NULL DEFAULT \'\',"inserted" INTEGER NOT NULL DEFAULT 0,"skipped" INTEGER NOT NULL DEFAULT 0,"remaining" INTEGER NOT NULL DEFAULT -1,"msg" TEXT NOT NULL DEFAULT \'\',"retry" INTEGER NOT NULL DEFAULT 0,"push_from" TEXT NOT NULL DEFAULT \'\',"created" INTEGER NOT NULL DEFAULT 0';
    $pcols = '"id" SERIAL PRIMARY KEY,"cid" INTEGER NOT NULL DEFAULT 0,"title" VARCHAR(190) NOT NULL DEFAULT \'\',"link" VARCHAR(480) NOT NULL DEFAULT \'\',"status" VARCHAR(16) NOT NULL DEFAULT \'\',"inserted" SMALLINT NOT NULL DEFAULT 0,"skipped" SMALLINT NOT NULL DEFAULT 0,"remaining" INTEGER NOT NULL DEFAULT -1,"msg" VARCHAR(480) NOT NULL DEFAULT \'\',"retry" SMALLINT NOT NULL DEFAULT 0,"push_from" VARCHAR(16) NOT NULL DEFAULT \'\',"created" INTEGER NOT NULL DEFAULT 0';
    if (strpos($type, 'sqlite') !== false) {
        $zbp->db->Query('CREATE TABLE IF NOT EXISTS "' . $t . '" (' . $cols . ')');
        try {
            $zbp->db->Query('CREATE INDEX IF NOT EXISTS "idx_bcp_cid" ON "' . $t . '" ("cid")');
            $zbp->db->Query('CREATE INDEX IF NOT EXISTS "idx_bcp_created" ON "' . $t . '" ("created")');
        } catch (Exception $e) {
        }
    } elseif (strpos($type, 'postgre') !== false || strpos($type, 'pgsql') !== false) {
        $zbp->db->Query('CREATE TABLE IF NOT EXISTS "' . $t . '" (' . $pcols . ')');
        try {
            $zbp->db->Query('CREATE INDEX IF NOT EXISTS "idx_bcp_cid" ON "' . $t . '" ("cid")');
            $zbp->db->Query('CREATE INDEX IF NOT EXISTS "idx_bcp_created" ON "' . $t . '" ("created")');
        } catch (Exception $e) {
        }
    } else {
        $charset = preg_replace('/[^0-9A-Za-z_]/', '', (string) (isset($zbp->option['ZC_MYSQL_CHARSET']) ? $zbp->option['ZC_MYSQL_CHARSET'] : 'utf8'));
        $engine = preg_replace('/[^0-9A-Za-z_]/', '', (string) (isset($zbp->option['ZC_MYSQL_ENGINE']) ? $zbp->option['ZC_MYSQL_ENGINE'] : 'InnoDB'));
        if ($charset === '') {
            $charset = 'utf8';
        }
        if ($engine === '') {
            $engine = 'InnoDB';
        }
        $columns = '`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,`cid` INT UNSIGNED NOT NULL DEFAULT 0,`title` VARCHAR(190) NOT NULL DEFAULT \'\',`link` VARCHAR(480) NOT NULL DEFAULT \'\',`status` VARCHAR(16) NOT NULL DEFAULT \'\',`inserted` SMALLINT UNSIGNED NOT NULL DEFAULT 0,`skipped` SMALLINT UNSIGNED NOT NULL DEFAULT 0,`remaining` INT NOT NULL DEFAULT -1,`msg` VARCHAR(480) NOT NULL DEFAULT \'\',`retry` SMALLINT UNSIGNED NOT NULL DEFAULT 0,`push_from` VARCHAR(16) NOT NULL DEFAULT \'\',`created` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_bcp_cid` (`cid`),KEY `idx_bcp_created` (`created`)';
        $zbp->db->Query('CREATE TABLE IF NOT EXISTS `' . $t . '` (' . $columns . ') ENGINE=' . $engine . ' DEFAULT CHARSET=' . $charset);
    }
    try {
        if (method_exists($zbp->db, 'ExistColumn') && !$zbp->db->ExistColumn($t, 'retry')) {
            if (strpos($type, 'sqlite') !== false) {
                $zbp->db->Query('ALTER TABLE "' . $t . '" ADD COLUMN "retry" INTEGER NOT NULL DEFAULT 0');
            } elseif (strpos($type, 'postgre') !== false || strpos($type, 'pgsql') !== false) {
                $zbp->db->Query('ALTER TABLE "' . $t . '" ADD COLUMN "retry" SMALLINT NOT NULL DEFAULT 0');
            } else {
                $zbp->db->Query('ALTER TABLE `' . $t . '` ADD COLUMN `retry` SMALLINT UNSIGNED NOT NULL DEFAULT 0');
            }
        }
    } catch (Exception $e) {
    }
}

function bcp_sel($cols, $where = null, $order = null, $limit = null)
{
    global $zbp;
    bcp_ensure();
    $r = $zbp->db->Query($zbp->db->sql->Select(bcp_table(), $cols, $where, $order, $limit));
    return is_array($r) ? $r : array();
}

function bcp_one($cols, $where = null, $order = null)
{
    $r = bcp_sel($cols, $where, $order, array(1));
    return isset($r[0]) ? $r[0] : null;
}

function bcp_ins($v)
{
    global $zbp;
    bcp_ensure();
    return $zbp->db->Query($zbp->db->sql->Insert(bcp_table(), $v));
}

function bcp_upd($v, $w)
{
    global $zbp;
    bcp_ensure();
    return $zbp->db->Query($zbp->db->sql->Update(bcp_table(), $v, $w));
}

function bcp_del($w)
{
    global $zbp;
    bcp_ensure();
    return $zbp->db->Query($zbp->db->sql->Delete(bcp_table(), $w));
}

/* ---------------- 队列 ---------------- */

function bcp_enqueue($id, $from = 'auto')
{
    $id = (int) $id;
    if ($id <= 0) {
        return false;
    }
    try {
        if (bcp_one(array('id'), array(array('=', 'cid', $id), array('IN', 'status', array('pending', 'sending'))))) {
            return false;
        }
        if (bcp_one(array('id'), array(array('=', 'cid', $id), array('=', 'status', 'success')))) {
            return false;
        }
        bcp_ins(array('cid' => $id, 'title' => '', 'link' => '', 'status' => 'pending', 'inserted' => 0, 'skipped' => 0, 'remaining' => -1, 'msg' => '', 'retry' => 0, 'push_from' => (string) $from, 'created' => time()));
        return true;
    } catch (Exception $e) {
        return false;
    }
}

function bcp_process($batch = 3, $deadline = 0)
{
    $out = array('done' => 0, 'success' => 0, 'skip' => 0, 'error' => 0, 'items' => array());
    $batch = max(1, (int) $batch);
    $cfg = bcp_config();
    if (!$cfg['ready']) {
        $out['note'] = '尚未配置 PushID / PushKey，队列保持待推送状态';
        return $out;
    }
    try {
        bcp_upd(array('status' => 'pending'), array(array('=', 'status', 'sending'), array('<', 'created', time() - 600)));
        for ($i = 0; $i < $batch; $i++) {
            if ($deadline > 0 && time() >= (int) $deadline) {
                break;
            }
            $row = bcp_one(array('id', 'cid'), array(array('=', 'status', 'pending')), array('id' => 'ASC'));
            $retry = false;
            if (!$row) {
                $row = bcp_one(array('id', 'cid', 'retry'), array(array('=', 'status', 'error'), array('<', 'retry', BCP_RETRY)), array('id' => 'ASC'));
                $retry = true;
            }
            if (!$row) {
                break;
            }
            $upd = $retry
                ? array(array('status' => 'sending', 'retry' => (int) $row['retry'] + 1, 'created' => time()), array(array('=', 'id', (int) $row['id']), array('=', 'status', 'error')))
                : array(array('status' => 'sending', 'created' => time()), array(array('=', 'id', (int) $row['id']), array('=', 'status', 'pending')));
            bcp_upd($upd[0], $upd[1]);
            $r = bcp_push((int) $row['cid'], $retry ? 'retry' : 'queue');
            $out['done']++;
            if ($r === null) {
                bcp_upd(array('status' => 'pending'), array(array('=', 'id', (int) $row['id'])));
                $out['note'] = '推送未执行（凭证未配置或文章不可推送），已放回队列';
                break;
            }
            $st = ($r['status'] === 'success') ? 'success' : ($r['status'] === 'skip' ? 'skip' : 'error');
            $out[$st]++;
            bcp_upd(array(
                'title' => bcp_cut($r['title'], 190), 'link' => bcp_cut($r['link'], 480), 'status' => $st,
                'inserted' => isset($r['json']['inserted']) ? (int) $r['json']['inserted'] : 0,
                'skipped' => isset($r['json']['skipped']) ? (int) $r['json']['skipped'] : 0,
                'remaining' => isset($r['json']['remaining']) ? (int) $r['json']['remaining'] : -1,
                'msg' => bcp_cut($r['msg'], 480), 'created' => time(),
            ), array(array('=', 'id', (int) $row['id'])));
            $out['items'][] = array('cid' => (int) $row['cid'], 'title' => $r['title'], 'status' => $st, 'msg' => $r['msg']);
            if ($st === 'error' && isset($r['json']['code']) && (int) $r['json']['code'] === 0 && isset($r['json']['remaining']) && (int) $r['json']['remaining'] === 0) {
                $out['note'] = '今日推送额度已用完，剩余队列改天自动继续';
                break;
            }
        }
    } catch (Exception $e) {
        $out['note'] = '队列处理异常：' . $e->getMessage();
    }
    return $out;
}

function bcp_drain($seconds = 40, $batch = 5)
{
    $all = array('done' => 0, 'success' => 0, 'skip' => 0, 'error' => 0, 'items' => array(), 'note' => '');
    $dl = time() + max(3, (int) $seconds);
    while (time() < $dl) {
        $s = bcp_process($batch, $dl);
        foreach (array('done', 'success', 'skip', 'error') as $k) {
            $all[$k] += (int) $s[$k];
        }
        if (!empty($s['items'])) {
            foreach ($s['items'] as $it) {
                if (count($all['items']) < 100) {
                    $all['items'][] = $it;
                }
            }
        }
        if (isset($s['note']) && $s['note'] !== '') {
            $all['note'] = $s['note'];
            break;
        }
        if ((int) $s['done'] === 0) {
            break;
        }
    }
    return $all;
}

function bcp_count_queue()
{
    try {
        return count(bcp_sel(array('id'), array(array('IN', 'status', array('pending', 'sending'))), null, array(1000)));
    } catch (Exception $e) {
        return 0;
    }
}

function bcp_enqueue_existing($limit = 50)
{
    global $zbp;
    $n = 0;
    $limit = max(1, min(200, (int) $limit));
    $cfg = bcp_config();
    $ex = array_map('intval', $cfg['exclude']);
    try {
        $rows = $zbp->db->Query($zbp->db->sql->Select(
            $zbp->table['Post'], array('log_ID', 'log_CateID'),
            array(array('=', 'log_Type', 0), array('=', 'log_Status', 0), array('<=', 'log_PostTime', time() + 60)),
            array('log_PostTime' => 'DESC'), array($limit + 50)
        ));
        foreach ((array) $rows as $p) {
            if ($n >= $limit) {
                break;
            }
            if ($ex && in_array((int) $p['log_CateID'], $ex, true)) {
                continue;
            }
            if (bcp_enqueue((int) $p['log_ID'], 'batch')) {
                $n++;
            }
        }
    } catch (Exception $e) {
    }
    return $n;
}

function bcp_shutdown()
{
    try {
        @ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
            @set_time_limit(120);
            bcp_drain(45, 5);
        } else {
            @set_time_limit(15);
            bcp_drain(2, 3);
        }
    } catch (Exception $e) {
    }
}

/* ---------------- 推送 ---------------- */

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

/* ---------------- 文章 ---------------- */

function bcp_post($id)
{
    global $zbp;
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    try {
        $rows = $zbp->db->Query($zbp->db->sql->Select($zbp->table['Post'], '*', array(array('=', 'log_ID', $id)), null, 1));
    } catch (Exception $e) {
        return null;
    }
    if (!is_array($rows) || !isset($rows[0])) {
        return null;
    }
    $r = $rows[0];
    $sv = (int) (isset($r['log_Status']) ? $r['log_Status'] : 0);
    $created = (int) (isset($r['log_PostTime']) ? $r['log_PostTime'] : 0);
    if ($created <= 0) {
        $created = (int) (isset($r['log_CreateTime']) ? $r['log_CreateTime'] : 0);
    }
    $text = (string) (isset($r['log_Content']) ? $r['log_Content'] : '');
    if ($text === '') {
        $text = (string) (isset($r['log_Intro']) ? $r['log_Intro'] : '');
    }
    return array(
        'id' => $id,
        'title' => (string) (isset($r['log_Title']) ? $r['log_Title'] : ''),
        'link' => bcp_link($id),
        'created' => $created,
        'type' => ((int) (isset($r['log_Type']) ? $r['log_Type'] : 0) === 0) ? 'post' : 'page',
        'status' => ($sv === (int) ZC_POST_STATUS_PUBLIC) ? 'publish' : 'draft',
        'password' => (defined('ZC_POST_STATUS_PASSWORD') && ($sv & (int) ZC_POST_STATUS_PASSWORD)) ? 'protected' : '',
        'text' => $text,
    );
}

function bcp_link($id)
{
    global $zbp;
    $id = (int) $id;
    $host = (isset($zbp) && isset($zbp->host)) ? rtrim((string) $zbp->host, '/') : '';
    try {
        if (isset($zbp) && is_object($zbp) && method_exists($zbp, 'GetPostByID')) {
            $p = $zbp->GetPostByID($id);
            if (is_object($p) && isset($p->ID) && (int) $p->ID === $id) {
                $u = $p->Url;
                if (is_string($u) && $u !== '') {
                    return preg_match('#^https?://#i', $u) ? $u : $host . '/' . ltrim($u, '/');
                }
            }
        }
    } catch (Exception $e) {
    }
    return $host . '/?id=' . $id;
}

function bcp_recent($page = 1, $size = 30)
{
    global $zbp;
    $page = max(1, (int) $page);
    $size = max(1, min(100, (int) $size));
    try {
        $rows = $zbp->db->Query($zbp->db->sql->Select(
            $zbp->table['Post'], array('log_ID', 'log_Title', 'log_PostTime', 'log_Status'),
            array(array('=', 'log_Type', 0), array('=', 'log_Status', 0)),
            array('log_PostTime' => 'DESC'), array(($page - 1) * $size, $size)
        ));
    } catch (Exception $e) {
        return array();
    }
    $out = array();
    foreach ((array) $rows as $r) {
        $out[] = array(
            'id' => (int) $r['log_ID'], 'title' => (string) $r['log_Title'], 'created' => (int) $r['log_PostTime'],
            'locked' => (defined('ZC_POST_STATUS_PASSWORD') && ((int) $r['log_Status'] & (int) ZC_POST_STATUS_PASSWORD)),
        );
    }
    return $out;
}

function bcp_excluded($id, $cats)
{
    global $zbp;
    $ids = array();
    foreach ((array) $cats as $c) {
        $ids[] = (string) (int) $c;
    }
    if (!$ids) {
        return false;
    }
    try {
        $r = $zbp->db->Query($zbp->db->sql->Select($zbp->table['Post'], array('log_CateID'), array(array('=', 'log_ID', (int) $id)), null, 1));
        return isset($r[0]) && in_array((string) (int) $r[0]['log_CateID'], $ids, true);
    } catch (Exception $e) {
        return false;
    }
}

function bcp_excerpt($text, $len = 200)
{
    $text = preg_replace('/<!--\s*more\s*-->/i', '', (string) $text);
    $text = trim(preg_replace('/\s+/u', ' ', trim(strip_tags($text))));
    return bcp_cut($text, $len);
}

function bcp_cut($s, $len = 200)
{
    $s = (string) $s;
    $len = (int) $len;
    if ($s === '' || $len <= 0) {
        return '';
    }
    if (function_exists('mb_strlen') && mb_strlen($s, 'UTF-8') <= $len) {
        return $s;
    }
    if (function_exists('mb_substr')) {
        return ($len <= 1) ? mb_substr($s, 0, $len, 'UTF-8') : mb_substr($s, 0, $len - 1, 'UTF-8') . '…';
    }
    return strlen($s) > $len ? substr($s, 0, $len) : $s;
}

function bcp_skip($msg, $title, $link)
{
    return array('ok' => false, 'msg' => $msg, 'title' => $title, 'link' => $link, 'json' => null, 'status' => 'skip');
}

/* ---------------- 日志 ---------------- */

function bcp_logs($limit = 50)
{
    return bcp_sel('*', null, array('id' => 'DESC'), array(max(1, min(200, (int) $limit))));
}

function bcp_stats()
{
    $st = array('success' => 0, 'error' => 0, 'skip' => 0, 'pending' => 0, 'sending' => 0);
    try {
        foreach (bcp_sel(array('status'), null, null, array(5000)) as $r) {
            $k = (string) $r['status'];
            if (isset($st[$k])) {
                $st[$k]++;
            }
        }
    } catch (Exception $e) {
    }
    return $st;
}

function bcp_states($ids)
{
    $map = array();
    $clean = array();
    foreach ((array) $ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $clean[] = $id;
        }
    }
    if (!$clean) {
        return $map;
    }
    try {
        foreach (bcp_sel('*', array(array('IN', 'cid', $clean)), array('id' => 'DESC'), array(300)) as $r) {
            $cid = (int) $r['cid'];
            if ($cid > 0 && !isset($map[$cid])) {
                $map[$cid] = $r;
            }
        }
    } catch (Exception $e) {
    }
    return $map;
}

function bcp_manual_log($id, $title, $link, $r, $from)
{
    try {
        bcp_ins(array(
            'cid' => (int) $id, 'title' => bcp_cut($title, 190), 'link' => bcp_cut($link, 480),
            'status' => isset($r['status']) ? (string) $r['status'] : 'error',
            'inserted' => isset($r['json']['inserted']) ? (int) $r['json']['inserted'] : 0,
            'skipped' => isset($r['json']['skipped']) ? (int) $r['json']['skipped'] : 0,
            'remaining' => isset($r['json']['remaining']) ? (int) $r['json']['remaining'] : -1,
            'msg' => bcp_cut(isset($r['msg']) ? $r['msg'] : '', 480),
            'retry' => 0, 'push_from' => (string) $from, 'created' => time(),
        ));
        bcp_clean_logs();
    } catch (Exception $e) {
    }
}

function bcp_clear_logs()
{
    try {
        bcp_del(array('>', 'id', 0));
        return true;
    } catch (Exception $e) {
        return false;
    }
}

function bcp_clean_logs()
{
    try {
        $keep = max(50, (int) bcp_config()['keep']);
        $rows = bcp_sel(array('id'), null, array('id' => 'DESC'), array($keep, 1));
        if (isset($rows[0]) && (int) $rows[0]['id'] > 0) {
            bcp_del(array('<', 'id', (int) $rows[0]['id']));
        }
    } catch (Exception $e) {
    }
}

/* ---------------- 后台辅助 ---------------- */

function bcp_esc($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function bcp_status($s)
{
    $m = array('success' => '成功', 'error' => '失败', 'skip' => '跳过', 'pending' => '待推送', 'sending' => '推送中');
    $s = (string) $s;
    return isset($m[$s]) ? $m[$s] : '未知';
}

function bcp_purl($file = '')
{
    global $zbp;
    $host = (isset($zbp) && isset($zbp->host)) ? rtrim((string) $zbp->host, '/') : '';
    $root = (isset($zbp) && isset($zbp->path)) ? rtrim(str_replace('\\', '/', (string) $zbp->path), '/') : '';
    $dir = rtrim(str_replace('\\', '/', dirname(__FILE__)), '/');
    $rel = ($root !== '' && strpos($dir, $root) === 0) ? ltrim(substr($dir, strlen($root)), '/') : '';
    if ($rel === '' || strpos($rel, 'zb_users/plugin/') === false) {
        $rel = 'zb_users/plugin/' . BCP_ID;
    }
    return $host . '/' . $rel . '/' . ltrim((string) $file, '/');
}

function bcp_aurl()
{
    global $zbp;
    $host = (isset($zbp) && isset($zbp->host)) ? rtrim((string) $zbp->host, '/') : '';
    return $host . '/zb_system/cmd.php?act=ajax&src=' . rawurlencode(BCP_AJAX);
}

function bcp_cats()
{
    global $zbp;
    try {
        $r = $zbp->db->Query($zbp->db->sql->Select($zbp->table['Category'], array('cate_ID', 'cate_Name'), array(array('=', 'cate_Type', 0)), array('cate_Order' => 'ASC')));
        return is_array($r) ? $r : array();
    } catch (Exception $e) {
        return array();
    }
}

function bcp_verify()
{
    global $zbp;
    $token = trim((string) GetVars('csrfToken', 'POST'));
    if ($token !== '' && isset($zbp) && method_exists($zbp, 'VerifyCSRFToken') && $zbp->VerifyCSRFToken($token)) {
        return true;
    }
    $ref = isset($_SERVER['HTTP_REFERER']) ? trim((string) $_SERVER['HTTP_REFERER']) : '';
    if ($ref !== '') {
        $host = (isset($zbp) && isset($zbp->host)) ? rtrim((string) $zbp->host, '/') : '';
        if ($host !== '' && stripos(str_replace(array(':80/', ':443/'), '/', $ref), str_replace(array(':80/', ':443/'), '/', $host)) === 0) {
            return true;
        }
    }
    return false;
}

function bcp_exit($arr)
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
    $json = json_encode($arr, $flags);
    echo ($json === false) ? json_encode(array('code' => 0, 'msg' => 'response encode failed'), $flags) : $json;
    exit;
}

function bcp_ajax($src = null)
{
    global $zbp;
    if ($src !== null && (string) $src !== BCP_AJAX) {
        return;
    }
    @set_time_limit(60);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        bcp_exit(array('code' => 0, 'msg' => '仅支持 POST 请求'));
    }
    if (!$zbp->CheckRights('root')) {
        bcp_exit(array('code' => 0, 'msg' => '需要管理员权限（当前登录态失效，请重新登录后台后重试）'));
    }
    if (!$zbp->CheckPlugin(BCP_ID)) {
        bcp_exit(array('code' => 0, 'msg' => '插件尚未启用，请到插件管理页启用后重试'));
    }
    if (!bcp_verify()) {
        bcp_exit(array('code' => 0, 'msg' => '请求校验失败，请刷新插件面板后重试'));
    }
    bcp_ensure();
    $do = isset($_POST['do']) ? trim((string) $_POST['do']) : '';
    switch ($do) {
        case 'test':
            $r = bcp_test();
            bcp_exit(array('code' => $r['ok'] ? 1 : 0, 'msg' => $r['msg']));
            break;
        case 'push':
            $id = isset($_POST['id']) ? (int) $_POST['id'] : (isset($_POST['cid']) ? (int) $_POST['cid'] : 0);
            if ($id <= 0) {
                bcp_exit(array('code' => 0, 'msg' => '缺少文章 id 参数'));
            }
            @set_time_limit(30);
            $r = bcp_push($id, 'manual');
            if ($r === null) {
                bcp_exit(array('code' => 0, 'msg' => '推送未执行：请先到插件设置里填写 PushID 与 PushKey'));
            }
            bcp_manual_log($id, $r['title'], $r['link'], $r, 'manual');
            bcp_exit(array(
                'code' => $r['ok'] ? 1 : 0, 'msg' => $r['msg'],
                'data' => array('id' => $id, 'title' => $r['title'], 'status' => $r['status'],
                    'inserted' => isset($r['json']['inserted']) ? (int) $r['json']['inserted'] : 0,
                    'skipped' => isset($r['json']['skipped']) ? (int) $r['json']['skipped'] : 0,
                    'remaining' => isset($r['json']['remaining']) ? (int) $r['json']['remaining'] : -1),
            ));
            break;
        case 'enqueueall':
            $n = bcp_enqueue_existing(50);
            if ($n > 0) {
                register_shutdown_function('bcp_shutdown');
                bcp_exit(array('code' => 1, 'msg' => '已加入推送队列 ' . $n . ' 篇文章，正在自动连续推送（可在下方日志中实时查看结果）', 'data' => array('queued' => $n, 'remaining' => bcp_count_queue())));
            }
            bcp_exit(array('code' => 1, 'msg' => '没有需要补推的文章（已发布文章都推送成功过，或已在队列中）'));
            break;
        case 'process':
            $s = bcp_drain(20, 5);
            $rem = bcp_count_queue();
            $lines = array();
            if (!empty($s['items'])) {
                foreach ($s['items'] as $i => $it) {
                    if ($i >= 30) {
                        $lines[] = '……其余 ' . (count($s['items']) - 30) . ' 条结果见下方推送日志';
                        break;
                    }
                    $lines[] = '「' . $it['title'] . '」' . ($it['status'] === 'success' ? '成功' : ($it['status'] === 'skip' ? '跳过' : '失败')) . '：' . $it['msg'];
                }
            }
            $msg = '本次处理 ' . (int) $s['done'] . ' 篇（成功 ' . (int) $s['success'] . '，跳过 ' . (int) $s['skip'] . '，失败 ' . (int) $s['error'] . '），队列剩余 ' . $rem . ' 篇';
            if (!empty($s['note'])) {
                $msg .= '。' . $s['note'];
            }
            if ($lines) {
                $msg .= "\n" . implode("\n", $lines);
            }
            bcp_exit(array(
                'code' => ((int) $s['error'] === 0 || $rem === 0) ? 1 : 0, 'msg' => $msg,
                'data' => array('done' => (int) $s['done'], 'success' => (int) $s['success'], 'skip' => (int) $s['skip'], 'error' => (int) $s['error'], 'remaining' => $rem, 'note' => isset($s['note']) ? (string) $s['note'] : ''),
            ));
            break;
        case 'clearlog':
            $ok = bcp_clear_logs();
            bcp_exit(array('code' => $ok ? 1 : 0, 'msg' => $ok ? '推送日志已清空' : '日志清空失败（日志表可能不存在）'));
            break;
        default:
            bcp_exit(array('code' => 0, 'msg' => '未知操作：' . strip_tags($do)));
    }
}

/* ---------------- 钩子与生命周期 ---------------- */

function bcp_hooks()
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    Add_Filter_Plugin('Filter_Plugin_PostArticle_Succeed', 'bcp_on_publish');
    Add_Filter_Plugin('Filter_Plugin_Admin_LeftMenu', 'bcp_menu');
    Add_Filter_Plugin('Filter_Plugin_Cmd_Ajax', 'bcp_cmd');
}

function ActivePlugin_exyone_blogsclub_push()
{
    bcp_hooks();
}

function bcp_on_publish(&$article)
{
    try {
        $cfg = bcp_config();
        if (!$cfg['auto'] || !is_object($article)) {
            return;
        }
        $id = (int) (isset($article->ID) ? $article->ID : 0);
        if ($id <= 0 || (int) (isset($article->Type) ? $article->Type : -1) !== 0 || (int) (isset($article->Status) ? $article->Status : -1) !== (int) ZC_POST_STATUS_PUBLIC) {
            return;
        }
        if (bcp_enqueue($id, 'auto')) {
            register_shutdown_function('bcp_shutdown');
        }
    } catch (Exception $e) {
    }
}

function bcp_menu(&$menus)
{
    if (!function_exists('MakeLeftMenu') || !is_array($menus)) {
        return;
    }
    $menus['nav_blogsclub_push'] = MakeLeftMenu('root', 'BlogsClub', bcp_purl('include.php'), 'nav_blogsclub_push', 'aBlogsClubPush', '', 'icon-grid-fill');
}

function bcp_cmd($src)
{
    if ((string) $src === BCP_AJAX) {
        bcp_ajax($src);
    }
}

function InstallPlugin_exyone_blogsclub_push()
{
    bcp_init_cfg();
    bcp_create_table();
}

function UninstallPlugin_exyone_blogsclub_push()
{
    // 停用插件时保留配置与日志，避免仅停用就丢失数据。
}

function UpdatePlugin_exyone_blogsclub_push()
{
    bcp_init_cfg();
    bcp_create_table();
}

/* ---------------- 后台面板 ---------------- */

function bcp_panel($ctx)
{
    global $zbp;
    extract($ctx, EXTR_SKIP);
    ?>
<div id="divMain">
  <div class="divHeader">BlogsClub 主动推送
    <span style="font-size:12px;font-weight:normal;color:#999;">v<?php echo bcp_esc(BCP_VER); ?></span>
  </div>
  <div class="SubMenu">
    <a href="#bcp-panel"><span class="m-left m-now">推送面板</span></a>
    <a href="#bcp-settings"><span class="m-left">插件设置</span></a>
  </div>
  <div id="divMain2">
    <div id="bcp-message" class="message" style="display:none;white-space:pre-line;"></div>
    <?php if (!$cfg['ready']): ?>
    <p class="bcp-alert">还未配置推送凭证：请先在 BlogsClub 个人中心 - 内容管理 - 文章列表 - 主动推送 中创建凭证，然后到下方<a href="#bcp-settings">插件设置</a>里填写。配置完成前无法推送。</p>
    <?php endif; ?>
    <?php if (!empty($localHost)): ?>
    <p class="bcp-alert">当前站点地址为 <?php echo bcp_esc($zbp->host); ?>（内网/本地地址）。推送时文章 link 会使用该地址，而 BlogsClub 要求 link 域名与凭证绑定的博客域名一致；不一致时接口会拒绝推送且不扣额度。请把 ZBlog 站点地址（ZC_BLOG_HOST / 固定域名）设为与凭证一致的公网域名，并用该域名访问后台。</p>
    <?php endif; ?>
    <?php if ($queue > 0): ?>
    <p class="bcp-notice">当前有 <?php echo (int) $queue; ?> 篇文章在推送队列中，打开本面板时会自动连续推送直至处理完成，也可以点击下方「立即处理队列」。</p>
    <?php endif; ?>
    <?php if ($fails > 0): ?>
    <p class="bcp-alert">有 <?php echo (int) $fails; ?> 条失败记录（失败会自动重试最多 <?php echo (int) BCP_RETRY; ?> 次），可在下方推送日志中查看失败原因。</p>
    <?php endif; ?>
    <a id="bcp-panel"></a>
    <div class="bcp-cards">
      <div class="bcp-card"><div class="bcp-card-label">推送凭证</div><div class="bcp-card-value"><?php echo $cfg['ready'] ? '<span class="bcp-ok">已配置</span>' : '<span class="bcp-err">未配置</span>'; ?></div><div class="bcp-card-sub">PushID：<?php echo $cfg['id'] !== '' ? bcp_esc($cfg['id']) : '<span style="color:#bbb;">—</span>'; ?></div></div>
      <div class="bcp-card"><div class="bcp-card-label">自动推送</div><div class="bcp-card-value"><?php echo $cfg['auto'] ? '<span class="bcp-ok">已开启</span>' : '<span class="bcp-err">已关闭</span>'; ?></div><div class="bcp-card-sub">发布文章后入队，响应输出后推送</div></div>
      <div class="bcp-card"><div class="bcp-card-label">推送成功</div><div class="bcp-card-value bcp-ok"><?php echo (int) $stats['success']; ?> 次</div><div class="bcp-card-sub">跳过 <?php echo (int) $stats['skip']; ?> 次（重复/不符合条件）</div></div>
      <div class="bcp-card"><div class="bcp-card-label">待推送队列</div><div class="bcp-card-value <?php echo $queue > 0 ? 'bcp-warn' : ''; ?>"><?php echo (int) $queue; ?> 篇</div><div class="bcp-card-sub">失败 <?php echo (int) $stats['error']; ?> 条（自动重试 ≤<?php echo (int) BCP_RETRY; ?> 次）</div></div>
      <div class="bcp-card"><div class="bcp-card-label">时间偏差校准</div><div class="bcp-card-value"><?php if (abs($tsOff) > 5): ?><span class="bcp-warn"><?php echo $tsOff > 0 ? '+' : ''; echo (int) $tsOff; ?> 秒</span><?php else: ?><span class="bcp-ok">正常</span><?php endif; ?></div><div class="bcp-card-sub">签名时间戳已按 BlogsClub 服务器自动校准</div></div>
    </div>
    <fieldset style="margin:10px 0 15px;padding:12px 15px;border:1px solid #ddd;">
      <legend style="font-weight:bold;">推送操作</legend>
      <div class="bcp-toolbar-btns">
        <input type="button" class="button" id="bcp-test" value="测试通信" />
        <input type="button" class="button" id="bcp-process" value="立即处理队列" />
        <input type="button" class="button" id="bcp-enqueueall" value="补推存量文章" />
      </div>
      <p class="note" style="margin:8px 0 0;">「测试通信」验证 PushID / PushKey、HMAC 签名与时间同步是否正常（不消耗额度）；「补推存量文章」把历史已发布但未推送过的文章加入队列（每次最多 50 篇），自动连续推送直至完成，无需多次点击。</p>
    </fieldset>
    <h3>手动推送（已发布文章，第 <?php echo (int) $page; ?> 页）</h3>
    <table class="tableFull tableBorder">
      <thead><tr><th style="width:45%;">文章标题</th><th style="width:17%;">发布时间</th><th style="width:20%;">最近推送</th><th style="width:18%;">操作</th></tr></thead>
      <tbody>
      <?php if (empty($posts)): ?>
        <tr><td colspan="4" style="color:#999;"><?php echo $page > 1 ? '没有更多文章了' : '暂无已发布文章'; ?></td></tr>
      <?php else: foreach ($posts as $p):
        $pid = (int) $p['id'];
        $locked = !empty($p['locked']);
        $last = isset($states[$pid]) ? $states[$pid] : null;
      ?>
        <tr>
          <td><a href="<?php echo bcp_esc($zbp->host . 'zb_system/cmd.php?act=ArticleEdt&amp;id=' . $pid); ?>" target="_blank"><?php echo bcp_esc($p['title']); ?></a><?php if ($locked): ?> <span style="color:#e67e22;font-size:12px;">（密码保护，不推送）</span><?php endif; ?></td>
          <td><?php echo bcp_esc(date('Y-m-d H:i', (int) $p['created'])); ?></td>
          <td><?php if ($last): ?><span class="bcp-badge bcp-badge-<?php echo bcp_esc($last['status']); ?>"><?php echo bcp_esc(bcp_status($last['status'])); ?></span> <span style="font-size:11px;color:#aaa;"><?php echo bcp_esc(date('m-d H:i', (int) $last['created'])); ?></span><?php else: ?><span style="color:#bbb;">未推送过</span><?php endif; ?></td>
          <td><?php if ($locked): ?><input type="button" class="button" value="推送" disabled="disabled" /><?php else: ?><input type="button" class="button bcp-push" value="推送" data-id="<?php echo $pid; ?>" /><?php endif; ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
    <?php if ($page > 1 || count($posts) >= $pageSize): ?>
    <p style="margin:8px 0 0;">
      <?php if ($page > 1): ?><a class="button" href="<?php echo bcp_esc($selfUrl . '?page=' . ($page - 1)); ?>">上一页</a><?php endif; ?>
      <?php if (count($posts) >= $pageSize): ?><a class="button" href="<?php echo bcp_esc($selfUrl . '?page=' . ($page + 1)); ?>">下一页</a><?php endif; ?>
    </p>
    <?php endif; ?>
    <p class="note" style="font-size:12px;margin:6px 0 0;">提示：重复推送是安全的 —— BlogsClub 按链接自动去重，重复推送不会消耗每日额度；已推送成功的文章编辑后不会自动重推，需要同步时可点「推送」。</p>
    <h3 style="margin-top:25px;">推送日志（最近 50 条）<input type="button" class="button" id="bcp-clearlog" value="清空日志" style="margin-left:10px;" /></h3>
    <table class="tableFull tableBorder">
      <thead><tr><th style="width:15%;">时间</th><th style="width:8%;">来源</th><th style="width:27%;">文章</th><th style="width:8%;">结果</th><th style="width:32%;">说明</th><th style="width:10%;">剩余额度</th></tr></thead>
      <tbody>
      <?php if (empty($logs)): ?>
        <tr><td colspan="6" style="color:#999;">暂无推送记录（发布文章、补推存量或手动推送后，这里会显示逐条结果与失败原因）</td></tr>
      <?php else: foreach ($logs as $lg):
        $fm = array('auto' => '自动', 'queue' => '队列', 'retry' => '重试', 'manual' => '手动', 'batch' => '补推');
        $fk = isset($fm[(string) $lg['push_from']]) ? $fm[(string) $lg['push_from']] : $lg['push_from'];
      ?>
        <tr>
          <td><?php echo bcp_esc(date('Y-m-d H:i:s', (int) $lg['created'])); ?></td>
          <td><?php echo bcp_esc($fk); ?></td>
          <td><?php if ((string) $lg['link'] !== ''): ?><a href="<?php echo bcp_esc($lg['link']); ?>" target="_blank" rel="noopener"><?php echo bcp_esc((string) $lg['title'] !== '' ? $lg['title'] : ('id=' . (int) $lg['cid'])); ?></a><?php else: ?><?php echo bcp_esc((string) $lg['title'] !== '' ? $lg['title'] : ('id=' . (int) $lg['cid'])); ?><?php endif; ?></td>
          <td><span class="bcp-badge bcp-badge-<?php echo bcp_esc($lg['status']); ?>"><?php echo bcp_esc(bcp_status($lg['status'])); ?></span><?php if ((string) $lg['status'] === 'error' && (int) $lg['retry'] > 0): ?> <span style="font-size:11px;color:#aaa;">(已重试<?php echo (int) $lg['retry']; ?>次)</span><?php endif; ?></td>
          <td style="word-break:break-all;"><?php echo bcp_esc($lg['msg']); ?></td>
          <td><?php echo (int) $lg['remaining'] >= 0 ? (int) $lg['remaining'] . ' 篇' : '—'; ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
    <a id="bcp-settings"></a>
    <h3 style="margin-top:30px;">插件设置</h3>
    <form method="post" action="<?php echo bcp_esc($selfUrl); ?>#bcp-settings">
      <input type="hidden" name="csrfToken" value="<?php echo bcp_esc($token); ?>" />
      <table class="tableFull tableBorder">
        <tr><th style="width:20%;text-align:left;">PushID</th><td><input type="text" name="push_id" value="<?php echo bcp_esc($cfg['id']); ?>" size="50" /><br /><small>必填。在 BlogsClub 个人中心 - 内容管理 - 文章列表 - 主动推送 中创建凭证后获得，形如 BC2611K7M2XQ9RN4AP。</small></td></tr>
        <tr><th style="text-align:left;">PushKey</th><td><input type="password" name="push_key" value="" size="50" placeholder="<?php echo $cfg['key'] !== '' ? '已配置，留空表示不修改' : ''; ?>" /><br /><small>必填。仅保存在你博客数据库并用于本地计算签名，不会随任何请求发送出去。</small></td></tr>
        <tr><th style="text-align:left;">发布文章后自动推送</th><td><label><input type="radio" name="auto_push" value="1"<?php echo $cfg['auto'] ? ' checked="checked"' : ''; ?> /> 开启（推荐）</label> &nbsp;&nbsp; <label><input type="radio" name="auto_push" value="0"<?php echo !$cfg['auto'] ? ' checked="checked"' : ''; ?> /> 关闭</label><br /><small>发布动作只做本地推送队列，推送在页面响应输出后进行。关闭后仍可在上方面板手动推送。</small></td></tr>
        <tr><th style="text-align:left;">HTTPS 证书校验</th><td><label><input type="radio" name="ssl_verify" value="1"<?php echo $cfg['ssl'] ? ' checked="checked"' : ''; ?> /> 校验（推荐）</label> &nbsp;&nbsp; <label><input type="radio" name="ssl_verify" value="0"<?php echo !$cfg['ssl'] ? ' checked="checked"' : ''; ?> /> 关闭校验</label><br /><small>若服务器 CA 根证书缺失导致推送失败（日志提示证书错误），可暂时关闭，但建议尽快更新 CA 证书。</small></td></tr>
        <tr><th style="text-align:left;">摘要推送方式</th><td><label><input type="radio" name="desc_mode" value="auto"<?php echo $cfg['desc'] === 'auto' ? ' checked="checked"' : ''; ?> /> 推送摘要（正文前 200 字）</label> &nbsp;&nbsp; <label><input type="radio" name="desc_mode" value="none"<?php echo $cfg['desc'] === 'none' ? ' checked="checked"' : ''; ?> /> 不推送摘要</label><br /><small>摘要仅用于 BlogsClub 文章列表展示，BlogsClub 会自动清洗，不会执行任何 HTML。</small></td></tr>
        <tr><th style="text-align:left;">排除分类</th><td>
          <?php if (empty($cats)): ?><span style="color:#999;">当前博客没有分类，无需配置。</span><?php else: foreach ($cats as $cat): ?><label style="display:inline-block;margin-right:15px;"><input type="checkbox" name="exclude_cats[]" value="<?php echo (int) $cat['cate_ID']; ?>"<?php echo isset($excluded[(string) (int) $cat['cate_ID']]) ? ' checked="checked"' : ''; ?> /> <?php echo bcp_esc($cat['cate_Name']); ?></label><?php endforeach; endif; ?>
          <br /><small>勾选的分类下的文章不会被推送（自动与手动都不会）。</small>
        </td></tr>
        <tr><th style="text-align:left;">日志保留条数</th><td><input type="number" name="log_keep" value="<?php echo (int) $cfg['keep']; ?>" min="50" /><br /><small>推送日志超出数量后自动清理最旧的记录（最小 50 条）。</small></td></tr>
        <tr><td colspan="2"><input type="submit" name="save_bcp" class="button" value="保存设置" /></td></tr>
      </table>
    </form>
  </div>
</div>
<style>
.bcp-cards{display:flex;flex-wrap:wrap;gap:12px;margin:12px 0 15px}
.bcp-card{flex:1 1 180px;min-width:150px;max-width:100%;box-sizing:border-box;background:#fff;border:1px solid #e8ecf2;border-radius:8px;padding:14px 16px}
.bcp-card-label{font-size:12px;color:#999;margin-bottom:6px}
.bcp-card-value{font-size:20px;font-weight:600;color:#333;word-break:break-all}
.bcp-card-sub{font-size:12px;color:#aaa;margin-top:6px;word-break:break-all}
.bcp-ok{color:#46c07a}.bcp-err{color:#e74c3c}.bcp-warn{color:#e67e22}
.bcp-toolbar-btns{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.bcp-badge{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;white-space:nowrap}
.bcp-badge-success{background:#e6f7ee;color:#1e9e5a}.bcp-badge-error{background:#fdeaea;color:#dc3545}
.bcp-badge-skip{background:#f0f2f5;color:#888}.bcp-badge-pending{background:#fff7e6;color:#d48806}.bcp-badge-sending{background:#e6f4ff;color:#1677ff}
.bcp-alert,.bcp-notice{padding:8px 12px;border-radius:4px;margin:10px 0}.bcp-alert{background:#fdeaea;color:#a93226}.bcp-notice{background:#fff7e6;color:#a86a00}
#bcp-message{word-break:break-word}
@media(max-width:767px){.bcp-cards{gap:10px}.bcp-card{flex:1 1 calc(50% - 5px);padding:12px 14px}.bcp-card-value{font-size:18px}.bcp-toolbar-btns .button{flex:1 1 auto}}
@media(max-width:400px){.bcp-card{flex:1 1 100%}}
</style>
<script>
(function () {
  'use strict';
  var ACT = <?php echo json_encode($ajaxUrl); ?>;
  var TOKEN = <?php echo json_encode($token); ?>;
  var AUTO = <?php echo !empty($queue) && !empty($cfg['ready']) ? 'true' : 'false'; ?>;
  if (!TOKEN) { var m = document.querySelector('meta[name="csrfToken"]'); if (m) { TOKEN = m.getAttribute('content') || ''; } }
  function el(id) { return document.getElementById(id); }
  function show(type, msg) {
    var box = el('bcp-message');
    if (!box) { window.alert(String(msg)); return; }
    box.style.display = 'block';
    box.style.whiteSpace = 'pre-line';
    box.style.color = type === 'error' ? '#dc3545' : (type === 'success' ? '#1e9e5a' : '#333');
    box.textContent = String(msg);
    window.scrollTo(0, 0);
  }
  function post(action, data) {
    return new Promise(function (resolve, reject) {
      var payload = { csrfToken: TOKEN };
      payload['do'] = action;
      if (data) { for (var k in data) { if (Object.prototype.hasOwnProperty.call(data, k)) { payload[k] = data[k]; } } }
      var body = [];
      for (var key in payload) { if (Object.prototype.hasOwnProperty.call(payload, key)) { body.push(encodeURIComponent(key) + '=' + encodeURIComponent(payload[key])); } }
      var xhr = new XMLHttpRequest();
      xhr.open('POST', ACT, true);
      xhr.withCredentials = true;
      xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) { return; }
        var text = xhr.responseText || '', json;
        try { json = JSON.parse(text); }
        catch (e) { reject(new Error('接口返回非 JSON（HTTP ' + xhr.status + '）：' + text.slice(0, 160))); return; }
        resolve(json);
      };
      xhr.onerror = function () { reject(new Error('网络错误')); };
      xhr.send(body.join('&'));
    });
  }
  function on(id, evt, fn) { var n = el(id); if (n) { n.addEventListener(evt, fn); } }
  var loop = 0;
  function processLoop(btn, label) {
    var my = ++loop, agg = { done: 0, success: 0, skip: 0, error: 0 }, idle = 0;
    function text(d) {
      var t = '已处理 ' + agg.done + ' 篇（成功 ' + agg.success + ' / 跳过 ' + agg.skip + ' / 失败 ' + agg.error + '）';
      if (d && typeof d.remaining === 'number') { t += '，队列剩余 ' + d.remaining + ' 篇'; }
      return t;
    }
    function finish(type, msg, delay) {
      show(type, msg);
      if (btn) { btn.disabled = false; btn.value = label; }
      window.setTimeout(function () { window.location.reload(); }, delay || 1800);
    }
    function round() {
      if (my !== loop) { return; }
      post('process', {}).then(function (json) {
        if (my !== loop) { return; }
        var d = (json && json.data) ? json.data : {};
        agg.done += d.done || 0; agg.success += d.success || 0; agg.skip += d.skip || 0; agg.error += d.error || 0;
        if (d.note) { finish(json.code == 1 ? 'success' : 'error', text(d) + '\n' + d.note, 2500); return; }
        if (d.remaining === 0) { finish('success', text(d) + '\n队列已全部处理完成。', 1500); return; }
        if ((d.done || 0) > 0) { idle = 0; show('notice', text(d) + '，继续处理中…'); window.setTimeout(round, 300); }
        else if (idle < 3) { idle++; show('notice', text(d) + '，等待后台推送结果…'); window.setTimeout(round, 1500); }
        else { finish(json.code == 1 ? 'success' : 'error', text(d) + '\n队列仍有剩余，稍后打开本面板或发布文章时会自动继续，也可再点「' + label + '」。', 2500); }
      }).catch(function (err) {
        show('error', '请求失败：' + err.message + '，已暂停。可再次点击「' + label + '」继续。');
        if (btn) { btn.disabled = false; btn.value = label; }
      });
    }
    round();
  }
  on('bcp-test', 'click', function () {
    var btn = this; btn.disabled = true; btn.value = '测试中...';
    post('test', {}).then(function (json) {
      show(json.code == 1 ? 'success' : 'error', json.msg);
      if (json.code == 1) { window.setTimeout(function () { window.location.reload(); }, 2500); }
    }).catch(function (err) { show('error', '请求失败：' + err.message); })
      .then(function () { btn.disabled = false; btn.value = '测试通信'; });
  });
  on('bcp-process', 'click', function () { var b = this; b.disabled = true; b.value = '处理中...'; processLoop(b, '立即处理队列'); });
  on('bcp-enqueueall', 'click', function () {
    if (!window.confirm('把历史已发布、未推送成功的文章加入推送队列（每次最多 50 篇），并自动连续推送直至完成？')) { return; }
    var btn = this; btn.disabled = true; btn.value = '入队中...';
    post('enqueueall', {}).then(function (json) {
      if (json.code == 1 && json.data && json.data.remaining > 0) { show('notice', json.msg); btn.value = '自动推送中...'; processLoop(btn, '补推存量文章'); }
      else { show(json.code == 1 ? 'success' : 'error', json.msg); btn.disabled = false; btn.value = '补推存量文章'; window.setTimeout(function () { window.location.reload(); }, 1800); }
    }).catch(function (err) { show('error', '请求失败：' + err.message); btn.disabled = false; btn.value = '补推存量文章'; });
  });
  (function () {
    var btns = document.querySelectorAll('.bcp-push');
    for (var i = 0; i < btns.length; i++) {
      (function (btn) {
        btn.addEventListener('click', function () {
          if (btn.disabled) { return; }
          btn.disabled = true; btn.value = '推送中...';
          post('push', { id: btn.getAttribute('data-id') }).then(function (json) { show(json.code == 1 ? 'success' : 'error', json.msg); })
            .catch(function (err) { show('error', '请求失败：' + err.message); })
            .then(function () { btn.disabled = false; btn.value = '推送'; });
        });
      })(btns[i]);
    }
  })();
  on('bcp-clearlog', 'click', function () {
    if (!window.confirm('确定清空全部推送日志吗？（不影响已推送的文章，也会清空待推送队列）')) { return; }
    var btn = this; btn.disabled = true;
    post('clearlog', {}).then(function (json) {
      show(json.code == 1 ? 'success' : 'error', json.msg);
      if (json.code == 1) { window.setTimeout(function () { window.location.reload(); }, 800); } else { btn.disabled = false; }
    }).catch(function (err) { show('error', '请求失败：' + err.message); btn.disabled = false; });
  });
  if (AUTO) { window.setTimeout(function () { processLoop(null, '立即处理队列'); }, 600); }
})();
</script>
    <?php
}

/* ---------------- 直接访问本文件：后台页面 ---------------- */

if (!defined('ZBP_PATH')) {
    require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_base.php';
    require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_admin.php';
    $zbp->action = 'root';
    $zbp->Load();
    if (!$zbp->CheckRights('root')) {
        $zbp->ShowError(6);
        die();
    }
    if (!$zbp->CheckPlugin(BCP_ID)) {
        $zbp->ShowError(48);
        die();
    }
    bcp_hooks();
    if (isset($_POST['save_bcp'])) {
        if (!bcp_verify()) {
            $zbp->ShowError(5);
            die();
        }
        bcp_set('push_id', preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) GetVars('push_id', 'POST'))));
        $pk = trim((string) GetVars('push_key', 'POST'));
        if ($pk !== '') {
            bcp_set('push_key', $pk);
        }
        bcp_set('auto_push', bcp_bool(GetVars('auto_push', 'POST')));
        bcp_set('ssl_verify', bcp_bool(GetVars('ssl_verify', 'POST')));
        bcp_set('desc_mode', ((string) GetVars('desc_mode', 'POST') === 'none') ? 'none' : 'auto');
        $cids = array();
        if (isset($_POST['exclude_cats']) && is_array($_POST['exclude_cats'])) {
            foreach ($_POST['exclude_cats'] as $c) {
                $c = (int) $c;
                if ($c > 0) {
                    $cids[] = $c;
                }
            }
        }
        bcp_set('exclude_cats', implode(',', $cids));
        bcp_set('log_keep', max(50, (int) GetVars('log_keep', 'POST')));
        bcp_save_cfg();
        $zbp->SetHint('good', 'BlogsClub 推送设置已保存');
        Redirect(bcp_purl('include.php'));
    }
    bcp_ensure();
    $blogtitle = 'BlogsClub 主动推送';
    $GLOBALS['blogtitle'] = $blogtitle;
    $cfg = bcp_config();
    $stats = bcp_stats();
    $logs = bcp_logs(50);
    $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
    $pageSize = 30;
    $posts = bcp_recent($page, $pageSize);
    $ids = array();
    foreach ($posts as $p) {
        $ids[] = (int) $p['id'];
    }
    $states = bcp_states($ids);
    $tsOff = bcp_ts();
    $queue = (int) $stats['pending'] + (int) $stats['sending'];
    $fails = (int) $stats['error'];
    $ajaxUrl = bcp_aurl();
    $selfUrl = bcp_purl('include.php');
    $token = method_exists($zbp, 'GetCSRFToken') ? $zbp->GetCSRFToken() : '';
    $cats = bcp_cats();
    $excluded = array();
    foreach ($cfg['exclude'] as $c) {
        $excluded[(string) (int) $c] = true;
    }
    $hostName = strtolower((string) parse_url((string) $zbp->host, PHP_URL_HOST));
    $localHost = ($hostName === '' || $hostName === 'localhost' || $hostName === '::1' || preg_match('/^127\./', $hostName) || preg_match('/^10\./', $hostName) || preg_match('/^192\.168\./', $hostName) || preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $hostName));
    require ZBP_PATH . 'zb_system/admin/admin_header.php';
    require ZBP_PATH . 'zb_system/admin/admin_top.php';
    bcp_panel(compact('cfg', 'stats', 'logs', 'page', 'pageSize', 'posts', 'states', 'tsOff', 'queue', 'fails', 'ajaxUrl', 'selfUrl', 'token', 'cats', 'excluded', 'localHost'));
    require ZBP_PATH . 'zb_system/admin/admin_footer.php';
    RunTime();
    exit;
}

RegisterPlugin(BCP_ID, 'ActivePlugin_exyone_blogsclub_push');
}

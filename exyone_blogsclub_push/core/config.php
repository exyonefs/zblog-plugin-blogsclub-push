<?php
/**
 * BlogsClub 主动推送 —— 常量与配置
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

if (!defined('BCP_ID')) {
    define('BCP_ID', 'exyone_blogsclub_push');
}
if (!defined('BCP_VER')) {
    define('BCP_VER', '1.3.0');
}
if (!defined('BCP_API')) {
    define('BCP_API', 'https://www.blogsclub.org/openPush');
}
if (!defined('BCP_AJAX')) {
    define('BCP_AJAX', 'blogsclubpush');
}
if (!defined('BCP_RETRY')) {
    define('BCP_RETRY', 3);
}
if (!defined('BCP_PLUGIN_DIR')) {
    define('BCP_PLUGIN_DIR', dirname(dirname(__FILE__)));
}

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

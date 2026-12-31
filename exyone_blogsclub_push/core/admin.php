<?php
/**
 * BlogsClub 主动推送 —— 后台地址与展示辅助
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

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
    $dir = rtrim(str_replace('\\', '/', BCP_PLUGIN_DIR), '/');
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

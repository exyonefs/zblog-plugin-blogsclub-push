<?php
/**
 * BlogsClub 主动推送 —— 文章读取与文本辅助
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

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

/**
 * 生成推送用文章链接。
 *
 * 链接域名取自 $zbp->host（未固定域名时会跟随当前访问后台的 HTTP_HOST）。
 * BlogsClub 要求 link 域名与凭证绑定的博客域名完全一致，任何不一致的域名
 * （其他域名、备用域名、子域名等）都会被接口拒绝，且与是否为内网/本地地址无关。
 */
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

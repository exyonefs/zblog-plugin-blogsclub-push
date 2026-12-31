<?php
/**
 * BlogsClub 主动推送 —— 钩子注册与发布回调
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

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
    $menus['nav_blogsclub_push'] = MakeLeftMenu('root', 'BlogsClub', bcp_purl('main.php'), 'nav_blogsclub_push', 'aBlogsClubPush', '', 'icon-grid-fill');
}

function bcp_cmd($src)
{
    if ((string) $src === BCP_AJAX) {
        bcp_ajax($src);
    }
}

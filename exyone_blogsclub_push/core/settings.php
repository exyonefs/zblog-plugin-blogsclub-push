<?php
/**
 * BlogsClub 主动推送 —— 后台设置保存处理
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

function bcp_handle_settings_post()
{
    global $zbp;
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
    Redirect(bcp_purl('main.php'));
}

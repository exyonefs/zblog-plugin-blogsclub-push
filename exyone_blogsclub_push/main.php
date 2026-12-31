<?php
/**
 * BlogsClub 主动推送 —— 后台面板入口
 */

require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_base.php';
require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_admin.php';
require_once dirname(__FILE__) . '/core/config.php';
require_once dirname(__FILE__) . '/core/database.php';
require_once dirname(__FILE__) . '/core/post.php';
require_once dirname(__FILE__) . '/core/push.php';
require_once dirname(__FILE__) . '/core/queue.php';
require_once dirname(__FILE__) . '/core/logs.php';
require_once dirname(__FILE__) . '/core/admin.php';
require_once dirname(__FILE__) . '/core/ajax.php';
require_once dirname(__FILE__) . '/core/settings.php';
require_once dirname(__FILE__) . '/core/hooks.php';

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
    bcp_handle_settings_post();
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
$selfUrl = bcp_purl('main.php');
$token = method_exists($zbp, 'GetCSRFToken') ? $zbp->GetCSRFToken() : '';
$cats = bcp_cats();
$excluded = array();
foreach ($cfg['exclude'] as $c) {
    $excluded[(string) (int) $c] = true;
}
$siteHost = isset($zbp->host) ? rtrim((string) $zbp->host, '/') : '';
$autoProcess = (!empty($queue) && !empty($cfg['ready']));

$cssVersion = @filemtime(BCP_PLUGIN_DIR . '/assets/css/panel.css');
$jsVersion = @filemtime(BCP_PLUGIN_DIR . '/assets/js/panel.js');
$cssUrl = bcp_purl('assets/css/panel.css') . '?v=' . ($cssVersion === false ? '1' : $cssVersion);
$jsUrl = bcp_purl('assets/js/panel.js') . '?v=' . ($jsVersion === false ? '1' : $jsVersion);

require ZBP_PATH . 'zb_system/admin/admin_header.php';
require ZBP_PATH . 'zb_system/admin/admin_top.php';
require BCP_PLUGIN_DIR . '/ui/panel.php';
require ZBP_PATH . 'zb_system/admin/admin_footer.php';
RunTime();
exit;

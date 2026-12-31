<?php
/**
 * BlogsClub 主动推送 —— AJAX 请求校验与分发
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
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

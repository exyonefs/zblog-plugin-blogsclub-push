<?php
/**
 * BlogsClub 主动推送 —— 推送队列
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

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

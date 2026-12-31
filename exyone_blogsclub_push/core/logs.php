<?php
/**
 * BlogsClub 主动推送 —— 推送日志与统计
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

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

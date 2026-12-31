<?php
/**
 * BlogsClub 主动推送 —— 数据表检测、建表与查询封装
 *
 * 推送日志表按需创建：所有查询前都会调用 bcp_ensure() 检测表是否存在，
 * 不存在则按当前数据库类型（SQLite / PostgreSQL / MySQL）建表并补齐字段。
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

function bcp_table()
{
    global $zbp;
    return (isset($zbp) && isset($zbp->db->dbpre) ? (string) $zbp->db->dbpre : '') . 'blogsclub_push_logs';
}

/**
 * 检测推送日志表是否存在。
 */
function bcp_table_exists()
{
    global $zbp;
    if (!isset($zbp) || !isset($zbp->db)) {
        return false;
    }
    if (method_exists($zbp->db, 'ExistTable')) {
        return (bool) $zbp->db->ExistTable(bcp_table());
    }
    try {
        $r = $zbp->db->Query($zbp->db->sql->Select(bcp_table(), array('id'), null, array(1)));
        return is_array($r);
    } catch (Exception $e) {
        return false;
    }
}

function bcp_ensure()
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        if (!bcp_table_exists()) {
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

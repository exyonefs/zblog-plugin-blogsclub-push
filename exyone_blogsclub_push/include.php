<?php
/**
 * BlogsClub 主动推送 for Z-BlogPHP —— 插件注册入口
 *
 * 多文件架构：
 * - include.php            插件注册与生命周期（本文件）
 * - main.php               后台面板入口
 * - ui/panel.php           后台面板模板
 * - core/config.php        常量、配置读写与时间偏差
 * - core/database.php      数据表检测、建表与查询封装
 * - core/post.php          文章读取、链接生成与文本辅助
 * - core/push.php          推送接口、签名与 HTTP 请求
 * - core/queue.php         推送队列、重试与存量补推
 * - core/logs.php          推送日志与统计
 * - core/admin.php         后台地址与展示辅助
 * - core/ajax.php          AJAX 请求校验与分发
 * - core/settings.php      后台设置保存处理
 * - core/hooks.php         钩子注册与发布回调
 * - assets/                后台面板样式与脚本
 */

if (!defined('ZBP_PATH')) {
    require_once dirname(__FILE__) . '/main.php';
    exit;
}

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

RegisterPlugin(BCP_ID, 'ActivePlugin_exyone_blogsclub_push');

function ActivePlugin_exyone_blogsclub_push()
{
    bcp_hooks();
}

function InstallPlugin_exyone_blogsclub_push()
{
    bcp_init_cfg();
    bcp_create_table();
}

function UninstallPlugin_exyone_blogsclub_push()
{
    // 停用插件时保留配置与日志，避免仅停用就丢失数据。
}

function UpdatePlugin_exyone_blogsclub_push()
{
    bcp_init_cfg();
    bcp_create_table();
}

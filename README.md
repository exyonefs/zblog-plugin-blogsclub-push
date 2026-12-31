# BlogsClub 主动推送（Z-BlogPHP 插件）

通过 BlogsClub 开放推送接口主动提交文章，无需等待 BlogsClub 抓取。插件采用**多文件分层架构**：`include.php` 负责插件注册与生命周期，`main.php` 为后台面板入口，业务逻辑按职责拆分在 `core/`，面板模板与静态资源位于 `ui/` 和 `assets/`。

- 插件 ID：`exyone_blogsclub_push`
- 接口地址：`POST https://www.blogsclub.org/openPush`
- 鉴权方式：`BC-PUSH-V2`（HMAC-SHA256 签名，PushKey 仅在本地参与签名，不随请求发送）

## 功能

- 发布文章后自动加入推送队列，页面响应输出后异步推送（不拖慢保存）
- 后台手动推送单篇文章
- 一键补推历史已发布但未推送成功的文章（每次最多 50 篇，自动连续处理）
- 失败自动重试（最多 3 次），推送额度耗尽时自动暂停队列
- 推送日志（最近 50 条），自动清理旧日志（可配置保留条数）
- 自动校准本机与 BlogsClub 服务器时间差（签名时间戳）
- 支持按分类排除不推送的文章
- 支持关闭摘要推送、关闭 HTTPS 证书校验

## 安装

1. 将整个插件目录放入 Z-BlogPHP 的 `zb_users/plugin/` 下，并确保目录名为 **`exyone_blogsclub_push`**（Z-BlogPHP 要求目录名与 `plugin.xml` 中的 `<id>` 一致）。
2. 登录后台，在「插件管理」中启用「BlogsClub 主动推送」。
3. 后台左侧菜单会出现「BlogsClub」入口，进入面板后在「插件设置」中填写 PushID 与 PushKey 并保存。

> 凭证获取：BlogsClub 个人中心 - 内容管理 - 文章列表 - 主动推送。

## 重要：站点域名要求

**BlogsClub 要求推送参数 `link` 的域名与凭证绑定的博客域名完全一致。**

插件使用 Z-BlogPHP 的 `$zbp->host` 生成文章链接。Z-BlogPHP 默认按当前访问后台的 `HTTP_HOST` 动态识别站点地址，因此：

- **只要链接域名与凭证绑定的博客域名不一致，推送就会被接口拒绝且不扣额度**，包括其他域名、备用域名、二级域名、`www` 前缀差异等。
- 推送链接会使用当前访问后台的域名；用哪个域名访问后台，推送就带哪个域名的链接。

解决方法：

- 在 Z-BlogPHP 后台启用固定域名（设置 `ZC_BLOG_HOST`）为与 BlogsClub 凭证一致的认证域名；
- 或直接使用该认证域名访问后台后再推送。

后台面板会始终提示当前站点地址与该域名要求。

## 设置项

| 设置 | 说明 |
| --- | --- |
| PushID | 必填，BlogsClub 凭证 ID |
| PushKey | 必填，仅保存在数据库并用于本地 HMAC 签名 |
| 发布文章后自动推送 | 开启后发布文章自动入队异步推送 |
| HTTPS 证书校验 | 默认开启；服务器 CA 证书缺失时可临时关闭排查 |
| 摘要推送方式 | 推送正文前 200 字摘要，或不推送摘要 |
| 排除分类 | 勾选分类下的文章不推送（自动与手动都不推） |
| 日志保留条数 | 超出后自动清理最旧日志（最小 50 条） |

## 目录结构

```text
zblog-plugin-blogsclub-push/
├── include.php             插件注册入口与生命周期
├── main.php                后台面板入口
├── plugin.xml              插件元数据（<path> 指向 main.php，<include> 指向 include.php）
├── ui/
│   └── panel.php           后台面板模板
├── core/
│   ├── config.php          常量、配置读写与时间偏差
│   ├── database.php        数据表检测、建表与查询封装
│   ├── post.php            文章读取、链接生成与文本辅助
│   ├── push.php            推送接口、签名与 HTTP 请求
│   ├── queue.php           推送队列、重试与存量补推
│   ├── logs.php            推送日志与统计
│   ├── admin.php           后台地址与展示辅助
│   ├── ajax.php            AJAX 请求校验与分发
│   ├── settings.php        后台设置保存处理
│   └── hooks.php           钩子注册与发布回调
├── assets/
│   ├── css/panel.css       后台面板样式
│   └── js/panel.js         后台面板脚本
├── logo.png                插件图标
└── README.md
```

## 排错

推送日志的「说明」列会显示 BlogsClub 返回的失败原因（包含接口 `details[].reason`）：

- **失败且剩余额度不变**：多为 `link` 域名不匹配、标题/摘要超限等参数问题，按日志原因修正；
- **HTTP 401 / 签名失败**：核对 PushID、PushKey，插件会自动校准时间差后重试一次；
- **HTTP 403**：凭证被停用、来源 IP 不在白名单或博客未通过审核；
- **HTTP 429**：每日额度用完或凭证临时锁定，等待后再试；
- **网络请求失败**：检查服务器 DNS、网络、curl 扩展及 SSL 证书。

## 版本记录

- **1.3.0**：拆分为多文件分层架构（`include.php` / `main.php` / `core/` / `ui/` / `assets/`），数据库检测与建表逻辑独立到 `core/database.php`；修正域名要求提示文案，面板始终展示当前站点地址与域名一致性要求。
- **1.2.0**：重写为紧凑单文件架构；修复 JS 保留字导致按钮无响应；修复推送链接生成；修复摘要超长；日志展示接口失败明细；模块改为 Z-BlogPHP 原生 AJAX 通道（`Filter_Plugin_Cmd_Ajax`）。
- **1.0.x**：初版移植。

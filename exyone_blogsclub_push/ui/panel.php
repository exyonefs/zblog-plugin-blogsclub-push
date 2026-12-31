<?php
/**
 * BlogsClub 主动推送 —— 后台面板模板
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}
?>
<link rel="stylesheet" type="text/css" href="<?php echo bcp_esc($cssUrl); ?>" />
<div id="divMain">
  <div class="divHeader">BlogsClub 主动推送
    <span style="font-size:12px;font-weight:normal;color:#999;">v<?php echo bcp_esc(BCP_VER); ?></span>
  </div>
  <div class="SubMenu">
    <a href="#bcp-panel"><span class="m-left m-now">推送面板</span></a>
    <a href="#bcp-settings"><span class="m-left">插件设置</span></a>
  </div>
  <div id="divMain2">
    <div id="bcp-message" class="message" style="display:none;white-space:pre-line;"></div>
    <?php if (!$cfg['ready']): ?>
    <p class="bcp-alert">还未配置推送凭证：请先在 BlogsClub 个人中心 - 内容管理 - 文章列表 - 主动推送 中创建凭证，然后到下方<a href="#bcp-settings">插件设置</a>里填写。配置完成前无法推送。</p>
    <?php endif; ?>
    <?php if ($siteHost !== ''): ?>
    <div class="bcp-notice bcp-domain-note" id="bcp-domain-note">
      <button type="button" class="bcp-notice-close" id="bcp-domain-note-close" title="关闭提示" aria-label="关闭提示">&times;</button>
      <strong>推送提示：</strong>当前站点地址为 <code><?php echo bcp_esc($siteHost); ?></code>，推送时文章的 <code>link</code> 会用该地址生成。BlogsClub 要求 <code>link</code> 的域名与凭证绑定的博客域名<strong>完全一致</strong>，只要域名不一致（其他域名、备用域名、子域名、<code>www</code> 前缀差异等）都会被接口拒绝且不扣额度。若站点存在多个域名，请把 Z-BlogPHP 固定域名（<code>ZC_BLOG_HOST</code>）设为与凭证一致的认证域名，并用该域名访问后台后再推送。
    </div>
    <?php else: ?>
    <div class="bcp-notice bcp-domain-note" id="bcp-domain-note">
      <button type="button" class="bcp-notice-close" id="bcp-domain-note-close" title="关闭提示" aria-label="关闭提示">&times;</button>
      <strong>推送提示：</strong>当前站点地址为空，推送链接无法正确生成。BlogsClub 要求推送参数 <code>link</code> 的域名与凭证绑定的博客域名<strong>完全一致</strong>，任何不一致都会被拒绝且不扣额度；请先把 Z-BlogPHP 固定域名（<code>ZC_BLOG_HOST</code>）设为凭证绑定的博客域名。
    </div>
    <?php endif; ?>
    <?php if ($queue > 0): ?>
    <p class="bcp-notice">当前有 <?php echo (int) $queue; ?> 篇文章在推送队列中，打开本面板时会自动连续推送直至处理完成，也可以点击下方「立即处理队列」。</p>
    <?php endif; ?>
    <?php if ($fails > 0): ?>
    <p class="bcp-alert">有 <?php echo (int) $fails; ?> 条失败记录（失败会自动重试最多 <?php echo (int) BCP_RETRY; ?> 次），可在下方推送日志中查看失败原因。</p>
    <?php endif; ?>
    <a id="bcp-panel"></a>
    <div class="bcp-cards">
      <div class="bcp-card"><div class="bcp-card-label">推送凭证</div><div class="bcp-card-value"><?php echo $cfg['ready'] ? '<span class="bcp-ok">已配置</span>' : '<span class="bcp-err">未配置</span>'; ?></div><div class="bcp-card-sub">PushID：<?php echo $cfg['id'] !== '' ? bcp_esc($cfg['id']) : '<span style="color:#bbb;">—</span>'; ?></div></div>
      <div class="bcp-card"><div class="bcp-card-label">自动推送</div><div class="bcp-card-value"><?php echo $cfg['auto'] ? '<span class="bcp-ok">已开启</span>' : '<span class="bcp-err">已关闭</span>'; ?></div><div class="bcp-card-sub">发布文章后入队，响应输出后推送</div></div>
      <div class="bcp-card"><div class="bcp-card-label">推送成功</div><div class="bcp-card-value bcp-ok"><?php echo (int) $stats['success']; ?> 次</div><div class="bcp-card-sub">跳过 <?php echo (int) $stats['skip']; ?> 次（重复/不符合条件）</div></div>
      <div class="bcp-card"><div class="bcp-card-label">待推送队列</div><div class="bcp-card-value <?php echo $queue > 0 ? 'bcp-warn' : ''; ?>"><?php echo (int) $queue; ?> 篇</div><div class="bcp-card-sub">失败 <?php echo (int) $stats['error']; ?> 条（自动重试 ≤<?php echo (int) BCP_RETRY; ?> 次）</div></div>
      <div class="bcp-card"><div class="bcp-card-label">时间偏差校准</div><div class="bcp-card-value"><?php if (abs($tsOff) > 5): ?><span class="bcp-warn"><?php echo $tsOff > 0 ? '+' : ''; echo (int) $tsOff; ?> 秒</span><?php else: ?><span class="bcp-ok">正常</span><?php endif; ?></div><div class="bcp-card-sub">签名时间戳已按 BlogsClub 服务器自动校准</div></div>
    </div>
    <fieldset style="margin:10px 0 15px;padding:12px 15px;border:1px solid #ddd;">
      <legend style="font-weight:bold;">推送操作</legend>
      <div class="bcp-toolbar-btns">
        <input type="button" class="button" id="bcp-test" value="测试通信" />
        <input type="button" class="button" id="bcp-process" value="立即处理队列" />
        <input type="button" class="button" id="bcp-enqueueall" value="补推存量文章" />
      </div>
      <p class="note" style="margin:8px 0 0;">「测试通信」验证 PushID / PushKey、HMAC 签名与时间同步是否正常（不消耗额度）；「补推存量文章」把历史已发布但未推送过的文章加入队列（每次最多 50 篇），自动连续推送直至完成，无需多次点击。</p>
    </fieldset>
    <h3>手动推送（已发布文章，第 <?php echo (int) $page; ?> 页）</h3>
    <table class="tableFull tableBorder">
      <thead><tr><th style="width:45%;">文章标题</th><th style="width:17%;">发布时间</th><th style="width:20%;">最近推送</th><th style="width:18%;">操作</th></tr></thead>
      <tbody>
      <?php if (empty($posts)): ?>
        <tr><td colspan="4" style="color:#999;"><?php echo $page > 1 ? '没有更多文章了' : '暂无已发布文章'; ?></td></tr>
      <?php else: foreach ($posts as $p):
        $pid = (int) $p['id'];
        $locked = !empty($p['locked']);
        $last = isset($states[$pid]) ? $states[$pid] : null;
      ?>
        <tr>
          <td><a href="<?php echo bcp_esc($zbp->host . 'zb_system/cmd.php?act=ArticleEdt&amp;id=' . $pid); ?>" target="_blank"><?php echo bcp_esc($p['title']); ?></a><?php if ($locked): ?> <span style="color:#e67e22;font-size:12px;">（密码保护，不推送）</span><?php endif; ?></td>
          <td><?php echo bcp_esc(date('Y-m-d H:i', (int) $p['created'])); ?></td>
          <td><?php if ($last): ?><span class="bcp-badge bcp-badge-<?php echo bcp_esc($last['status']); ?>"><?php echo bcp_esc(bcp_status($last['status'])); ?></span> <span style="font-size:11px;color:#aaa;"><?php echo bcp_esc(date('m-d H:i', (int) $last['created'])); ?></span><?php else: ?><span style="color:#bbb;">未推送过</span><?php endif; ?></td>
          <td><?php if ($locked): ?><input type="button" class="button" value="推送" disabled="disabled" /><?php else: ?><input type="button" class="button bcp-push" value="推送" data-id="<?php echo $pid; ?>" /><?php endif; ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
    <?php if ($page > 1 || count($posts) >= $pageSize): ?>
    <p style="margin:8px 0 0;">
      <?php if ($page > 1): ?><a class="button" href="<?php echo bcp_esc($selfUrl . '?page=' . ($page - 1)); ?>">上一页</a><?php endif; ?>
      <?php if (count($posts) >= $pageSize): ?><a class="button" href="<?php echo bcp_esc($selfUrl . '?page=' . ($page + 1)); ?>">下一页</a><?php endif; ?>
    </p>
    <?php endif; ?>
    <p class="note" style="font-size:12px;margin:6px 0 0;">提示：重复推送是安全的 —— BlogsClub 按链接自动去重，重复推送不会消耗每日额度；已推送成功的文章编辑后不会自动重推，需要同步时可点「推送」。</p>
    <h3 style="margin-top:25px;">推送日志（最近 50 条）<input type="button" class="button" id="bcp-clearlog" value="清空日志" style="margin-left:10px;" /></h3>
    <table class="tableFull tableBorder">
      <thead><tr><th style="width:15%;">时间</th><th style="width:8%;">来源</th><th style="width:27%;">文章</th><th style="width:8%;">结果</th><th style="width:32%;">说明</th><th style="width:10%;">剩余额度</th></tr></thead>
      <tbody>
      <?php if (empty($logs)): ?>
        <tr><td colspan="6" style="color:#999;">暂无推送记录（发布文章、补推存量或手动推送后，这里会显示逐条结果与失败原因）</td></tr>
      <?php else: foreach ($logs as $lg):
        $fm = array('auto' => '自动', 'queue' => '队列', 'retry' => '重试', 'manual' => '手动', 'batch' => '补推');
        $fk = isset($fm[(string) $lg['push_from']]) ? $fm[(string) $lg['push_from']] : $lg['push_from'];
      ?>
        <tr>
          <td><?php echo bcp_esc(date('Y-m-d H:i:s', (int) $lg['created'])); ?></td>
          <td><?php echo bcp_esc($fk); ?></td>
          <td><?php if ((string) $lg['link'] !== ''): ?><a href="<?php echo bcp_esc($lg['link']); ?>" target="_blank" rel="noopener"><?php echo bcp_esc((string) $lg['title'] !== '' ? $lg['title'] : ('id=' . (int) $lg['cid'])); ?></a><?php else: ?><?php echo bcp_esc((string) $lg['title'] !== '' ? $lg['title'] : ('id=' . (int) $lg['cid'])); ?><?php endif; ?></td>
          <td><span class="bcp-badge bcp-badge-<?php echo bcp_esc($lg['status']); ?>"><?php echo bcp_esc(bcp_status($lg['status'])); ?></span><?php if ((string) $lg['status'] === 'error' && (int) $lg['retry'] > 0): ?> <span style="font-size:11px;color:#aaa;">(已重试<?php echo (int) $lg['retry']; ?>次)</span><?php endif; ?></td>
          <td style="word-break:break-all;"><?php echo bcp_esc($lg['msg']); ?></td>
          <td><?php echo (int) $lg['remaining'] >= 0 ? (int) $lg['remaining'] . ' 篇' : '—'; ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
    <a id="bcp-settings"></a>
    <h3 style="margin-top:30px;">插件设置</h3>
    <form method="post" action="<?php echo bcp_esc($selfUrl); ?>#bcp-settings">
      <input type="hidden" name="csrfToken" value="<?php echo bcp_esc($token); ?>" />
      <table class="tableFull tableBorder">
        <tr><th style="width:20%;text-align:left;">PushID</th><td><input type="text" name="push_id" value="<?php echo bcp_esc($cfg['id']); ?>" size="50" /><br /><small>必填。在 BlogsClub 个人中心 - 内容管理 - 文章列表 - 主动推送 中创建凭证后获得，形如 BC2611K7M2XQ9RN4AP。</small></td></tr>
        <tr><th style="text-align:left;">PushKey</th><td><input type="password" name="push_key" value="" size="50" placeholder="<?php echo $cfg['key'] !== '' ? '已配置，留空表示不修改' : ''; ?>" /><br /><small>必填。仅保存在你博客数据库并用于本地计算签名，不会随任何请求发送出去。</small></td></tr>
        <tr><th style="text-align:left;">发布文章后自动推送</th><td><label><input type="radio" name="auto_push" value="1"<?php echo $cfg['auto'] ? ' checked="checked"' : ''; ?> /> 开启（推荐）</label> &nbsp;&nbsp; <label><input type="radio" name="auto_push" value="0"<?php echo !$cfg['auto'] ? ' checked="checked"' : ''; ?> /> 关闭</label><br /><small>发布动作只做本地推送队列，推送在页面响应输出后进行。关闭后仍可在上方面板手动推送。</small></td></tr>
        <tr><th style="text-align:left;">HTTPS 证书校验</th><td><label><input type="radio" name="ssl_verify" value="1"<?php echo $cfg['ssl'] ? ' checked="checked"' : ''; ?> /> 校验（推荐）</label> &nbsp;&nbsp; <label><input type="radio" name="ssl_verify" value="0"<?php echo !$cfg['ssl'] ? ' checked="checked"' : ''; ?> /> 关闭校验</label><br /><small>若服务器 CA 根证书缺失导致推送失败（日志提示证书错误），可暂时关闭，但建议尽快更新 CA 证书。</small></td></tr>
        <tr><th style="text-align:left;">摘要推送方式</th><td><label><input type="radio" name="desc_mode" value="auto"<?php echo $cfg['desc'] === 'auto' ? ' checked="checked"' : ''; ?> /> 推送摘要（正文前 200 字）</label> &nbsp;&nbsp; <label><input type="radio" name="desc_mode" value="none"<?php echo $cfg['desc'] === 'none' ? ' checked="checked"' : ''; ?> /> 不推送摘要</label><br /><small>摘要仅用于 BlogsClub 文章列表展示，BlogsClub 会自动清洗，不会执行任何 HTML。</small></td></tr>
        <tr><th style="text-align:left;">排除分类</th><td>
          <?php if (empty($cats)): ?><span style="color:#999;">当前博客没有分类，无需配置。</span><?php else: foreach ($cats as $cat): ?><label style="display:inline-block;margin-right:15px;"><input type="checkbox" name="exclude_cats[]" value="<?php echo (int) $cat['cate_ID']; ?>"<?php echo isset($excluded[(string) (int) $cat['cate_ID']]) ? ' checked="checked"' : ''; ?> /> <?php echo bcp_esc($cat['cate_Name']); ?></label><?php endforeach; endif; ?>
          <br /><small>勾选的分类下的文章不会被推送（自动与手动都不会）。</small>
        </td></tr>
        <tr><th style="text-align:left;">日志保留条数</th><td><input type="number" name="log_keep" value="<?php echo (int) $cfg['keep']; ?>" min="50" /><br /><small>推送日志超出数量后自动清理最旧的记录（最小 50 条）。</small></td></tr>
        <tr><td colspan="2"><input type="submit" name="save_bcp" class="button" value="保存设置" /></td></tr>
      </table>
    </form>
  </div>
</div>
<script type="text/javascript">
window.BCP_PANEL_CONFIG = <?php echo json_encode(array('act' => $ajaxUrl, 'token' => $token, 'auto' => (bool) $autoProcess), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script type="text/javascript" src="<?php echo bcp_esc($jsUrl); ?>"></script>

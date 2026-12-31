(function () {
  'use strict';
  var CONFIG = window.BCP_PANEL_CONFIG || {};
  var ACT = CONFIG.act || '';
  var TOKEN = CONFIG.token || '';
  var AUTO = CONFIG.auto === true;
  if (!TOKEN) { var m = document.querySelector('meta[name="csrfToken"]'); if (m) { TOKEN = m.getAttribute('content') || ''; } }
  function el(id) { return document.getElementById(id); }
  (function () {
    var note = el('bcp-domain-note');
    if (!note) { return; }
    var KEY = 'bcp_domain_note_dismissed';
    var dismissed = false;
    try { dismissed = window.localStorage.getItem(KEY) === '1'; } catch (e) {}
    if (dismissed) { note.style.display = 'none'; return; }
    var close = el('bcp-domain-note-close');
    if (!close) { return; }
    close.addEventListener('click', function () {
      note.style.display = 'none';
      try { window.localStorage.setItem(KEY, '1'); } catch (e) {}
    });
  })();
  function show(type, msg) {
    var box = el('bcp-message');
    if (!box) { window.alert(String(msg)); return; }
    box.style.display = 'block';
    box.style.whiteSpace = 'pre-line';
    box.style.color = type === 'error' ? '#dc3545' : (type === 'success' ? '#1e9e5a' : '#333');
    box.textContent = String(msg);
    window.scrollTo(0, 0);
  }
  function post(action, data) {
    return new Promise(function (resolve, reject) {
      var payload = { csrfToken: TOKEN };
      payload['do'] = action;
      if (data) { for (var k in data) { if (Object.prototype.hasOwnProperty.call(data, k)) { payload[k] = data[k]; } } }
      var body = [];
      for (var key in payload) { if (Object.prototype.hasOwnProperty.call(payload, key)) { body.push(encodeURIComponent(key) + '=' + encodeURIComponent(payload[key])); } }
      var xhr = new XMLHttpRequest();
      xhr.open('POST', ACT, true);
      xhr.withCredentials = true;
      xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) { return; }
        var text = xhr.responseText || '', json;
        try { json = JSON.parse(text); }
        catch (e) { reject(new Error('接口返回非 JSON（HTTP ' + xhr.status + '）：' + text.slice(0, 160))); return; }
        resolve(json);
      };
      xhr.onerror = function () { reject(new Error('网络错误')); };
      xhr.send(body.join('&'));
    });
  }
  function on(id, evt, fn) { var n = el(id); if (n) { n.addEventListener(evt, fn); } }
  var loop = 0;
  function processLoop(btn, label) {
    var my = ++loop, agg = { done: 0, success: 0, skip: 0, error: 0 }, idle = 0;
    function text(d) {
      var t = '已处理 ' + agg.done + ' 篇（成功 ' + agg.success + ' / 跳过 ' + agg.skip + ' / 失败 ' + agg.error + '）';
      if (d && typeof d.remaining === 'number') { t += '，队列剩余 ' + d.remaining + ' 篇'; }
      return t;
    }
    function finish(type, msg, delay) {
      show(type, msg);
      if (btn) { btn.disabled = false; btn.value = label; }
      window.setTimeout(function () { window.location.reload(); }, delay || 1800);
    }
    function round() {
      if (my !== loop) { return; }
      post('process', {}).then(function (json) {
        if (my !== loop) { return; }
        var d = (json && json.data) ? json.data : {};
        agg.done += d.done || 0; agg.success += d.success || 0; agg.skip += d.skip || 0; agg.error += d.error || 0;
        if (d.note) { finish(json.code == 1 ? 'success' : 'error', text(d) + '\n' + d.note, 2500); return; }
        if (d.remaining === 0) { finish('success', text(d) + '\n队列已全部处理完成。', 1500); return; }
        if ((d.done || 0) > 0) { idle = 0; show('notice', text(d) + '，继续处理中…'); window.setTimeout(round, 300); }
        else if (idle < 3) { idle++; show('notice', text(d) + '，等待后台推送结果…'); window.setTimeout(round, 1500); }
        else { finish(json.code == 1 ? 'success' : 'error', text(d) + '\n队列仍有剩余，稍后打开本面板或发布文章时会自动继续，也可再点「' + label + '」。', 2500); }
      }).catch(function (err) {
        show('error', '请求失败：' + err.message + '，已暂停。可再次点击「' + label + '」继续。');
        if (btn) { btn.disabled = false; btn.value = label; }
      });
    }
    round();
  }
  on('bcp-test', 'click', function () {
    var btn = this; btn.disabled = true; btn.value = '测试中...';
    post('test', {}).then(function (json) {
      show(json.code == 1 ? 'success' : 'error', json.msg);
      if (json.code == 1) { window.setTimeout(function () { window.location.reload(); }, 2500); }
    }).catch(function (err) { show('error', '请求失败：' + err.message); })
      .then(function () { btn.disabled = false; btn.value = '测试通信'; });
  });
  on('bcp-process', 'click', function () { var b = this; b.disabled = true; b.value = '处理中...'; processLoop(b, '立即处理队列'); });
  on('bcp-enqueueall', 'click', function () {
    if (!window.confirm('把历史已发布、未推送成功的文章加入推送队列（每次最多 50 篇），并自动连续推送直至完成？')) { return; }
    var btn = this; btn.disabled = true; btn.value = '入队中...';
    post('enqueueall', {}).then(function (json) {
      if (json.code == 1 && json.data && json.data.remaining > 0) { show('notice', json.msg); btn.value = '自动推送中...'; processLoop(btn, '补推存量文章'); }
      else { show(json.code == 1 ? 'success' : 'error', json.msg); btn.disabled = false; btn.value = '补推存量文章'; window.setTimeout(function () { window.location.reload(); }, 1800); }
    }).catch(function (err) { show('error', '请求失败：' + err.message); btn.disabled = false; btn.value = '补推存量文章'; });
  });
  (function () {
    var btns = document.querySelectorAll('.bcp-push');
    for (var i = 0; i < btns.length; i++) {
      (function (btn) {
        btn.addEventListener('click', function () {
          if (btn.disabled) { return; }
          btn.disabled = true; btn.value = '推送中...';
          post('push', { id: btn.getAttribute('data-id') }).then(function (json) { show(json.code == 1 ? 'success' : 'error', json.msg); })
            .catch(function (err) { show('error', '请求失败：' + err.message); })
            .then(function () { btn.disabled = false; btn.value = '推送'; });
        });
      })(btns[i]);
    }
  })();
  on('bcp-clearlog', 'click', function () {
    if (!window.confirm('确定清空全部推送日志吗？（不影响已推送的文章，也会清空待推送队列）')) { return; }
    var btn = this; btn.disabled = true;
    post('clearlog', {}).then(function (json) {
      show(json.code == 1 ? 'success' : 'error', json.msg);
      if (json.code == 1) { window.setTimeout(function () { window.location.reload(); }, 800); } else { btn.disabled = false; }
    }).catch(function (err) { show('error', '请求失败：' + err.message); btn.disabled = false; });
  });
  if (AUTO) { window.setTimeout(function () { processLoop(null, '立即处理队列'); }, 600); }
})();

/* 千墨 · 前端公共脚本 */
(function () {
  var root = document.documentElement;

  /* ---- 主题 ---- */
  function current() {
    return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  }
  function apply(mode) {
    root.setAttribute('data-theme', mode);
    try { localStorage.setItem('qm-theme', mode); } catch (e) {}
  }
  var btn = document.getElementById('themeToggle');
  if (btn) {
    btn.addEventListener('click', function () {
      apply(current() === 'dark' ? 'light' : 'dark');
    });
  }
  // 首次访问且没存过，跟随系统变化
  if (!localStorage.getItem('qm-theme') && window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
      root.setAttribute('data-theme', e.matches ? 'dark' : 'light');
    });
  }

  /* ---- toast ---- */
  var toastEl = document.getElementById('toast');
  var toastTimer = null;
  function toast(msg) {
    if (!toastEl) { return; }
    toastEl.textContent = msg;
    toastEl.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toastEl.classList.remove('show'); }, 1800);
  }

  /* ---- 复制 ---- */
  function copy(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy') ? resolve() : reject(); }
      catch (e) { reject(e); }
      finally { document.body.removeChild(ta); }
    });
  }

  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-copy]');
    if (!el) { return; }
    e.preventDefault();
    copy(el.getAttribute('data-copy'))
      .then(function () { toast('已复制'); })
      .catch(function () { toast('复制失败，请长按选择'); });
  });

  /* ---- 收藏（第二期用，先留着） ---- */
  function fav(id, btnEl) {
    fetch('api.php?act=fav&id=' + encodeURIComponent(id), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.need_login) { location.href = 'auth.php?act=login'; return; }
        if (d.error) { toast(d.error); return; }
        btnEl.classList.toggle('on', !!d.on);
        toast(d.on ? '已收藏' : '已取消收藏');
      })
      .catch(function () { toast('操作失败'); });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-fav]');
    if (b) { e.preventDefault(); fav(b.getAttribute('data-fav'), b); }
  });

  window.QM = { toast: toast, copy: copy };
})();

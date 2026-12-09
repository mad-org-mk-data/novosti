// Потврда пред бришење и копирање на врската за покана.
document.querySelectorAll('form.confirm').forEach(function (f) {
  f.addEventListener('submit', function (e) {
    if (!window.confirm(f.getAttribute('data-confirm') || 'Сигурно?')) e.preventDefault();
  });
});
document.querySelectorAll('.copy-in').forEach(function (i) {
  i.addEventListener('focus', function () { i.select(); });
});
document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
  sel.addEventListener('change', function () {
    var f = sel.form, b = document.createElement('input');
    b.type = 'hidden'; b.name = 'act'; b.value = sel.getAttribute('data-autosubmit');
    f.appendChild(b); f.submit();
  });
});

// Потврда пред бришење и копирање на врската за покана.
document.querySelectorAll('form.confirm').forEach(function (f) {
  f.addEventListener('submit', function (e) {
    if (!window.confirm(f.getAttribute('data-confirm') || 'Сигурно?')) e.preventDefault();
  });
});
document.querySelectorAll('.copy-in').forEach(function (i) {
  i.addEventListener('focus', function () { i.select(); });
});

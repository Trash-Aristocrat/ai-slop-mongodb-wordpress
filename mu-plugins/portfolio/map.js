document.addEventListener('click', event => {
  const button = event.target.closest('.map-load');
  if (!button) return;
  const shell = button.closest('[data-map-src]');
  const source = new URL(shell.dataset.mapSrc);
  if (source.origin !== 'https://yandex.ru' || source.pathname !== '/map-widget/v1/') return;
  const frame = document.createElement('iframe');
  frame.src = source.href;
  frame.title = 'Интерактивная карта: демонстрационная точка';
  frame.loading = 'lazy';
  frame.referrerPolicy = 'strict-origin-when-cross-origin';
  frame.allowFullscreen = true;
  shell.classList.add('is-loaded');
  shell.replaceChildren(frame);
  frame.focus();
});

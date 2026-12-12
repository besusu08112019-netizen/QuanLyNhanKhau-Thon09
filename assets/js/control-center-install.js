(() => {
  const scope = '/control-center/';
  if (!window.isSecureContext || !('serviceWorker' in navigator)) return;

  const buttons = document.querySelectorAll('[data-cc-install]');
  const help = document.querySelectorAll('[data-cc-install-help]');
  const standalone = window.matchMedia('(display-mode: standalone)');
  let installPrompt;
  let installed = standalone.matches || navigator.standalone === true;

  function updateButtons() {
    buttons.forEach(button => { button.hidden = installed; });
    if (installed) help.forEach(message => { message.hidden = true; });
  }

  window.addEventListener('beforeinstallprompt', event => {
    event.preventDefault();
    installPrompt = event;
    updateButtons();
  });
  window.addEventListener('appinstalled', () => {
    installed = true;
    installPrompt = null;
    updateButtons();
  });

  async function install() {
    if (installPrompt) {
      const prompt = installPrompt;
      installPrompt = null;
      try {
        const choice = await prompt.prompt();
        installed = choice?.outcome === 'accepted' || installed;
        updateButtons();
        return;
      } catch {
        // The browser menu remains available when the native prompt expires.
      }
    }
    if (!location.pathname.startsWith(scope)) {
      location.assign(scope + '?install=1');
      return;
    }
    const ios = /iPhone|iPad|iPod/i.test(navigator.userAgent) ||
      (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const instructions = ios
      ? 'Trong Safari, chọn Chia sẻ, rồi chọn Thêm vào MH chính.'
      : 'Mở menu trình duyệt và chọn Cài đặt ứng dụng hoặc Thêm vào màn hình chính. Trên Safari cho máy Mac, chọn Tệp rồi chọn Thêm vào Dock.';
    help.forEach(message => {
      message.textContent = instructions;
      message.hidden = false;
    });
  }

  buttons.forEach(button => button.addEventListener('click', install));
  updateButtons();
  navigator.serviceWorker.register(scope + 'service-worker.js', { scope, updateViaCache: 'none' })
    .catch(error => console.warn('Control Center PWA:', error.message));
  if (!installed && location.pathname.startsWith(scope) && new URLSearchParams(location.search).has('install')) {
    install();
  }
})();

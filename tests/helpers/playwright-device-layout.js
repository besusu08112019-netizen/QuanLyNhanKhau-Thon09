const installed = new WeakSet();

async function useDeviceLayout(page, mode) {
  if (!installed.has(page)) {
    await page.addInitScript(initial => {
      const selected = sessionStorage.getItem('qa.deviceLayout') || initial;
      const touch = selected !== 'desktop';
      window.TenantRuntime = { ...window.TenantRuntime, device: {
        deviceMode: selected, isMobile: selected === 'mobile', isTablet: selected === 'tablet',
        isDesktop: !touch, touchPrimary: touch, coarsePointer: touch, hoverNone: touch
      } };
    }, mode);
    installed.add(page);
  }
  if (/^https?:/.test(page.url())) {
    await page.evaluate(selected => sessionStorage.setItem('qa.deviceLayout', selected), mode);
  }
}

module.exports = { useDeviceLayout };

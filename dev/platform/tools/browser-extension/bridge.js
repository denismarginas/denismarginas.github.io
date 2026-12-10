if (!window.__dmCaptureBridge) {
  window.__dmCaptureBridge = true;
  document.documentElement.dataset.dmCapture = chrome.runtime.getManifest().version;
  window.dispatchEvent(new CustomEvent('dm-capture-ready'));

  window.addEventListener('message', (event) => {
  if (event.source !== window || !event.data || event.data.dmCapture !== 'request') return;
  const { id, payload } = event.data;
  chrome.runtime.sendMessage(payload, (response) => {
    const error = chrome.runtime.lastError;
    window.postMessage({ dmCapture: 'response', id, payload: response || { ok: false, message: error ? error.message : 'No answer from the extension' } }, '*');
  });
});
}

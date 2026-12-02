// Route /api/* to a live PHP server (default http://localhost:8081) so pages are tested against the real backend.
const BASE = process.env.RB_API ?? 'http://localhost:8081';
const realFetch = globalThis.fetch;
globalThis.fetch = (url, opts) => realFetch(typeof url === 'string' && url.startsWith('/api') ? BASE + url : url, opts);
window.matchMedia ??= () => ({ matches: true, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });
window.scrollTo = () => {};
Element.prototype.scrollIntoView = () => {};

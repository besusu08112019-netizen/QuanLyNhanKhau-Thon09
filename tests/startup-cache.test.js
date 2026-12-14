const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const origin = 'https://thon09.example.test';
const handlers = new Map();
const entries = new Map();
const cacheKey = request => new URL(typeof request === 'string' ? request : request.url, origin).href;
const cache = {
  match: async request => entries.get(cacheKey(request))?.clone(),
  put: async (request, response) => entries.set(cacheKey(request), response),
};
let pendingNetwork;
let requests = 0;
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../service-worker.js'), 'utf8'), {
  self: { location: new URL('/service-worker.js', origin), addEventListener: (name, handler) => handlers.set(name, handler) },
  caches: { open: async () => cache, match: cache.match },
  URL, Request, Response, AbortController, setTimeout, clearTimeout,
  fetch: () => {
    requests++;
    return new Promise(resolve => { pendingNetwork = resolve; });
  },
});

function intercept(url, options) {
  const result = {};
  handlers.get('fetch')({
    request: new Request(new URL(url, origin), options),
    waitUntil: promise => { result.refresh = promise; },
    respondWith: promise => { result.response = promise; },
  });
  return result;
}

async function main() {
  const shell = new Response('cached shell', { headers: { 'content-type': 'text/html' } });
  await cache.put('/', shell);
  const warm = intercept('/', { headers: { accept: 'text/html' } });
  assert.equal(await (await warm.response).text(), 'cached shell');
  assert.equal(requests, 1);
  pendingNetwork(new Response('fresh shell', { headers: { 'content-type': 'text/html' } }));
  await warm.refresh;
  assert.equal(await (await cache.match('/')).text(), 'fresh shell');

  const versioned = '/assets/js/app.js?v=shell-deadbeef1234?v=release';
  await cache.put(versioned, new Response('cached javascript', { headers: { 'content-type': 'application/javascript' } }));
  assert.equal(await (await intercept(versioned).response).text(), 'cached javascript');
  assert.equal(requests, 1, 'Content-versioned scripts do not revalidate on every open.');
  assert.equal(intercept('/api/dashboard/summary').response, undefined, 'The service worker leaves application API responses on the network.');
  console.log('Startup cache tests passed.');
}

main().catch(error => {
  console.error(error);
  process.exitCode = 1;
});

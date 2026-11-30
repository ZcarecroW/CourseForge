#!/usr/bin/env node
/**
 * Tiny static server for checking a vendored library in a real browser.
 *
 *   node serve.mjs <vendor-dir> <test-dir> [port=8765]
 *
 * /vendor/<path> is served from <vendor-dir> (normally the project's
 * assets/vendor, read-only), everything else from <test-dir> (put
 * render-check.html there - keep it in the scratchpad, not in the project).
 * Every response is sent with `Cache-Control: no-store` so a re-vendored file is
 * always the one tested. Stop it when done.
 */
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';

const [, , vendorRoot, testRoot, port = '8765'] = process.argv;
if (!vendorRoot || !testRoot) {
  console.error('usage: node serve.mjs <vendor-dir> <test-dir> [port]');
  process.exit(2);
}
const TYPES = { '.mjs': 'text/javascript', '.js': 'text/javascript', '.html': 'text/html; charset=utf-8', '.css': 'text/css', '.json': 'application/json' };

http.createServer((req, res) => {
  let p = decodeURIComponent(new URL(req.url, 'http://x').pathname);
  const root = p.startsWith('/vendor/') ? vendorRoot : testRoot;
  if (p.startsWith('/vendor/')) p = p.slice('/vendor'.length);
  const file = path.join(root, path.normalize(p));
  if (!file.startsWith(path.normalize(root))) { res.writeHead(403); res.end(); return; }
  fs.readFile(file, (err, data) => {
    console.log(`${err ? 404 : 200} ${req.url}`);
    if (err) { res.writeHead(404); res.end('not found'); return; }
    res.writeHead(200, { 'Content-Type': TYPES[path.extname(file)] || 'application/octet-stream', 'Cache-Control': 'no-store' });
    res.end(data);
  });
}).listen(Number(port), '127.0.0.1', () => console.log(`http://127.0.0.1:${port}/`));

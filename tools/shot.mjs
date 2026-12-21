// Usage: node shot.mjs <url> <out.png> <width> <height> [mobile]
import { spawn } from 'node:child_process';
const [,, url, out, w, h, mobile] = process.argv;
const chrome = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--remote-debugging-port=9333', '--user-data-dir=' + (process.env.TEMP || '.') + '/ecc-shot-profile', 'about:blank']);
const sleep = ms => new Promise(r => setTimeout(r, ms));
let ver; for (let i = 0; i < 40 && !ver; i++) { try { ver = await (await fetch('http://127.0.0.1:9333/json/list')).json(); } catch { await sleep(250); } }
const page = ver.find(t => t.type === 'page');
const ws = new WebSocket(page.webSocketDebuggerUrl); await new Promise(r => ws.onopen = r);
let id = 0; const pending = {}; ws.onmessage = m => { const d = JSON.parse(m.data); if (pending[d.id]) { pending[d.id](d.result); delete pending[d.id]; } };
const send = (method, params = {}) => new Promise(r => { pending[++id] = r; ws.send(JSON.stringify({ id, method, params })); });
const isM = mobile === 'm';
await send('Emulation.setDeviceMetricsOverride', { width: +w, height: +h, deviceScaleFactor: 1, mobile: isM });
if (isM) await send('Emulation.setUserAgentOverride', { userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1', acceptLanguage: 'en-US' });
await send('Emulation.setTimezoneOverride', { timezoneId: 'Africa/Casablanca' });
await send('Page.enable'); await send('Page.navigate', { url }); await sleep(5000);
const m = await send('Runtime.evaluate', { expression: 'JSON.stringify({sw:document.documentElement.scrollWidth, vw:innerWidth, wide:[...document.querySelectorAll("body *")].filter(e=>e.getBoundingClientRect().right>innerWidth+1 && getComputedStyle(e).position!=="fixed").slice(0,5).map(e=>e.tagName+"."+[...e.classList].join("."))})', returnByValue: true });
console.log(m.result.value);
const s = await send('Page.captureScreenshot', { format: 'png' });
(await import('node:fs')).writeFileSync(out, Buffer.from(s.data, 'base64'));
ws.close(); chrome.kill();

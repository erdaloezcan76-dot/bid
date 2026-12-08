const { chromium } = require('playwright');
const fs = require('fs');
(async () => {
  const b = await chromium.launch();
  const svg = fs.readFileSync(process.argv[2] + '/icon.svg', 'utf8');
  for (const s of [32, 48, 96, 180, 192, 512]) {
    let svgS = s === 180 ? svg.replace(/rx="[^"]*"/, `rx="0"`) : svg;
    const p = await b.newPage({ viewport: { width: s, height: s } });
    await p.setContent(`<html><body style="margin:0;background:transparent">${svgS.replace(/width="512" height="512"/, `width="${s}" height="${s}"`)}</body></html>`);
    const name = s === 180 ? 'apple-touch-icon.png' : `icon-${s}.png`;
    await p.screenshot({ path: process.argv[2] + '/' + name, omitBackground: true });
  }
  await b.close();
})();

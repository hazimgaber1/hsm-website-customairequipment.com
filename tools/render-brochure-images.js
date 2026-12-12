// Renders the brochure images from the 3D designer: start the local server, then run node tools/render-brochure-images.js from the repo root.
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch({ args: ['--use-gl=swiftshader','--enable-unsafe-swiftshader'] });
  const p = await b.newPage({ viewport: { width: 1500, height: 1000 }, deviceScaleFactor: 2 });
  await p.route(/googletagmanager|hsmglobal|cloudfront/, r => r.abort());
  p.on('pageerror', e => console.log('ERR', e.message));
  const shots = process.argv.slice(2).length ? null : [
    ['hospital', '/design', true], ['hospital-closed', '/design', false],
    ['qs-indoor', '/design?model=QS-I-30', true], ['qs-outdoor', '/design?model=QS-O-20', false],
    ['qs-double', '/design?model=QS-D-20', false], ['qs-double-cut', '/design?model=QS-D-20', true],
    ['data-hall', '/design#data', true], ['lab', '/design#lab', true], ['clean', '/design#clean', false],
  ];
  for (const [name, url, cut] of shots) {
    await p.goto((process.env.SITE || 'http://127.0.0.1:8080') + url, { waitUntil: 'load' });
    await p.waitForTimeout(1200);
    const pre = url.split('#')[1]; if (pre) { await p.evaluate((k)=>document.querySelector('[data-preset='+k+']').click(), pre); await p.waitForTimeout(800); }
    await p.evaluate((cut) => {
      document.querySelector('#dz-full').click();
      const c = document.querySelector('#dz-cutaway'); if (c.checked !== cut) { c.checked = cut; c.dispatchEvent(new Event('change')); }
    }, cut);
    await p.waitForTimeout(600);
    await p.evaluate(() => { window.dispatchEvent(new Event('resize')); document.querySelector('[data-view=side]').click(); document.querySelector('[data-view=iso]').click(); });
    await p.waitForTimeout(2500);
    await p.addStyleTag({content:'.dz-chips,#dz-badge{visibility:hidden!important}'}); await p.waitForTimeout(200);
    const el = await p.$('#dz-canvas');
    const bb = await el.boundingBox(); console.log(name, JSON.stringify(bb));
    await el.screenshot({ path: `assets/img/brochure/${name}.jpg`, type: 'jpeg', quality: 86 });
  }
  await b.close();
})();

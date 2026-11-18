import puppeteer from 'puppeteer';

(async () => {
  const browser = await puppeteer.launch();
  const page = await browser.newPage();
  
  page.on('console', msg => {
    if (msg.type() === 'error') {
      console.log('PAGE ERROR:', msg.text());
    }
  });

  page.on('pageerror', err => {
    console.log('PAGE ERROR (uncaught):', err.message);
  });
  
  await page.goto('http://localhost:5173', { waitUntil: 'networkidle2', timeout: 10000 }).catch(e => console.log(e));
  
  setTimeout(async () => {
    await browser.close();
  }, 2000);
})();

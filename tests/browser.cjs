const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const base = (process.env.BASE_URL || 'http://localhost:8090').replace(/\/$/, '');
const root = path.resolve(__dirname, '..');
const output = path.join(root, 'test-results');
fs.mkdirSync(output, { recursive: true });
// Test passwords stay local and are never printed.
const env = Object.fromEntries(fs.readFileSync(path.join(root, '.env'), 'utf8').split('\n').filter(line => /^[A-Z_]+=/.test(line)).map(line => { const i = line.indexOf('='); return [line.slice(0, i), line.slice(i + 1).replace(/^['"]|['"]$/g, '')]; }));
let passed = 0;
function check(condition, message) { assert.ok(condition, message); passed++; console.log('PASS ' + message); }
async function images(page) {
  for (const image of await page.locator('img').all()) {
    if (!await image.isVisible()) continue;
    await image.scrollIntoViewIfNeeded();
    await image.evaluate(node => new Promise((resolve, reject) => {
      if (node.complete) return node.naturalWidth ? resolve() : reject(new Error('Broken image'));
      node.onload = resolve; node.onerror = () => reject(new Error('Broken image'));
    }));
  }
}
(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const response = await page.goto(base, { waitUntil: 'networkidle' });
    check(response.status() === 200, 'Главная отвечает HTTP 200');
    check((await page.locator('h1').innerText()).includes('Продумываю'), 'Обновлённая главная без привязки к лабораторным');
    check(!/лаборатор/i.test(await page.locator('main').innerText()), 'Нет лабораторных работ в основном интерфейсе');
    check(await page.locator('.project-card').count() === 3, 'Три концепции проектов');
    check(await page.locator('.journal-card').count() === 3, 'Три публикации журнала');
    await images(page);
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: path.join(output, 'desktop.png') });
    await page.screenshot({ path: path.join(output, 'home-full.png'), fullPage: true });
    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Нет горизонтального переполнения на компьютере');
    const parent = page.locator('.main-menu > .menu-item-has-children');
    await parent.hover();
    check(await parent.locator('.sub-menu').isVisible(), 'Выпадающее меню открывается');
    await parent.locator('.sub-menu a').click();
    await page.waitForURL('**/portfolio/approach/');
    check((await page.locator('h1').innerText()).includes('Мой подход'), 'Дочерняя страница работает');
    await page.goto(base + '/portfolio/', { waitUntil: 'networkidle' });
    check(await page.locator('.su-note').count() === 1, 'Заметка Shortcodes Ultimate отображается');
    await page.locator('.su-spoiler-title').click();
    check(!(await page.locator('.su-spoiler').getAttribute('class')).includes('su-spoiler-closed'), 'Раскрывающийся блок работает');
    const video = page.locator('video').first();
    await video.evaluate(node => { node.muted = true; return node.play(); });
    await page.waitForFunction(() => document.querySelector('video').currentTime > 0.5);
    check(Math.round(await video.evaluate(node => node.duration)) === 8, 'Локальное видео воспроизводится');
    await video.evaluate(node => node.pause());
    await page.goto(base + '/#contact', { waitUntil: 'networkidle' });
    const form = page.locator('.wpcf7 form');
    await form.locator('[name="privacy-consent"]').check();
    await form.locator('[type="submit"]').click();
    await page.waitForFunction(() => document.querySelector('.wpcf7 form').dataset.status === 'invalid');
    check(await form.locator('.wpcf7-not-valid-tip').count() > 0, 'Пустая заявка отклонена');
    const name = 'MongoDB Browser Test ' + Date.now();
    const message = 'Демонстрационная заявка. Проверка настоящего сохранения в MongoDB.';
    await form.locator('[name="your-name"]').fill(name);
    await form.locator('[name="your-email"]').fill('demo@example.test');
    await form.locator('[name="your-topic"]').selectOption({ label: 'Новый сайт' });
    await form.locator('[name="your-message"]').fill(message);
    const feedback = page.waitForResponse(response => response.url().includes('/feedback') && response.request().method() === 'POST');
    await form.locator('[type="submit"]').click();
    const body = await (await feedback).json();
    check(body.status === 'mail_sent' && body.message.includes('сохранена'), 'Форма подтверждает сохранение, а не отправку email');
    await page.waitForFunction(() => document.querySelector('.wpcf7 form').dataset.status === 'sent');
    check(errors.length === 0, 'Нет ошибок JavaScript');
    check(await page.locator('.map-shell iframe').count() === 0, 'Карта не загружается без нажатия');
    await page.locator('.map-load').click();
    check((await page.locator('.map-shell iframe').getAttribute('src')).startsWith('https://yandex.ru/map-widget/v1/'), 'Кнопка создаёт iframe Яндекс.Карт');

    await page.goto(base + '/wp-admin/admin.php?page=portfolio-inquiries');
    check(page.url().includes('wp-login.php'), 'Заявки не видны без входа в WordPress');
    await page.locator('#user_login').fill(env.WP_ADMIN_USER);
    await page.locator('#user_pass').fill(env.WP_ADMIN_PASSWORD);
    await page.locator('#wp-submit').click();
    await page.waitForURL('**/wp-admin/**');
    await page.goto(base + '/wp-admin/admin.php?page=portfolio-inquiries');
    const row = page.locator('tr[data-inquiry-id]').filter({ hasText: name });
    await row.waitFor({ state: 'visible' });
    check(await row.count() === 1 && (await row.innerText()).includes(message), 'Отправленная заявка прочитана из MongoDB в админке');
    check((await row.innerText()).includes('demo@example.test'), 'Email и содержимое сохранены корректно');
    await page.screenshot({ path: path.join(output, 'mongo-inbox.png') });
    // Leave the test inquiry for an explicit persistence check; no real data are used.
    fs.writeFileSync(path.join(output, 'inquiry.json'), JSON.stringify({ name, id: await row.getAttribute('data-inquiry-id') }));

    const mobile = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, reducedMotion: 'reduce' });
    const phone = await mobile.newPage();
    await phone.goto(base, { waitUntil: 'networkidle' });
    check(await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Мобильная версия без переполнения');
    await phone.locator('.nav-toggle').click();
    await phone.locator('.submenu-toggle').click();
    check(await phone.locator('.sub-menu').isVisible(), 'Мобильное подменю работает');
    await phone.locator('.sub-menu a').click();
    await phone.waitForURL('**/portfolio/approach/');
    check((await phone.locator('h1').innerText()).includes('Мой подход'), 'Мобильная навигация работает');
    await phone.goto(base, { waitUntil: 'networkidle' });
    await images(phone);
    await phone.evaluate(() => window.scrollTo(0, 0));
    await phone.screenshot({ path: path.join(output, 'mobile.png') });
    await mobile.close();
    console.log(`\nPASS ${passed} браузерных проверок.`);
  } finally { await browser.close(); }
})().catch(error => { console.error(error.message); process.exit(1); });

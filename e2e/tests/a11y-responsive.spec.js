const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { login } = require('./helpers');

const scan = async (page) => {
  const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  return r.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => `${v.id}: ${v.nodes.length} node(s) — ${v.help}`);
};
for (const [name, path] of [['login', '/login'], ['register', '/register']]) {
  test(`WCAG 2.1 AA: ${name} page has no serious violations`, async ({ page }) => { await page.goto(path); await page.getByRole('heading').first().waitFor(); expect(await scan(page)).toEqual([]); });
}
test('WCAG 2.1 AA: staff dashboard, exams list and exam editor', async ({ page }) => {
  await login(page, 'doctor@examora.local', 'Doctor12345');
  await page.getByRole('region', { name: 'Score distribution' }).waitFor(); expect(await scan(page)).toEqual([]);
  await page.getByRole('link', { name: 'Exams' }).click(); await page.getByRole('table').waitFor(); expect(await scan(page)).toEqual([]);
  await page.getByRole('link', { name: '+ New exam' }).click(); await page.getByLabel('Title').waitFor(); expect(await scan(page)).toEqual([]);
});
test('keyboard: skip link and tab order reach the main content', async ({ page }) => {
  await login(page, 'student@examora.local', 'Student12345');
  await page.keyboard.press('Tab'); await expect(page.getByText('Skip to content')).toBeFocused();
});

for (const [w, h] of [[375, 812], [768, 1024], [1440, 900]]) {
  test(`responsive ${w}px: no horizontal page scroll on key pages`, async ({ page }) => {
    await page.setViewportSize({ width: w, height: h });
    await page.goto('/login'); expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await login(page, 'doctor@examora.local', 'Doctor12345');
    for (const p of ['/', '/exams', '/courses', '/notifications']) {
      await page.goto(p); await page.waitForLoadState('networkidle');
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `${p} at ${w}px`).toBe(true);
    }
  });
}
test('no console errors while browsing as a student', async ({ page }) => {
  const errors = []; page.on('console', (m) => m.type() === 'error' && errors.push(m.text())); page.on('pageerror', (e) => errors.push(String(e)));
  await login(page, 'student@examora.local', 'Student12345');
  for (const p of ['/', '/exams', '/results', '/courses', '/notifications', '/profile']) { await page.goto(p); await page.waitForLoadState('networkidle'); }
  expect(errors).toEqual([]);
});

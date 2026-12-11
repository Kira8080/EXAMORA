const { test, expect } = require('@playwright/test');
const { uniqueEmail } = require('./helpers');

test('new student registers, enrols, takes the midterm and sees the graded review', async ({ page }) => {
  await page.goto('/register');
  await page.getByLabel('Full name').fill('E2E Student'); await page.getByLabel('Email').fill(uniqueEmail('stu'));
  await page.getByLabel('Password').fill('Passw0rd123'); await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page.getByRole('heading', { name: /Welcome/ })).toBeVisible();

  await page.getByRole('link', { name: 'Courses' }).click();
  await page.getByLabel('Search courses').fill('CS-301');
  await page.locator('article', { hasText: 'CS-301' }).getByRole('button', { name: /Enrol|Request to join/ }).click();
  await expect(page.locator('article', { hasText: 'CS-301' }).getByText('Enrolled')).toBeVisible();

  await page.getByRole('link', { name: 'Exams' }).click();
  await page.getByRole('row', { name: /Graph Algorithms — Midterm/ }).getByRole('link', { name: 'Start' }).click();
  await expect(page.getByRole('timer')).toBeVisible();

  const pick = { 'Which algorithm': "Dijkstra's algorithm", 'Time complexity': 'O(V + E)', 'A tree is': 'True', 'Dijkstra works': 'False' };
  for (let i = 0; i < 5; i++) {
    const title = await page.locator('#q-title').innerText();
    const short = page.getByLabel('Your answer');
    if (await short.count()) await short.fill('queue');
    else { const key = Object.keys(pick).find((k) => title.startsWith(k)); await page.getByLabel(pick[key], { exact: true }).check(); }
    if (i < 4) await page.getByRole('button', { name: /Next/ }).click();
  }
  await expect(page.getByText('All changes saved')).toBeVisible({ timeout: 10000 });
  await page.getByRole('button', { name: 'Submit', exact: true }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Submit now' }).click();
  await expect(page.getByText('Passed')).toBeVisible();
  await expect(page.getByText('8 / 8')).toBeVisible();
});

test('timer-based auto submit is not needed when answers are saved: reload keeps answers', async ({ page }) => {
  await page.goto('/register');
  await page.getByLabel('Full name').fill('Reload Student'); await page.getByLabel('Email').fill(uniqueEmail('rel'));
  await page.getByLabel('Password').fill('Passw0rd123'); await page.getByRole('button', { name: 'Create account' }).click();
  await page.getByRole('link', { name: 'Courses' }).click(); await page.getByLabel('Search courses').fill('CS-301');
  await page.locator('article', { hasText: 'CS-301' }).getByRole('button', { name: /Enrol/ }).click();
  await page.getByRole('link', { name: 'Exams' }).click();
  await page.getByRole('row', { name: /Graph Algorithms — Midterm/ }).getByRole('link', { name: 'Start' }).click();
  await page.getByLabel("Dijkstra's algorithm", { exact: true }).check();
  await expect(page.getByText('All changes saved')).toBeVisible({ timeout: 10000 });
  await page.reload();
  await expect(page.getByLabel("Dijkstra's algorithm", { exact: true })).toBeChecked();
});

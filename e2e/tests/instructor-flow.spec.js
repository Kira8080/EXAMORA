const { test, expect } = require('@playwright/test');
const { login } = require('./helpers');

test('instructor creates and publishes an exam, then sees it in the list', async ({ page }) => {
  await login(page, 'doctor@examora.local', 'Doctor12345');
  await page.getByRole('link', { name: 'Exams' }).click();
  await page.getByRole('link', { name: '+ New exam' }).click();
  const title = `E2E Exam ${Date.now()}`;
  await page.getByLabel('Title').fill(title);
  await page.getByLabel('Question', { exact: true }).fill('Is the sky blue?');
  await page.getByLabel('Type').selectOption('true_false');
  await page.getByLabel('True', { exact: true }).check();
  await page.getByRole('button', { name: 'Save & publish' }).click();
  await expect(page.getByRole('heading', { name: 'Edit exam' })).toBeVisible();
  await page.getByRole('link', { name: 'Back to exams' }).click();
  await page.getByLabel('Search').fill(title);
  await expect(page.getByRole('row', { name: new RegExp(title) })).toBeVisible();
});

test('dashboard shows charts for staff', async ({ page }) => {
  await login(page, 'doctor@examora.local', 'Doctor12345');
  await expect(page.getByRole('region', { name: 'Score distribution' })).toBeVisible();
});

test('admin can open the users page; students cannot', async ({ page, context }) => {
  await login(page, 'admin@examora.local', 'Admin12345');
  await page.getByRole('link', { name: 'Users' }).click();
  await expect(page.getByRole('heading', { name: 'Users' })).toBeVisible();
  await context.clearCookies();
  await login(page, 'student@examora.local', 'Student12345');
  await page.goto('/users');
  await expect(page.getByRole('heading', { name: /Welcome/ })).toBeVisible();   // redirected by the route guard
});

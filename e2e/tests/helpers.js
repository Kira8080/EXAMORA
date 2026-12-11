const { expect } = require('@playwright/test');
exports.login = async (page, email, password) => {
  await page.goto('/login');
  await page.getByLabel('Email').fill(email); await page.getByLabel('Password').fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('link', { name: 'Exams' })).toBeVisible();
};
exports.uniqueEmail = (p) => `${p}${Date.now()}${Math.floor(Math.random() * 1000)}@e2e.test`;

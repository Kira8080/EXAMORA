// End-to-end + accessibility + responsive checks against a running EXAMORA (built frontend + API + seeded DB).
//   php -S localhost:8000 router.php          (in the project root, after `npm run build` in frontend/)
//   cd e2e && npm ci && npx playwright install chromium && BASE_URL=http://localhost:8000 npx playwright test
const { defineConfig } = require('@playwright/test');
module.exports = defineConfig({
  testDir: './tests', timeout: 60000, retries: process.env.CI ? 1 : 0, workers: 1,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: { baseURL: process.env.BASE_URL || 'http://localhost:8000', trace: 'on-first-retry', screenshot: 'only-on-failure' },
});

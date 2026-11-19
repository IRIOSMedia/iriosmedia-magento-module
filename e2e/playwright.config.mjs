// Playwright runs in Docker, on the store's network, with magento.test resolving to its nginx container (e2e/run.sh).
// The store is plain HTTP: the push test runs in Firefox, which can treat it as a secure origin (service workers need
// one); Chromium only does so in a headed browser.
export default {
  testMatch: "*.spec.mjs",
  workers: 1,
  reporter: "line",
  timeout: 60000,
  use: { baseURL: "http://magento.test" },
  projects: [
    { name: "chromium", use: { browserName: "chromium" }, grepInvert: /push/ },
    {
      name: "firefox",
      use: { browserName: "firefox", launchOptions: { firefoxUserPrefs: { "dom.securecontext.allowlist": "magento.test" } } },
      grep: /push/,
    },
  ],
};

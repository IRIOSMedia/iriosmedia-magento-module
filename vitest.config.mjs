import { defineConfig } from "vitest/config";

// The harness runs src/view/frontend/web/js/irios.js with window.eval, so that it is tested exactly as it is served,
// and no coverage tool sees inside an eval. bin/coverage-js.sh instruments it first and adds up what each test page
// covered; bin/coverage.sh does the PHP.
//
// Node 22+ has its own localStorage, which hides jsdom's in the tests: turned off (the flag does not exist before 22)
const execArgv = Number(process.versions.node.split(".")[0]) >= 22 ? ["--no-experimental-webstorage"] : [];

export default defineConfig({
  test: {
    include: ["test/js/**/*.test.mjs"],
    environment: "jsdom",
    poolOptions: { forks: { execArgv }, threads: { execArgv } },
  },
});

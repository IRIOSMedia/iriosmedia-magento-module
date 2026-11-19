// Builds the storefront JS from src/view/frontend/web/js/src into src/view/frontend/web/js/irios.js, which is the
// file Magento serves. One classic ES5 script, as before: no RequireJS or Alpine, so it works with Luma and Hyvä.
//
// The built file is committed, so the Docker store and the release zip serve the same thing.
import { build } from "esbuild";
import { readFileSync, writeFileSync } from "node:fs";

const out = new URL("../src/view/frontend/web/js/irios.js", import.meta.url);

await build({
  entryPoints: [new URL("../src/view/frontend/web/js/src/index.mjs", import.meta.url).pathname],
  bundle: true,
  format: "iife",
  target: "es5",
  charset: "utf8",
  legalComments: "inline",
  outfile: out.pathname,
});

const header = `/*
 * IRIOS Media for Magento — the storefront JS (plain script: no RequireJS or Alpine, so it works with Luma and Hyvä).
 *
 * DO NOT EDIT: built from src/view/frontend/web/js/src (npm run build:js). Each part is a module of its own in that
 * folder: config, context, scripts, session, events, sensitive, consent, search-ads, ad-info, live-search, display and push.
 */
`;
writeFileSync(out, header + readFileSync(out, "utf8"));

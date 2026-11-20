// @vitest-environment node
// The package is described twice: composer.json at the root (Composer from Packagist/GitHub) and src/composer.json
// (the release zip, bin/package.sh). Both must say the same, or one way of installing gets different dependencies.
import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";

const read = (path) => JSON.parse(readFileSync(new URL(`../../${path}`, import.meta.url), "utf8"));
const root = read("composer.json");
const src = read("src/composer.json");

describe("composer.json at the root and in src/", () => {
  it("describe the same package with the same requirements", () => {
    for (const field of ["name", "description", "type", "license", "keywords", "homepage", "support", "require"]) {
      expect(root[field], field).toEqual(src[field]);
    }
    expect(root.name).toBe("iriosmedia/module-irios-media");
    expect(root.type).toBe("magento2-module");
  });

  it("leave the version to the git tag (bin/package.sh writes it into the zip)", () => {
    expect(root.version).toBeUndefined();
    expect(src.version).toBeUndefined();
  });

  it("load the same files, each from where it is", () => {
    expect(root.autoload).toEqual({ files: ["src/registration.php"], "psr-4": { "Irios\\Media\\": "src/" } });
    expect(src.autoload).toEqual({ files: ["registration.php"], "psr-4": { "Irios\\Media\\": "" } });
  });

  it("leave the same development files out of the Composer archive and of the GitHub download", () => {
    const ignored = readFileSync(new URL("../../.gitattributes", import.meta.url), "utf8")
      .split("\n")
      .filter((line) => line.endsWith(" export-ignore"))
      .map((line) => line.replace(/ export-ignore$/, ""));
    // node_modules, coverage, dist… are not in git, so only the archive needs them
    const notInGit = ["/node_modules", "/.idea", "/coverage", "/dist", "/build", "/auth.json"];
    const excluded = root.archive.exclude.filter((p) => p.startsWith("/") && !notInGit.includes(p));
    expect([...ignored].sort()).toEqual([...excluded].sort());
    for (const kept of ["!/README.md", "!/CHANGELOG.md"]) {
      expect(root.archive.exclude).toContain(kept);
    }
  });
});

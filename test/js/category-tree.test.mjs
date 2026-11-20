// Admin "Sensitive categories" tree (src/view/adminhtml/web/js/category-tree.js), on the markup its template renders
// (src/view/adminhtml/templates/system/config/sensitive-categories.phtml). Run as served, with window.eval.
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { beforeAll, beforeEach, describe, expect, it } from "vitest";

const SOURCE = readFileSync(resolve("src/view/adminhtml/web/js/category-tree.js"), "utf8");
const TEXTS = {
  none: "No sensitive categories",
  one: "1 category marked: %1",
  many: "%1 categories marked: %2",
  includedBy: "included by %1",
  show: "Show categories",
  hide: "Hide categories",
  matches: "%1 categories match",
  oneMatch: "1 category matches",
  noMatch: "No category matches",
};
const NAME = "groups[privacy][fields][categories][value][]";

// [id, name, children]
const CATALOG = [
  [2, "Default Category", [
    [4, "Beauty", [[8, "Skin", []]]],
    [5, "Health", [[9, "First aid", [[10, "Bandages", []]]], [7, "Vitamins", []]]],
  ]],
  [3, "Crème & Lotions", []],
];

function markup(marked, readOnly = false) {
  const render = (nodes, path) => nodes.map(([id, name, kids]) => {
    const full = path ? `${path} > ${name}` : name;
    const fold = kids.length
      ? `<button type="button" class="irios-tree__fold" aria-expanded="false" aria-controls="f_g${id}"></button>`
      : `<span class="irios-tree__spacer"></span>`;
    const group = kids.length ? `<ul class="irios-tree__group" id="f_g${id}" hidden>${render(kids, full)}</ul>` : "";
    return `<li class="irios-tree__item" data-name="${name}"><div class="irios-tree__row">${fold}
      <input type="checkbox" class="irios-tree__check" id="f_c${id}" name="${NAME}" value="${id}"
        data-own="${marked.includes(id) ? 1 : 0}"${readOnly ? " disabled" : ""}>
      <label for="f_c${id}">${name}</label><span class="irios-tree__included" hidden></span>
      <span class="irios-tree__path" hidden>${full}</span></div>${group}</li>`;
  }).join("");
  return `<form><div class="irios-tree" id="f">
    <input type="hidden" name="groups[privacy][fields][categories][value]" value=""${readOnly ? " disabled" : ""}>
    <div class="irios-tree__bar"><p class="irios-tree__summary"></p>
      <button type="button" class="irios-tree__toggle" aria-expanded="false" aria-controls="f_panel">Show categories</button></div>
    <div class="irios-tree__panel" id="f_panel" hidden>
      <input type="search" class="irios-tree__filter" id="f_filter"><p class="irios-tree__status"></p>
      <ul class="irios-tree__list">${render(CATALOG, "")}</ul></div></div></form>`;
}

let tree;
function mount(marked, readOnly = false) {
  document.body.innerHTML = markup(marked, readOnly);
  tree = document.getElementById("f");
  window.IriosCategoryTree({ texts: TEXTS }, tree);
  return tree;
}
const box = (id) => document.getElementById(`f_c${id}`);
const item = (id) => box(id).closest(".irios-tree__item");
const included = (id) => item(id).querySelector(".irios-tree__included");
const fold = (id) => item(id).querySelector(".irios-tree__fold");
const summary = () => tree.querySelector(".irios-tree__summary").textContent;
const submitted = () => new window.FormData(document.querySelector("form"));
function click(element) {
  element.click();
}

beforeAll(() => {
  window.eval(SOURCE);
});

describe("sensitive categories tree", () => {
  beforeEach(() => mount([5, 8]));

  it("starts folded behind a one-line summary of the marked categories", () => {
    const toggle = tree.querySelector(".irios-tree__toggle");
    expect(tree.querySelector(".irios-tree__panel").hidden).toBe(true);
    expect(toggle.getAttribute("aria-expanded")).toBe("false");
    expect(summary()).toBe("2 categories marked: Default Category > Beauty > Skin, Default Category > Health");

    click(toggle);
    expect(tree.querySelector(".irios-tree__panel").hidden).toBe(false);
    expect(toggle.getAttribute("aria-expanded")).toBe("true");
    expect(toggle.textContent).toBe("Hide categories");
    expect(document.activeElement).toBe(tree.querySelector(".irios-tree__filter"));
    click(toggle);
    expect(tree.querySelector(".irios-tree__panel").hidden).toBe(true);
    expect(toggle.textContent).toBe("Show categories");
  });

  it("shows the subtree of a marked category checked, disabled and included by it", () => {
    for (const id of [9, 10, 7]) {
      expect(box(id).checked).toBe(true);
      expect(box(id).disabled).toBe(true);
      expect(included(id).hidden).toBe(false);
      expect(included(id).textContent).toBe("included by Health");
    }
    expect(box(5).disabled).toBe(false);
    expect(included(5).hidden).toBe(true);
    expect(box(2).checked).toBe(false);
  });

  it("checking a category includes its subtree; unchecking gives each one back its own mark", () => {
    box(2).click();
    expect(summary()).toBe("1 category marked: Default Category");
    for (const id of [4, 8, 5, 9, 10, 7]) {
      expect(box(id).checked && box(id).disabled).toBe(true);
      expect(included(id).textContent).toBe("included by Default Category");
    }
    expect(submitted().getAll(NAME)).toEqual(["2"]);

    box(2).click();
    expect(box(5).checked && !box(5).disabled).toBe(true);
    expect(box(8).checked && !box(8).disabled).toBe(true);
    expect(box(4).checked).toBe(false);
    expect(included(9).textContent).toBe("included by Health");
    expect(summary()).toBe("2 categories marked: Default Category > Beauty > Skin, Default Category > Health");
  });

  it("submits only the explicit marks, and an empty value when nothing is checked", () => {
    expect(submitted().getAll(NAME)).toEqual(["8", "5"]);
    expect(submitted().get("groups[privacy][fields][categories][value]")).toBe("");

    box(5).click();
    box(8).click();
    expect(submitted().getAll(NAME)).toEqual([]);
    expect(submitted().get("groups[privacy][fields][categories][value]")).toBe("");
    expect(summary()).toBe("No sensitive categories");
  });

  it("folds and unfolds each branch on its own", () => {
    const group = item(5).querySelector(".irios-tree__group");
    click(fold(5));
    expect(fold(5).getAttribute("aria-expanded")).toBe("true");
    expect(group.hidden).toBe(false);
    click(fold(5));
    expect(group.hidden).toBe(true);
  });

  it("the filter shows the matches with their path, unfolding the branches above them, and restores the folding", () => {
    const filter = tree.querySelector(".irios-tree__filter");
    filter.value = "band";
    filter.dispatchEvent(new window.Event("input"));
    expect(item(10).hidden).toBe(false);
    expect(item(10).querySelector(".irios-tree__path").hidden).toBe(false);
    expect(item(10).querySelector(".irios-tree__path").textContent).toBe("Default Category > Health > First aid > Bandages");
    for (const id of [2, 5, 9]) {
      expect(item(id).hidden).toBe(false);
      expect(fold(id).getAttribute("aria-expanded")).toBe("true");
      expect(item(id).querySelector(".irios-tree__path").hidden).toBe(true);
    }
    for (const id of [4, 7, 3]) {
      expect(item(id).hidden).toBe(true);
    }
    expect(tree.querySelector(".irios-tree__status").textContent).toBe("1 category matches");

    filter.value = "creme"; // without accents, any case
    filter.dispatchEvent(new window.Event("input"));
    expect(item(3).hidden).toBe(false);
    expect(item(2).hidden).toBe(true);

    filter.value = "zzz";
    filter.dispatchEvent(new window.Event("input"));
    expect(tree.querySelector(".irios-tree__status").textContent).toBe("No category matches");

    filter.value = "";
    filter.dispatchEvent(new window.Event("input"));
    for (const id of [2, 4, 5, 9]) {
      expect(fold(id).getAttribute("aria-expanded")).toBe("false");
      expect(item(id).hidden).toBe(false);
    }
    expect(item(10).querySelector(".irios-tree__path").hidden).toBe(true);
    expect(tree.querySelector(".irios-tree__status").textContent).toBe("");
  });

  it("Enter in the filter does not submit the configuration form", () => {
    const enter = new window.KeyboardEvent("keydown", { key: "Enter", cancelable: true });
    tree.querySelector(".irios-tree__filter").dispatchEvent(enter);
    expect(enter.defaultPrevented).toBe(true);
  });

  it("starting twice on the same element does nothing the second time", () => {
    expect(window.IriosCategoryTree({ texts: TEXTS }, tree)).toBeUndefined();
    click(tree.querySelector(".irios-tree__toggle"));
    expect(tree.querySelector(".irios-tree__panel").hidden).toBe(false);
  });
});

describe("read-only sensitive categories", () => {
  it("keeps every checkbox disabled", () => {
    mount([5], true);
    expect([...tree.querySelectorAll(".irios-tree__check")].every((check) => check.disabled)).toBe(true);
    expect(box(5).checked).toBe(true);
    expect(summary()).toBe("1 category marked: Default Category > Health");
  });
});

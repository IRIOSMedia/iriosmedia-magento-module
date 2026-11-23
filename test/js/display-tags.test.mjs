// Admin "Placements" table of Display (src/view/adminhtml/web/js/display-tags.js): the Tag suggested from the
// position, on the markup of Magento's table of rows. Run as served, with window.eval.
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { beforeAll, beforeEach, describe, expect, it } from "vitest";

const SOURCE = readFileSync(resolve("src/view/adminhtml/web/js/display-tags.js"), "utf8");
const NAMES = { category_before_products: "plp-top", product_before_description: "pdp-main", category_sidebar: "plp-sidebar" };
const BASE = "groups[display][fields][list][value]";

function row(id, tag = "") {
  const name = `${BASE}[${id}]`;
  return `<tr id="${id}">
    <td><input type="text" name="${name}[tag]" value="${tag}"></td>
    <td><select name="${name}[device]"><option value="all">All</option><option value="desktop">Desktop</option><option value="mobile">Mobile</option></select></td>
    <td><input type="text" name="${name}[ad_unit]"></td>
    <td><select name="${name}[position]"><option value="">Manual only</option><option value="category_before_products">Category: top (plp-top)</option>
      <option value="product_before_description">Product: description (pdp-main)</option><option value="category_sidebar">Category: sidebar (plp-sidebar)</option></select></td>
  </tr>`;
}

let table;
const field = (id, column) => document.querySelector(`[name="${BASE}[${id}][${column}]"]`);
function choose(id, column, value) {
  const select = field(id, column);
  select.value = value;
  select.dispatchEvent(new Event("change", { bubbles: true }));
}

beforeAll(() => {
  window.eval(SOURCE);
});

beforeEach(() => {
  document.body.innerHTML = `<div class="irios-display-placements"><table><tbody>${row("_1")}${row("_2", "my-banner")}</tbody></table></div>`;
  table = document.querySelector(".irios-display-placements");
  window.IriosDisplayTags({ names: NAMES }, table);
});

describe("display placements: tag suggested from the position", () => {
  it("an empty Tag gets the name of the chosen position, the name of its ad unit in IRIOS Media", () => {
    choose("_1", "position", "category_before_products");
    expect(field("_1", "tag").value).toBe("plp-top");
  });

  it("the Mobile row gets the name with -mobile, and a suggested Tag follows the device and the position", () => {
    choose("_1", "device", "mobile");
    expect(field("_1", "tag").value, "no position yet: nothing to suggest").toBe("");
    choose("_1", "position", "product_before_description");
    expect(field("_1", "tag").value).toBe("pdp-main-mobile");
    choose("_1", "device", "all");
    expect(field("_1", "tag").value).toBe("pdp-main");
    choose("_1", "position", "category_sidebar");
    expect(field("_1", "tag").value).toBe("plp-sidebar");
  });

  it("never overwrites a typed Tag", () => {
    choose("_2", "position", "category_before_products");
    expect(field("_2", "tag").value).toBe("my-banner");

    choose("_1", "position", "category_before_products");
    const tag = field("_1", "tag");
    tag.value = "hero";
    tag.dispatchEvent(new Event("change", { bubbles: true }));
    choose("_1", "position", "product_before_description");
    choose("_1", "device", "mobile");
    expect(tag.value).toBe("hero");
  });

  it("Manual only suggests nothing; rows added later work the same", () => {
    choose("_1", "position", "");
    expect(field("_1", "tag").value).toBe("");

    table.querySelector("tbody").insertAdjacentHTML("beforeend", row("_3"));
    choose("_3", "position", "category_before_products");
    expect(field("_3", "tag").value).toBe("plp-top");
  });
});

import { describe, expect, it } from "vitest";
import { settle, storefront } from "./harness.mjs";

const productView = { id: "product-view", products: [{ id: "11", quantity: 1, price: 45 }] };

describe("storefront JS: events", () => {
  it("with consent: page-view and the page's events, with store, session, uids and consent", async () => {
    const page = storefront({ config: { events: [productView] }, context: { consent: true, uids: [{ namespace: "CRM", uid: "7" }] } });
    await settle();
    expect(page.sent.map((e) => e.id)).toEqual(["page-view", "product-view"]);
    expect(page.sent[1]).toMatchObject({ ...productView, storeId: "42", uids: [{ namespace: "CRM", uid: "7" }], consent: { gdpr: true } });
  });

  it("without consent no event is sent", async () => {
    const page = storefront({ config: { events: [productView] }, context: { consent: false, uids: [], events: [{ key: "a", id: "add-to-cart" }] } });
    await settle();
    window.IriosMagento.track({ id: "search", value: "x" });
    await settle();
    expect(page.sent).toEqual([]);
  });

  it("cart events from the session are sent once, even if the section is read again", async () => {
    const added = { key: "k1", id: "add-to-cart", products: [{ id: "11", quantity: 2, price: 45 }] };
    const page = storefront({ config: {}, context: { consent: true, uids: [], events: [added] } });
    await settle();
    await window.IriosMagento._internal.refresh();
    await settle();
    const adds = page.sent.filter((e) => e.id === "add-to-cart");
    expect(adds).toHaveLength(1);
    expect(adds[0]).not.toHaveProperty("key");
    expect(adds[0].products).toEqual(added.products);
  });

  it("Hyvä: the private content reload brings the irios section with its events", async () => {
    const page = storefront({ config: {}, context: { consent: true, uids: [] } });
    await settle();
    window.dispatchEvent(new CustomEvent("private-content-loaded", {
      detail: { data: { irios: { consent: true, uids: [], events: [{ key: "k2", id: "cart-view", products: [{ id: "5", quantity: 1 }] }] } } },
    }));
    await settle();
    expect(page.sent.map((e) => e.id)).toContain("cart-view");
  });

  it("configurable: the chosen variant (super_attribute fields) sends its product-view once", async () => {
    const variants = [
      { id: "11", price: 45, options: { 93: "50", 144: "166" } },
      { id: "12", price: 47.5, options: { 93: "51", 144: "166" } },
    ];
    const body = '<select name="super_attribute[93]"><option value=""></option><option value="50">Red</option><option value="51">Blue</option></select>' +
      '<input type="hidden" name="super_attribute[144]" value="166">';
    const page = storefront({ config: { events: [productView], variants }, context: { consent: true, uids: [] }, body });
    await settle();
    const select = document.querySelector('[name="super_attribute[93]"]');
    select.value = "50"; // the one already reported
    select.dispatchEvent(new Event("change", { bubbles: true }));
    select.value = "51";
    select.dispatchEvent(new Event("change", { bubbles: true }));
    select.dispatchEvent(new Event("change", { bubbles: true }));
    await settle();
    const views = page.sent.filter((e) => e.id === "product-view").map((e) => e.products[0]);
    expect(views).toEqual([productView.products[0], { id: "12", quantity: 1, price: 47.5 }]);
  });
});

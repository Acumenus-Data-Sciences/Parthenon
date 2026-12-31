/**
 * Regression guard: FHIR-01, FHIR-02 — FHIR Export page loads without errors
 *
 * Catches: Frontend calling nonexistent backend endpoints, causing crashes.
 */
import { test, expect } from "@playwright/test";
import { assertPageLoads, BASE } from "../helpers";

test.describe("FHIR Export Regression", () => {
  test("page loads without errors or crash", async ({ page }) => {
    await assertPageLoads(page, "/admin/fhir-export");
  });

  test("shows the working export form, not a placeholder", async ({ page }) => {
    await page.goto(`${BASE}/admin/fhir-export`, { waitUntil: "domcontentloaded" });

    // The export is implemented: a placeholder here is a regression.
    await expect(page.getByRole("button", { name: "Start export" })).toBeVisible();
    await expect(page.getByText("Data source")).toBeVisible();
    await expect(page.getByText("Resource types")).toBeVisible();

    const bodyText = await page.evaluate(() => document.body.innerText);
    expect(bodyText).not.toMatch(/coming soon|not yet available|under development/i);
  });

  test("no [object Object] text on page", async ({ page }) => {
    await page.goto(`${BASE}/admin/fhir-export`, { waitUntil: "domcontentloaded" });
    await page.waitForTimeout(2000);
    const objectText = await page.locator("text=[object Object]").count();
    expect(objectText, "Found [object Object] on FHIR Export page").toBe(0);
  });
});

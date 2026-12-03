// The site's own join invitation for signed-out visitors (owner, 3 Dec 2026): nothing before the cookie choice, then
// after 12 seconds; fits a phone; "Join Now" keeps the page to come back to; "Maybe Later" keeps it away for 14 days;
// never on the join page. Screenshots go to $SHOTS_DIR/join-popup (default /tmp/gg-shots).
import fs from "node:fs";
import path from "node:path";
import { chromium, type Browser as PW } from "playwright-core";
import { afterAll, beforeAll, describe, expect, it } from "vitest";
import { startSite, type Site } from "../e2e/harness";

const OUT = path.join(process.env.SHOTS_DIR ?? "/tmp/gg-shots", "join-popup");
let site: Site;
let browser: PW;
beforeAll(async () => {
  site = await startSite("laravel", { pixel: "977064968058757" });
  browser = await chromium.launch({ executablePath: process.env.CHROME_PATH ?? "/usr/bin/google-chrome", args: ["--no-sandbox"] });
  fs.mkdirSync(OUT, { recursive: true });
}, 180000);
afterAll(async () => {
  await browser?.close();
  await site?.stop();
});

async function open(width: number, height: number, url = "/competitions") {
  const ctx = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: "en-GB", timezoneId: "Europe/London" });
  const page = await ctx.newPage();
  const errs: string[] = [];
  page.on("pageerror", (e) => errs.push(e.message));
  await page.clock.install();
  await page.goto(`${site.origin}${url}`, { waitUntil: "load" });
  return { ctx, page, errs };
}

describe("join popup", () => {
  for (const [w, h] of [[390, 844], [320, 568]] as const) {
    it(`${w}px: waits for the cookie choice and 12 seconds, fits, and Maybe Later keeps it away`, async () => {
      const { ctx, page, errs } = await open(w, h);
      const pop = page.locator("#join-popup");
      await page.clock.runFor(20000);
      expect(await pop.isVisible()).toBe(false); // the cookie banner is still waiting for a choice
      await page.click('[data-choice="rejected"]');
      await page.clock.runFor(1000);
      expect(await pop.isVisible()).toBe(false);
      await page.clock.runFor(3000);
      expect(await pop.isVisible()).toBe(true);
      await page.screenshot({ path: path.join(OUT, `${w}.png`) });

      expect(await page.locator("#jp-title").innerText()).toMatch(/\S/);
      expect(await page.locator("#join-popup").innerText()).toContain("18+");
      expect(await page.getAttribute("[data-jp-join]", "href")).toBe("/join?next=%2Fcompetitions");
      for (const sel of ["[data-jp-join]", ".jp-b [data-jp-close]", ".jp-x"]) {
        const b = (await page.locator(sel).boundingBox())!;
        expect(b.height).toBeGreaterThanOrEqual(44);
        expect(b.x).toBeGreaterThanOrEqual(0);
        expect(b.x + b.width).toBeLessThanOrEqual(w);
      }
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);

      await page.click(".jp-b [data-jp-close]");
      expect(await pop.isVisible()).toBe(false);
      await page.reload({ waitUntil: "load" });
      await page.clock.runFor(30000);
      expect(await pop.isVisible()).toBe(false); // not again for 14 days
      expect(errs).toEqual([]);
      await ctx.close();
    });
  }

  it("Escape closes it, and it never shows on the join page", async () => {
    const { ctx, page, errs } = await open(390, 844, "/");
    await page.click('[data-choice="accepted"]');
    await page.clock.runFor(13000);
    expect(await page.locator("#join-popup").isVisible()).toBe(true);
    await page.keyboard.press("Escape");
    expect(await page.locator("#join-popup").isVisible()).toBe(false);
    await ctx.close();

    const join = await open(390, 844, "/join");
    await join.page.click('[data-choice="rejected"]');
    await join.page.clock.runFor(30000);
    expect(await join.page.locator("#join-popup").count()).toBe(0);
    expect([...errs, ...join.errs]).toEqual([]);
    await join.ctx.close();
  });
});

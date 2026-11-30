import { afterAll, beforeAll, describe, expect, it } from "vitest";
import { Browser, startSite, type Site } from "./harness";

let site: Site;
beforeAll(async () => { site = await startSite(); }, 60000);
afterAll(async () => { await site?.stop(); });

// The mock pretends it's 5 December: doors 1 and 3 opened, 2 and 4 missed, 5 today.
describe("advent calendar", () => {
  it("opens today's door once, pays the credit, and keeps the others shut", async () => {
    const b = new Browser(site.origin);
    expect((await b.api("/api/site")).body.advent).toEqual({ today: 5 });
    expect((await b.api("/api/me/advent")).status).toBe(401);
    expect((await b.api("/api/auth/login", { email: "player@example.com", password: "password123" })).status).toBe(200);
    const cal = await b.api("/api/me/advent");
    expect(cal.body.doors.slice(0, 6).map((d: { state: string }) => d.state)).toEqual(["opened", "missed", "opened", "missed", "today", "locked"]);
    expect(cal.body.doors[4].rewardPence).toBeNull();

    const before = (await b.api("/api/me")).body.wallet.bonusPence;
    const o = await b.api("/api/me/advent/5/open", {});
    expect(o.status).toBe(200);
    expect(o.body.rewardPence).toBe(50);
    expect((await b.api("/api/me/advent/5/open", {})).body.rewardPence).toBe(50);
    expect((await b.api("/api/me")).body.wallet.bonusPence).toBe(before + 50);
    expect((await b.api("/api/me/advent/6/open", {})).status).toBe(422);
    expect((await b.api("/api/me/advent/2/open", {})).status).toBe(422);

    const { html } = await b.page("/account/advent");
    expect(html).toContain("Advent");
    expect(html).toContain("adv-grid");
  });
});

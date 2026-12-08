import { describe, expect, it } from "vitest";
import { GUIDES } from "../../src/lib/guides";
import { llmsText } from "../../src/lib/llms";
import { movedTo } from "../../src/lib/moved";
import type { CompetitionSummary } from "../../src/lib/types";

describe("guides", () => {
  it("each guide fits search limits and never mentions ticket counts or odds", () => {
    const slugs = new Set<string>();
    for (const g of GUIDES) {
      expect(slugs.has(g.slug), g.slug).toBe(false);
      slugs.add(g.slug);
      expect(g.slug).toMatch(/^[a-z0-9-]+$/);
      expect(g.description.length, g.slug).toBeGreaterThanOrEqual(70);
      expect(g.description.length, g.slug).toBeLessThanOrEqual(155);
      expect(g.title).toMatch(/^([A-Z0-9][^\s]*\s?)+$/); // Title Case
      expect(g.faqs.length, g.slug).toBeGreaterThan(0);
      const all = JSON.stringify(g);
      expect(all, g.slug).not.toMatch(/\b(tickets? (left|sold|remaining)|odds of)\b/i);
      expect(all, g.slug).not.toMatch(/jackpot/i);
    }
  });
});

describe("old addresses", () => {
  it("move old links to where the page lives now", () => {
    expect(movedTo("/cookies")).toBe("/legal/cookies");
    expect(movedTo("/Terms/")).toBe("/legal/terms");
    expect(movedTo("/free-postal-entry")).toBe("/free-entry");
    expect(movedTo("/competition/fruity-fortunes-instant-win")).toBe("/competitions/fruity-fortunes-instant-win");
    expect(movedTo("/competitions/fruity-fortunes")).toBeNull();
    expect(movedTo("/")).toBeNull();
    expect(movedTo("/competition/a/b")).toBeNull();
  });
});

describe("llms.txt", () => {
  const comp = (x: Partial<CompetitionSummary>) => ({ slug: "x", title: "X", type: "draw", pricePence: 59, closesAt: "2026-12-19T20:00:00Z", drawAt: null, topPrizePence: 28999, cashAlternativePence: null, isFree: false, minSpendPence: null, ...x }) as CompetitionSummary;
  it("summarises the site, links every guide and lists what's on sale without ticket counts", () => {
    const t = llmsText("https://gimmegimmeprizes.co.uk", [
      comp({ slug: "meta-quest", title: "Meta Quest", cashAlternativePence: 30000 }),
      comp({ slug: "pop", title: "Pop", type: "instant", pricePence: 1, topPrizePence: 33333 }),
    ]);
    expect(t).toMatch(/^# Gimme Gimme Prizes\n\n> /);
    expect(t).toContain("company number 17496537");
    for (const g of GUIDES) expect(t).toContain(`/guides/${g.slug}`);
    expect(t).toContain("- [Meta Quest](https://gimmegimmeprizes.co.uk/competitions/meta-quest): live draw on 19 Dec 2026, 59p a ticket, or £300 cash alternative");
    expect(t).toContain("- [Pop](https://gimmegimmeprizes.co.uk/competitions/pop): instant win game, 1p a ticket, top prize £333.33");
    expect(t).not.toMatch(/\b(sold|left|odds)\b/i);
  });
});

import { afterAll, beforeAll, describe, expect, it } from "vitest";
import { Browser, startSite, type Site } from "./harness";

/**
 * Search: every public page has its own title (≤ 60 characters) and description (70–160), one h1, a
 * canonical link and valid structured data; the sitemap lists only pages worth a search result.
 */
let site: Site;
beforeAll(async () => { site = await startSite(); }, 60000);
afterAll(async () => { await site?.stop(); });

const attr = (html: string, re: RegExp) => html.match(re)?.[1]?.replace(/&amp;/g, "&").replace(/&#39;/g, "'").replace(/&quot;/g, '"') ?? "";
const meta = (html: string) => ({
  title: attr(html, /<title>([^<]*)<\/title>/),
  description: attr(html, /<meta name="description" content="([^"]*)"/),
  canonical: attr(html, /<link rel="canonical" href="([^"]*)"/),
  robots: attr(html, /<meta name="robots" content="([^"]*)"/),
  h1: (html.match(/<h1[\s>]/g) ?? []).length,
  ld: [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)].map((m) => JSON.parse(m[1])).flat(),
});

describe("search titles, descriptions and the sitemap", () => {
  it("every page in the sitemap has its own title and description, one h1 and a canonical link", async () => {
    const b = new Browser(site.origin);
    const xml = await (await b.get("/sitemap.xml")).text();
    const urls = [...xml.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1].replace(/&amp;/g, "&")).filter((u) => !/\.(png|jpe?g|webp)(\?|$)/.test(u));
    expect(urls.length).toBeGreaterThan(16);
    const titles = new Map<string, string>();
    const descriptions = new Map<string, string>();
    for (const u of urls) {
      const path = new URL(u).pathname + new URL(u).search;
      const { res, html } = await b.page(path);
      expect(res.status, path).toBe(200);
      const m = meta(html);
      expect(m.title.length, `${path} title "${m.title}"`).toBeLessThanOrEqual(60);
      expect(m.description.length, `${path} description "${m.description}"`).toBeGreaterThanOrEqual(70);
      expect(m.description.length, `${path} description "${m.description}"`).toBeLessThanOrEqual(160);
      expect(m.h1, `${path} h1 count`).toBe(1);
      expect(new URL(m.canonical).pathname + new URL(m.canonical).search, `${path} canonical`).toBe(path);
      expect(titles.get(m.title), `${path} has the same title as ${titles.get(m.title)}`).toBeUndefined();
      expect(descriptions.get(m.description), `${path} has the same description as ${descriptions.get(m.description)}`).toBeUndefined();
      titles.set(m.title, path);
      descriptions.set(m.description, path);
      expect(m.ld.some((x) => x["@type"] === "Organization"), `${path} organisation`).toBe(true);
      // Never a ticket count in what search engines see (owner's rule).
      expect(`${m.title} ${m.description}`, path).not.toMatch(/\b(tickets? (left|sold|remaining)|max(imum)? (entries|tickets)|odds)\b/i);
    }
  }, 120000);

  it("a competition page says Win …, its price, and has breadcrumbs", async () => {
    const b = new Browser(site.origin);
    const xml = await (await b.get("/sitemap.xml")).text();
    const comp = xml.match(/<loc>[^<]*(\/competitions\/[^<]+)<\/loc><image:image>/)?.[1];
    expect(comp).toBeTruthy();
    const m = meta((await b.page(comp!)).html);
    expect(m.title).toMatch(/^Win /);
    expect(m.description).toMatch(/a ticket\..*18\+ UK, free postal entry\.$/);
    expect(m.ld.find((x) => x["@type"] === "BreadcrumbList")?.itemListElement).toHaveLength(3);
  });

  it("searches and re-sorts are not separate search results; categories are", async () => {
    const b = new Browser(site.origin);
    const search = meta((await b.page("/competitions?q=cash")).html);
    expect(search.robots).toContain("noindex");
    const sorted = meta((await b.page("/competitions?type=instant&sort=price")).html);
    expect(new URL(sorted.canonical).search).toBe("?type=instant");
    expect(sorted.title).toContain("Instant Win Competitions");
  });

  it("private pages are kept out of the sitemap, and the FAQ carries its questions", async () => {
    const b = new Browser(site.origin);
    const xml = await (await b.get("/sitemap.xml")).text();
    for (const p of ["/account", "/checkout", "/basket", "/login", "/join", "/order/", "/payment/"]) expect(xml).not.toContain(`${site.origin}${p}`);
    const faq = meta((await b.page("/faq")).html);
    expect(faq.ld.find((x) => x["@type"] === "FAQPage")?.mainEntity.length).toBeGreaterThan(5);
  });

  it("guides answer the common questions with article and FAQ data, and are linked from every page", async () => {
    const b = new Browser(site.origin);
    const home = (await b.page("/")).html;
    expect(home).toContain('href="/guides"');
    expect(home).toContain('href="/about"');
    const index = (await b.page("/guides")).html;
    const slugs = [...index.matchAll(/href="\/guides\/([a-z0-9-]+)"/g)].map((m) => m[1]);
    expect(slugs.length).toBeGreaterThanOrEqual(5);
    for (const slug of slugs) {
      const { res, html } = await b.page(`/guides/${slug}`);
      expect(res.status, slug).toBe(200);
      const m = meta(html);
      expect(m.ld.find((x) => x["@type"] === "Article")?.headline, slug).toBeTruthy();
      expect(m.ld.find((x) => x["@type"] === "FAQPage")?.mainEntity.length, slug).toBeGreaterThan(0);
      expect(m.ld.find((x) => x["@type"] === "BreadcrumbList")?.itemListElement, slug).toHaveLength(3);
      expect(html, slug).toContain('data-testid="guide-summary"');
    }
    expect((await b.page("/guides/not-a-guide")).res.status).toBe(404);
  });

  it("the about page and the organisation data carry the company details", async () => {
    const b = new Browser(site.origin);
    const { html } = await b.page("/about");
    expect(html).toContain("company number 17496537");
    const org = meta(html).ld.find((x) => x["@type"] === "Organization");
    expect(org.legalName).toBe("GIMMEGIMMEPRIZES LTD");
    expect(org.identifier.value).toBe("17496537");
    expect(org.address.postalCode).toBe("BS11 0RJ");
  });

  it("the competition lists list their competitions, and the main ones explain themselves", async () => {
    const b = new Browser(site.origin);
    for (const path of ["/competitions", "/competitions?type=instant", "/competitions?type=draw"]) {
      const { html } = await b.page(path);
      const m = meta(html);
      expect(m.ld.find((x) => x["@type"] === "ItemList")?.itemListElement.length, path).toBeGreaterThan(0);
      expect(m.ld.find((x) => x["@type"] === "FAQPage"), path).toBeTruthy();
      expect(html, path).toContain('data-testid="category-about"');
    }
    expect((await b.page("/competitions?type=draw&sort=price")).html).not.toContain('data-testid="category-about"');
  });

  it("old addresses move for good to where the page is now", async () => {
    const b = new Browser(site.origin);
    for (const [from, to] of [["/cookies", "/legal/cookies"], ["/competition/pop-for-pennies", "/competitions/pop-for-pennies"], ["/free-postal-entry", "/free-entry"]]) {
      const res = await b.get(from);
      expect(res.status, from).toBe(301);
      expect(new URL(res.headers.get("location")!, site.origin).pathname, from).toBe(to);
    }
  });

  it("llms.txt stays empty until launch, like robots.txt", async () => {
    const res = await new Browser(site.origin).get("/llms.txt");
    expect(res.status).toBe(200);
    expect(await res.text()).toBe("");
  });

  it("stays closed to search engines until launch", async () => {
    const robots = await (await new Browser(site.origin).get("/robots.txt")).text();
    expect(robots).toBe("User-agent: *\nDisallow: /\n");
    expect(meta((await new Browser(site.origin).page("/")).html).robots).toBe("noindex, nofollow");
  });
});

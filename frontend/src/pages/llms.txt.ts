import type { APIRoute } from "astro";
import type { CompetitionSummary } from "../lib/types";
import { llmsText } from "../lib/llms";

/**
 * /llms.txt (llmstxt.org): a plain summary of the site for AI assistants, with links to the pages that
 * answer the questions people ask them. Same switch as robots.txt: empty until search indexing is on.
 * Never a ticket count, odds or anything about a player.
 */
export const GET: APIRoute = async ({ locals, site, url }) => {
  const base = (site ?? url).origin;
  const headers = { "Content-Type": "text/plain; charset=utf-8", "Cache-Control": "public, max-age=900" };
  if (import.meta.env.PUBLIC_SEARCH_INDEXING !== "on") return new Response("", { headers });
  let comps: CompetitionSummary[] = [];
  try {
    comps = (await locals.api.get<{ data: CompetitionSummary[] }>("/api/competitions?status=live")).data;
  } catch {
    // The API is down: the rest is still worth reading.
  }
  const body = llmsText(base, comps);
  return new Response(body, { headers });
};

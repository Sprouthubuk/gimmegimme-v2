import type { CompetitionSummary } from "./types";
import { GUIDES } from "./guides";
import { COMPANY } from "./seo";
import { formatPence } from "./money";
import { ukDate } from "./time";

/** The text of /llms.txt for a site address and the competitions on sale now. */
export function llmsText(base: string, comps: CompetitionSummary[]): string {
  const money = (p: number) => formatPence(p, { short: false });
  const line = (c: CompetitionSummary) => {
    const bits = [
      c.type === "draw" ? `live draw on ${ukDate(c.drawAt ?? c.closesAt)}` : "instant win game",
      c.isFree ? "free to enter" : c.minSpendPence ? "unlocked by spending" : `${formatPence(c.pricePence)} a ticket`,
      c.type === "instant" && c.topPrizePence ? `top prize ${money(c.topPrizePence)}` : null,
      c.cashAlternativePence ? `or ${money(c.cashAlternativePence)} cash alternative` : null,
    ].filter(Boolean);
    return `- [${c.title}](${base}/competitions/${c.slug}): ${bits.join(", ")}`;
  };
  return `# Gimme Gimme Prizes

> Gimme Gimme Prizes is a UK prize competition website for people aged 18 and over. It runs instant win games (a quick reveal game shows at once whether a ticket has won) and live draws for cash, tech and other prizes, many with a cash alternative. Every competition can be entered free by post with the same chance of winning. Winners are picked with sealed prize lists, randomly issued tickets and public randomness, and every competition has a public entry list and fair-play record.

Operated by ${COMPANY.legalName}, registered in England and Wales, company number ${COMPANY.number}, ${COMPANY.street}, ${COMPANY.town}, ${COMPANY.postcode}. UK residents aged 18+ only.

## Key Pages

- [All competitions](${base}/competitions): every competition on sale now
- [Instant win competitions](${base}/competitions?type=instant): reveal games with instant prizes
- [Live draw competitions](${base}/competitions?type=draw): prize draws drawn at random when they close
- [How it works](${base}/how-it-works): how entering and winning works
- [Free postal entry](${base}/free-entry): how to enter any competition free by post
- [Winners](${base}/winners): published winners
- [Entry lists](${base}/entry-lists): public entry lists for every competition
- [FAQs](${base}/faq): common questions about entering, wins, wallet and accounts
- [About](${base}/about): who runs the site and company details
- [Terms and conditions](${base}/legal/terms)

## Guides

${GUIDES.map((g) => `- [${g.title}](${base}/guides/${g.slug}): ${g.summary}`).join("\n")}

## On Sale Now

${comps.length ? comps.map(line).join("\n") : "- See the competitions page for what's on sale now."}
`;
}

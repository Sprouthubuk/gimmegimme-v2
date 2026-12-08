/**
 * Guides: plain-English articles that answer what UK players (and AI assistants) search for about
 * prize competitions. Every claim here must stay true of the site: if how something works changes,
 * change the guide. No ticket counts, no odds, no promises of winning, nothing that urges anyone to
 * play more. Facts about the law are linked to their GOV.UK source.
 */
export interface Guide {
  slug: string;
  /** Title Case; the page title adds " | Gimme Gimme Prizes" when it fits in 60 characters. */
  title: string;
  /** 70–155 characters. */
  description: string;
  /** One-line answer shown first (and read by AI assistants). */
  summary: string;
  sections: { h: string; p: string[] }[];
  faqs: { q: string; a: string }[];
  updated: string;
}

const GOV_CODE = "https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators";

export const GUIDES: Guide[] = [
  {
    slug: "are-prize-competitions-legal-uk",
    title: "Are Prize Competitions Legal In The UK?",
    description: "How UK prize draws and competitions work legally: the free entry route, why no gambling licence is needed, and the 2025 government code for operators.",
    summary: "Yes. UK prize draws are legal when they offer a free way to enter alongside paid entry, which is why they don't need a gambling licence under the Gambling Act 2005.",
    sections: [
      { h: "The Short Answer", p: [
        "Prize draws and competitions are legal in Great Britain. A draw where the winner is picked by chance would normally count as a lottery, but the Gambling Act 2005 treats it differently when there is a genuinely free way to enter. Because of that free entry route, prize draw operators do not need a gambling licence.",
        "That is why every Gimme Gimme competition can be entered free by post, with exactly the same chance of winning as a paid ticket.",
      ] },
      { h: "What Makes A Free Entry Route Fair", p: [
        "The free route has to be shown clearly before you pay, it must be no harder to use than paying, and it has to leave enough time for postal entries to arrive. A postal entry should get the same chance of winning as a paid one.",
        "Our free postal entry is explained on every competition page and in full on our Free Postal Entry page, including the address, what to write and how long to allow for post.",
      ] },
      { h: "The Government's Voluntary Code", p: [
        `In November 2025 the Department for Culture, Media and Sport published a Voluntary Code of Good Practice for Prize Draw Operators. It asks operators to be clear about how each draw works, give the free entry route proper prominence, keep players aged 18 and over, and offer safer play tools. You can read the code on GOV.UK: ${GOV_CODE}`,
      ] },
      { h: "How To Spot A Trustworthy Operator", p: [
        "Look for a registered UK company with its details on the site, a free entry route that's easy to find, published entry lists and winners, a clear way to check how winners were picked, and tools to set spending limits or take a break.",
      ] },
    ],
    faqs: [
      { q: "Do prize competitions need a gambling licence?", a: "Not when they offer a free entry route alongside paid entry. That route is what keeps a prize draw outside the Gambling Act 2005's rules for lotteries." },
      { q: "Can anyone enter?", a: "Gimme Gimme competitions are for UK residents aged 18 and over." },
      { q: "Is the free postal entry really the same chance?", a: "Yes. A postal entry gets a randomly chosen ticket number exactly like a paid ticket, appears in the entry list and is checked for instant wins in the same way." },
    ],
    updated: "2026-12-08",
  },
  {
    slug: "free-postal-entry-explained",
    title: "Free Postal Entry Explained",
    description: "How to enter UK prize competitions free by post: what to write, where to send it, how long to allow, and why it has the same chance of winning.",
    summary: "Send your details on a postcard or paper, one entry per envelope, so it arrives before the competition closes. It gets a random ticket number just like a paid entry.",
    sections: [
      { h: "Why Free Entry Exists", p: [
        "UK prize draws offer a free way to enter so that nobody has to pay to take part. A postal entry has exactly the same chance of winning as a paid ticket.",
      ] },
      { h: "What To Send", p: [
        "Write your full name, postal address, date of birth, the email address on your Gimme Gimme account, your phone number and the name of the competition on a postcard or a plain piece of paper. Put it in an envelope with a first or second class stamp and send it to GIMMEGIMMEPRIZES LTD, 57 Oakhanger Drive, Bristol, BS11 0RJ.",
        "One envelope is one entry in one competition. Entries sent by recorded or special delivery, or several in one envelope, aren't accepted.",
      ] },
      { h: "When It Needs To Arrive", p: [
        "Your entry must reach us before the competition closes, so allow at least 5 working days for post. We record when every envelope arrives.",
      ] },
      { h: "What Happens Next", p: [
        "Your entry gets a randomly chosen ticket number and appears in the competition's entry list like any other ticket. If the competition has instant wins, your ticket is checked straight away, and any cash or credit prize goes to your Winnings balance.",
        "You need a free account with the same email address. If your envelope arrives before you register, we keep it and enter it as soon as you do, while the competition is still open.",
      ] },
    ],
    faqs: [
      { q: "Does a postal entry have the same chance of winning?", a: "Yes. It gets a randomly chosen ticket number exactly like a paid entry." },
      { q: "Can I send several entries in one envelope?", a: "No. Each envelope is one entry in one competition." },
      { q: "How long should I allow for post?", a: "At least 5 working days. The entry must arrive before the competition closes." },
    ],
    updated: "2026-12-08",
  },
  {
    slug: "instant-win-vs-live-draw",
    title: "Instant Win Vs Live Draw Competitions",
    description: "Instant win competitions vs live draws: when you find out if you've won, how prizes are decided and which suits you. 18+ UK, free postal entry.",
    summary: "Instant wins tell you straight away if your ticket has won a prize. Live draws pick a winner at random from every ticket once the competition closes.",
    sections: [
      { h: "Instant Win Competitions", p: [
        "Every ticket plays a quick reveal game, such as a scratch card, spin the wheel or balloon pop. The winning ticket numbers are fixed before the first ticket is sold and sealed with a public fingerprint, so nobody can move them. Tickets are given out at random when you pay, and the game simply shows your result.",
        "Cash and site credit wins go straight to your wallet. Some instant win games also have an end prize, drawn from every ticket when the game closes.",
      ] },
      { h: "Live Draw Competitions", p: [
        "A live draw has one main prize, such as cash, tech or a hamper. Tickets sell until the closing time, the entry list is frozen, and a winner is picked completely at random using a public randomness source that anyone can check.",
        "Many live draws offer a cash alternative, so the winner can take money instead of the prize.",
      ] },
      { h: "Which Is Right For You?", p: [
        "Instant wins suit people who like finding out straight away. Live draws suit people who'd rather go for one bigger prize and watch the draw. Either way, set a budget you're comfortable with: our Safer Play tools let you set limits or take a break at any time.",
      ] },
    ],
    faqs: [
      { q: "When do I find out if I've won an instant win?", a: "Straight away. The reveal game shows your result as soon as your tickets are issued." },
      { q: "How is a live draw winner picked?", a: "At random from every ticket, using a public randomness source, once the competition closes. The result and the full draw record are published." },
      { q: "Do live draws have a cash alternative?", a: "Many do. Where there is one, it's shown on the competition card and page, and the winner can choose the cash instead of the prize." },
    ],
    updated: "2026-12-08",
  },
  {
    slug: "how-winners-are-picked",
    title: "How We Pick Winners Fairly",
    description: "How we pick winners: sealed instant win numbers, random tickets, live draws from a public randomness source and a fair-play record anyone can check.",
    summary: "Instant win numbers are sealed before sales start, tickets are issued at random, and live draws use a public randomness source. Every result has a record you can check.",
    sections: [
      { h: "Instant Wins Are Fixed Before Sales Start", p: [
        "Before the first ticket is sold, every instant prize is given its winning ticket number. The whole list is sealed with a public fingerprint, so it can't be changed later without everyone being able to see. The winning numbers are on the competition page from the start.",
      ] },
      { h: "Tickets Are Issued At Random", p: [
        "When you pay, your ticket numbers are chosen at random. Knowing the winning numbers never helps anyone get them.",
      ] },
      { h: "Live Draws Use Public Randomness", p: [
        "When a live draw closes, its entry list is frozen. The winner is picked using a public randomness source that was committed to in advance and that anyone can check, so nobody, including us, can choose the result.",
      ] },
      { h: "Check It Yourself", p: [
        "Every competition has a public entry list and a fair-play record. The record lets you check the sealed prize list, the entries and the draw in your own browser.",
      ] },
    ],
    faqs: [
      { q: "Can the winner be changed after the draw?", a: "No. The draw uses randomness committed to in advance, and the result is recorded on a fair-play record anyone can check." },
      { q: "Can I see who entered?", a: "Yes. Every competition's entry list is public from the first sale, with masked names." },
    ],
    updated: "2026-12-08",
  },
  {
    slug: "cash-alternatives-explained",
    title: "Cash Alternatives Explained",
    description: "What a cash alternative is in a UK prize competition, how much it is, and how to choose the cash instead of the prize if you win a Gimme Gimme live draw.",
    summary: "A cash alternative is a set amount of money a winner can take instead of the prize. Where a competition has one, the amount is shown on its card and page.",
    sections: [
      { h: "What It Is", p: [
        "Some live draws offer a cash alternative: a fixed amount of money the winner can choose instead of the prize. It's handy if you'd rather have the money, or if the prize isn't quite for you.",
      ] },
      { h: "Where To Find It", p: [
        "If a competition has a cash alternative, the amount is shown in a yellow box on its card and on the competition page, before you buy. If there's no box, the prize is the prize.",
      ] },
      { h: "If You Win", p: [
        "We'll get in touch after the draw and you tell us whether you'd like the prize or the cash alternative. The choice is yours.",
      ] },
    ],
    faqs: [
      { q: "Does every competition have a cash alternative?", a: "No. Only competitions that show a cash alternative amount on their card and page have one." },
      { q: "Is the cash alternative the same as the prize value?", a: "Not always. The cash amount is set for each competition and shown before you buy." },
    ],
    updated: "2026-12-08",
  },
  {
    slug: "how-to-choose-a-prize-competition",
    title: "How To Choose A UK Prize Competition",
    description: "A checklist for choosing a UK prize competition site you can trust: free entry, company details, public entry lists, checkable draws and safer play.",
    summary: "Choose operators that show their company details, make free entry easy to find, publish entry lists and winners, let you check draws and offer spending limits.",
    sections: [
      { h: "A Quick Checklist", p: [
        "Company details: a registered UK company name, number and address on the site. Ours are in the footer of every page.",
        "Free entry: a free postal route that's easy to find before you pay, with the same chance of winning.",
        "Openness: public entry lists, published winners and a way to check how each winner was picked.",
        "Clear prizes: the prize, the ticket price, the closing time and any cash alternative shown up front.",
        "Safer play: tools to set spending limits, take a break or exclude yourself, and an 18+ age check.",
      ] },
      { h: "Play Within Your Budget", p: [
        "Prize competitions should be fun. Decide what you're happy to spend before you start, and use the Safer Play tools in your account if you want a limit or a break.",
      ] },
    ],
    faqs: [
      { q: "How can I tell if a competition site is genuine?", a: "Check for registered company details, an easy free entry route, published entry lists and winners, and a way to verify draws." },
      { q: "Can I set a spending limit?", a: "Yes. In your account under Safer Play you can set limits, take a break or exclude yourself." },
    ],
    updated: "2026-12-08",
  },
];

export const guideBySlug = (slug: string | undefined) => GUIDES.find((g) => g.slug === slug);

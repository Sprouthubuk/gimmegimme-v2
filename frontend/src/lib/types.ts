// The API contract between the Astro front end and the Laravel backend.
// Every shape here is documented in docs/api.md. Money is always whole pence.
// Dates are ISO 8601 strings in UTC; the front end shows them in UK time.
import type { RevealOutcome, RevealTicket } from "../games/types";
import type { RevealContext } from "../games/arcade/games/types";

export type Pence = number;

export type CompetitionType = "instant" | "draw";
export type CompetitionStatus = "scheduled" | "live" | "sold_out" | "closed" | "drawn" | "ended";

export interface CompetitionSummary {
  id: string;
  slug: string;
  title: string;
  type: CompetitionType;
  status: CompetitionStatus;
  /** Reveal game id (shared/game-ids.json), instant wins only. */
  game: string | null;
  /** Player-facing label of the game, e.g. "Claw Machine". */
  gameLabel: string | null;
  skin: string;
  image: string;
  /** A 400px WebP copy for thumbnails (the original when there are no copies). */
  imageSmall: string;
  /** "url 400w, url 800w, url 1200w" for srcset, or null when there are no copies. */
  imageSrcset: string | null;
  pricePence: Pence;
  /** Free to enter (docs/free-entry.md): £0, one ticket each, claimed on the page with POST /competitions/{slug}/free-entry. */
  isFree: boolean;
  /** Spend to unlock (owner, 29 Nov 2026): a free competition that needs this much spent on tickets (real money) since it opened; null = none. */
  minSpendPence: Pence | null;
  /** Instant wins: the biggest prize value. Draws: the prize value. */
  topPrizePence: Pence | null;
  /** The cash a winner can take instead of the prize, or null. */
  cashAlternativePence: Pence | null;
  /** Shown under the price, e.g. "£50 cash alternative" or "2,516 wins". */
  subtitle: string | null;
  /** Rounded down; 100 only when it has actually sold out. */
  soldPercent: number;
  /** The most tickets there will ever be, how many are sold and how many are left (shown to players since 22 Nov 2026). */
  maxTickets: number;
  ticketsSold: number;
  ticketsLeft: number;
  /** The most tickets one person may hold; null when there's no limit. */
  maxPerPerson: number | null;
  /** Instant wins: how many instant prizes there are in total. Null for draws. */
  prizeCount: number | null;
  /** Instant wins with extra prizes added after launch (prize boost): how many, their value and when. Null otherwise. */
  boost: { addedCount: number; addedPence: Pence; addedAt: string } | null;
  /** Instant wins with an end prize: what is drawn at the close, and for how many winners. Null otherwise. */
  endPrize: { name: string; valuePence: Pence; count: number } | null;
  /** When entries open (status is "scheduled" until then), or null when it opened on publish. */
  opensAt: string | null;
  closesAt: string;
  drawAt: string | null;
  featured: boolean;
  tags: string[];
  /** Live draws with bundles: the featured ("Our Pick") bundle on sale now, or null. */
  featuredBundle: Bundle | null;
}

export interface PrizeTier {
  name: string;
  valuePence: Pence;
  type: "cash" | "site_credit" | "ticket_credit" | "physical" | "hunt_symbol";
  quantity: number;
  won: number;
  /** Prizes added after launch (prize boost): when they were added. Null for the original prizes. */
  addedAt: string | null;
}

/** One time Verity added instant prizes after launch (spec §17, VERITY-ADD-1): the public summary from its record. */
export interface BoostRecord {
  addition: number;
  reason: string;
  addedAt: string;
  beaconSource: string;
  beaconRound: number | null;
  beaconRandomness: string;
  /** Numbers left out: every ticket sold and every winning number when Verity committed to the round. */
  excludedCount: number;
  excludedHash: string;
  /** Tickets sold between the commit and the draw of the new numbers (left out too). */
  windowCount: number;
  tableHash: string;
  prizeCount: number;
  valuePence: Pence;
}

export interface CompetitionDetail extends CompetitionSummary {
  description: string;
  howToPlay: string | null;
  /** Tickets the signed-in player already holds (0 when signed out). */
  heldByMe: number;
  /** With a minimum spend: when counting started (the competition's opening), ISO. */
  spendFrom: string | null;
  /** With a minimum spend: what the signed-in player has spent since `spendFrom` (null when signed out or no minimum). */
  mySpendPence: Pence | null;
  /** Instant wins: one row per prize tier, biggest first. */
  prizes: PrizeTier[];
  /** Instant wins with an end prize, and draws: what is drawn, and for how many winners (one each). */
  endPrize: { name: string; valuePence: Pence; count: number } | null;
  /** Ticket quick-pick buttons, smallest first. */
  presets: number[];
  /** The button marked "Most popular", or null. */
  popularPreset: number | null;
  /** Fewest tickets in one order for this competition (1 unless set). */
  minTickets: number;
  /** Live draws: the "Buy X Get Y Free" bundles on sale now, smallest first. Empty when there are none. */
  bundles: Bundle[];
  /** Verity reference and public seed commitment. */
  verityRef: string | null;
  commitment: string | null;
  verifyUrl: string | null;
  /** Each time Verity added instant prizes after launch (prize boost), oldest first. Empty when none. */
  boostRecord: BoostRecord[];
  /** Prizes the site shows under a different name from Verity's record (`from` is Verity's name). Empty when none. */
  renamedPrizes: { from: string; to: string }[];
  /** A Mystery Hunt board (docs/mystery-hunt.md), or null when the competition isn't a hunt. */
  hunt: HuntBoard | null;
}

/**
 * A Mystery Hunt: each symbol found in the instant wins lets its finder pick a number 1 … boardSize. Verity sealed
 * which prize is behind each number before any ticket; `map` is null until the hunt ends and Verity reveals it.
 */
export interface HuntBoard {
  themeName: string | null;
  symbolName: string | null;
  symbolPlural: string | null;
  symbolImage: string | null;
  hashtag: string | null;
  facebookUrl: string | null;
  intro: string | null;
  boardColour: string | null;
  accentColour: string | null;
  /** Hours a finder has to pick a number; unclaimed symbols aren't won. */
  claimHours: number;
  boardSize: number;
  /** Symbols found so far, and how many of those weren't claimed in time. */
  found: number;
  notWon: number;
  /** Numbers opened so far: masked name ("Liam O."), and the prize behind each. */
  picks: { number: number; name: string; prizeName: string; valuePence: Pence; prizeType: "cash" | "ticket_credit"; pickedAt: string | null }[];
  /** The prizes hidden behind the numbers, and how many of each have been won. */
  prizes: { name: string; valuePence: Pence; type: "cash" | "ticket_credit"; quantity: number; won: number }[];
  /** Verity's fingerprint of the sealed map (SHA-256 of the hunt seed), and when it was sealed. */
  fingerprint: string | null;
  sealedAt: string | null;
  revealed: boolean;
  /** The whole map, once revealed: every number, its prize and whether it was won. */
  map: { number: number; prizeName: string; valuePence: Pence; status: "won" | "not_won" }[] | null;
}

export interface SiteInfo {
  salesOpen: boolean;
  minDepositPence: Pence;
  minCardPence: Pence;
  minWithdrawalPence: Pence;
  maxTopUpPence: Pence;
  featuredSlug: string | null;
  socials: { instagram: string | null; facebook: string | null };
  supportEmail: string | null;
  /** Meta Pixel ID from the admin; null when none is set (then nothing from Meta ever loads). */
  metaPixelId: string | null;
  /** Google Analytics 4 Measurement ID (G-…) set in the admin, or null. Loaded only after the visitor accepts cookies. */
  ga4Id: string | null;
  /** Gimme Box (lucky dip): null while the feature is off. `available` is false when fewer than two draws can go in. */
  gimmeBox: { available: boolean; chipsPence: Pence[]; minPence: Pence; maxPence: Pence; bonusPct: number } | null;
  /** Advent Calendar: null while the feature is off or outside December; `today` is the door that opens today (null after the 24th). */
  advent: { today: number | null } | null;
  /** Refer a Friend: null while the feature is off. */
  referrals: { rewardType: "tickets" | "credit"; rewardTickets: number; rewardCreditPence: Pence; minPurchasePence: Pence } | null;
}

export interface WalletBalances {
  depositPence: Pence;
  bonusPence: Pence;
  winningsPence: Pence;
  totalPence: Pence;
  withdrawablePence: Pence;
}

export interface Me {
  id: string;
  firstName: string;
  lastName: string;
  email: string;
  emailVerified: boolean;
  phone: string | null;
  dobVerified: boolean;
  /** ID check before the first withdrawal: verified, pending (being checked), rejected (send again, see idCheckNote) or needed. */
  idCheck: "verified" | "pending" | "rejected" | "needed";
  idCheckNote: string | null;
  address: { line1: string | null; line2: string | null; city: string | null; postcode: string | null };
  marketing: { email: boolean; sms: boolean; winNotifications: boolean };
  memberSince: string;
  wallet: WalletBalances;
  gamesWaiting: number;
  stats: { activeTickets: number; activeCompetitions: number; instantWins: number; totalWonPence: Pence; spentThisWeekPence: Pence };
  /** Why this account cannot play right now, or null. */
  playBlock: null | "staff" | "self_excluded" | "cool_off" | "on_hold" | "closed" | "under_18" | "no_date_of_birth" | "email_unverified";
}

export interface WalletTransaction {
  id: string;
  at: string;
  description: string;
  amountPence: Pence;
  direction: "in" | "out";
  bucket: "deposit" | "bonus" | "winnings";
}

export interface TicketGroup {
  competition: Pick<CompetitionSummary, "id" | "slug" | "title" | "type" | "image" | "imageSmall" | "imageSrcset" | "drawAt" | "closesAt" | "status">;
  orderNumber: string | null;
  /** A preview: the first 40 tickets plus every winning one. `ticketCount` is how many there are. */
  tickets: TicketRow[];
  ticketCount: number;
  toPlay: number;
  wonPence: Pence;
  status: "in_draw" | "to_play" | "won" | "no_win" | "drawn";
}

export interface TicketRow {
  number: number;
  won: boolean;
  played: boolean;
  prizeName: string | null;
}

/** GET /api/me/tickets/{order}/{competition}?page=: one order line's tickets, 500 a page. */
export interface TicketPage {
  competition: Pick<CompetitionSummary, "id" | "slug" | "title" | "type">;
  orderNumber: string;
  data: TicketRow[];
  total: number;
  page: number;
  perPage: number;
  hasMore: boolean;
}

export interface BasketLine {
  competitionId: string;
  /** Single tickets. Leave out (or 0) for a bundle line. */
  quantity: number;
  /** A "Buy X Get Y Free" bundle (live draws). The server works out its price and tickets. */
  bundleId?: number | null;
  /** Set when the line came from a Gimme Box: the server adds the box's bonus tickets while the line still matches it. */
  boxId?: string | null;
}

export type GimmeBoxMode = "surprise" | "big" | "most";

/** A box the server packed and priced. Only the player's own tickets and each draw's % sold: never a ticket count of a draw. */
export interface GimmeBox {
  id: string;
  mode: GimmeBoxMode;
  budgetPence: Pence;
  totalPence: Pence;
  /** Budget not spent: always less than one ticket of the cheapest draw in the box. */
  unusedPence: Pence;
  tickets: number;
  bonusTickets: number;
  /** The box's tickets are held until then. */
  expiresAt: string;
  lines: {
    competitionId: string; slug: string; title: string; image: string; imageSmall: string; imageSrcset: string | null;
    /** Instant-win lines are paid single tickets only, never a bonus; every box has at least one draw. */
    type: CompetitionType;
    soldPercent: number; unitPence: Pence; bundleId: number | null; bundleLabel: string | null; singles: number;
    paidQuantity: number; freeQuantity: number; bonusQuantity: number; tickets: number; linePence: Pence;
    /** Neutral note when the draw's promo ticket cap stops its bonus (never a number). */
    notice: string | null;
  }[];
  /** What to put in the basket. */
  basketLines: { competitionId: string; quantity: number; bundleId?: number; boxId: string }[];
}

export type ReferralStatus = "pending" | "missed" | "blocked" | "review" | "rewarded" | "capped" | "rejected" | "clawed_back";

export interface Voucher {
  id: number;
  tickets: number;
  status: "available" | "redeemed" | "expired" | "clawed_back";
  expiresAt: string;
  competition: { title: string; slug: string } | null;
}

export interface MyReferrals {
  code: string;
  link: string;
  stats: { invited: number; qualified: number; rewards: number; leftThisMonth: number; cap: number };
  rewardType: "tickets" | "credit";
  rewardTickets: number;
  rewardCreditPence: Pence;
  minPurchasePence: Pence;
  vouchers: Voucher[];
  friends: { name: string; status: ReferralStatus; joinedAt: string }[];
}

/** A bundle a live draw is selling now. Only what fits is sent; nothing about the ticket pool. */
export interface Bundle {
  id: number;
  label: string;
  paid: number;
  free: number;
  tickets: number;
  pricePence: Pence;
  /** free × ticket price. */
  savePence: Pence;
  /** The admin's featured bundle: badged "Our Pick" and preselected. */
  ourPick: boolean;
}

export interface PricedLine {
  competitionId: string;
  slug: string;
  title: string;
  image: string;
  imageSmall: string;
  imageSrcset: string | null;
  type: CompetitionType;
  /** Tickets on the line: paid + free. */
  quantity: number;
  bundleId: number | null;
  bundleLabel: string | null;
  paidQuantity: number;
  freeQuantity: number;
  unitPence: Pence;
  linePence: Pence;
  minQuantity: number;
  /** Extra tickets from a Gimme Box, already inside `quantity`. */
  bonusQuantity: number;
  source: "gimme_box" | null;
  gimmeBoxId: string | null;
  problem: string | null;
  /** Neutral note that doesn't stop checkout, e.g. a Gimme Box bonus the draw's promo cap no longer allows. */
  notice: string | null;
  /** The next bundle up, for "Upgrade to … for +£X". */
  upgrade: { bundleId: number; label: string; tickets: number; freeQuantity: number; extraPence: Pence } | null;
}

export interface PricedBasket {
  lines: PricedLine[];
  totalPence: Pence;
  ticketCount: number;
  promo: { code: string; discountPence: Pence } | null;
  /** What the wallet would pay if the player chooses wallet. */
  walletCanPayPence: Pence;
  walletCovers: boolean;
  problems: string[];
}

export type OrderStatus = "created" | "pending_payment" | "paid" | "failed" | "cancelled" | "expired" | "refunded";

export interface OrderView {
  number: string;
  status: OrderStatus;
  needsAttention: boolean;
  totalPence: Pence;
  cardPence: Pence;
  walletPence: Pence;
  /** What Meta is told the order was worth: real money only (card, deposit, winnings), never bonus credit. */
  trackValuePence: Pence;
  paidAt: string | null;
  lines: { competitionId: string; slug: string; title: string; image: string; imageSmall: string; imageSrcset: string | null; type: CompetitionType; quantity: number; paidQuantity: number; freeQuantity: number; bundleLabel: string | null; tickets: number[]; drawAt: string | null }[];
  /** Instant-win tickets in this order not yet revealed. */
  toPlay: number;
}

export interface CheckoutResult {
  order: { number: string; status: OrderStatus };
  next: "play" | "redirect" | "attention";
  redirectUrl: string | null;
}

export interface PlayResult {
  /** Each ticket also links to its competition's fairness record (`/verify/{ref}`), or null. */
  outcome: RevealOutcome & { tickets: readonly (RevealTicket & { proofUrl: string | null })[] };
  context: RevealContext;
}

export interface InstantWinnerRow {
  id: string;
  name: string;
  prizeName: string;
  valuePence: Pence;
  game: string | null;
  gameLabel: string | null;
  competitionTitle: string;
  at: string;
}

export interface DrawWinnerRow {
  id: string;
  name: string;
  prizeName: string;
  competitionTitle: string;
  ticketNumber: number | null;
  at: string;
  videoUrl: string | null;
  verifyUrl: string | null;
}

/** A competition from the old site's archive (read-only; not a Verity record). */
export interface ArchiveCompetitionSummary {
  slug: string;
  title: string;
  type: "instant" | "draw";
  drawAt: string | null;
  image: string;
  imageSmall: string;
  imageSrcset: string | null;
}

/** A winner on the old site: the masked name it showed, and the ticket that won. */
/** A photo of a real winner, shown with their consent (`GET /api/winners/photos`, docs/winner-photos.md). */
export interface WinnerPhoto {
  id: string;
  image: string;
  imageSmall: string;
  imageSrcset: string | null;
  width: number;
  height: number;
  name: string;
  town: string | null;
  caption: string | null;
  prizeName: string;
  competitionTitle: string;
  competitionSlug: string | null;
  at: string | null;
}

/** A winner on the Winners page and home page (`GET /api/winners/wall`): their photo, or null for the Gimme Gimme graphic. */
export interface WinnerCard {
  id: string;
  kind: "draw" | "instant" | "previous";
  name: string;
  town: string | null;
  caption: string | null;
  prizeName: string;
  competitionTitle: string;
  competitionUrl: string | null;
  ticketNumber: number | null;
  at: string | null;
  verifyUrl: string | null;
  photo: { image: string; imageSmall: string; imageSrcset: string | null; width: number; height: number } | null;
}

export interface ArchiveWinnerRow {
  id: string;
  name: string;
  town: string | null;
  prizeName: string;
  valuePence: number;
  ticketNumber: number | null;
  at: string | null;
  competitionTitle: string | null;
  competitionSlug: string | null;
}

export interface EntryRow {
  ticket: number;
  name: string;
  source: "paid" | "postal" | "free";
  /** Instant wins: the prize this ticket won, or null. */
  prizeName: string | null;
}

/** One instant prize and its winning ticket number, public from publish. Won once that ticket is sold. */
export interface WinningNumberRow {
  ticket: number;
  prizeName: string;
  valuePence: Pence;
  type: "cash" | "site_credit" | "ticket_credit" | "physical" | "hunt_symbol";
  won: boolean;
  /** "Amy B." (or "Postal entrant" / "Anonymous") once won; null until then, and for a paid win its player hasn't played yet (up to an hour). */
  winnerName: string | null;
  wonAt: string | null;
  /** Prizes added after launch (prize boost): when. Null for the original prizes. */
  addedAt: string | null;
}

/** GET /api/competitions/{slug}/winning-numbers?show=all|won|left&q=&prize=&page= (100 a page, biggest prize first). */
export interface WinningNumbersPage {
  competition: CompetitionSummary;
  data: WinningNumberRow[];
  /** Every winning number in the competition, and how many are won. */
  total: number;
  won: number;
  /** Rows matching show and q. */
  matching: number;
  hasMore: boolean;
}

export interface Limits {
  weeklyDepositPence: Pence | null;
  pending: { weeklyDepositPence: Pence | null; appliesAt: string } | null;
  coolOffUntil: string | null;
  selfExcludedUntil: string | null;
  reminders: { sessionMinutes: number | null; weeklySummary: boolean };
}

export interface ApiError {
  message: string;
  errors?: Record<string, string[]>;
  code?: string;
}

/** GET /api/competitions/{slug}/live-draw: the live-stream draw screen. Verity draws; the screen only reveals. */
export interface LiveDrawWinner {
  place: number;
  ticketNumber: number | null;
  /** The same masked name as /winners ("Liam O."), or "Postal entrant". */
  name: string;
  prizeName: string;
}
export interface LiveDraw {
  competition: CompetitionSummary;
  /** not_open → open (selling) → waiting (closed, waiting for the drand round) → drawn; or void (no entries). */
  phase: "not_open" | "open" | "waiting" | "drawn" | "void";
  places: number;
  prizeName: string;
  /** The random number Verity committed to (null before one is planned, or off drand). */
  beacon: { source: string; round: number; at: string | null } | null;
  /** Empty until Verity has drawn. */
  winners: LiveDrawWinner[];
  drawnAt: string | null;
  /** The result has been published: shown everywhere, winners told and paid. Until then only the presenter sees it. */
  published: boolean;
  /** Asked with a valid presenter key (the admin's Live Draw Screen button): sees a held result and can publish it. */
  presenter: boolean;
  verifyUrl: string;
  serverTime: string;
}

/** One Advent Calendar door as the signed-in player sees it. What's behind it shows only once they've opened it. */
export interface AdventDoor {
  day: number;
  state: "today" | "opened" | "missed" | "locked";
  title: string | null;
  rewardPence: Pence | null;
  message: string | null;
}

/** GET /api/me/advent */
export interface AdventCalendar {
  year: number;
  today: number | null;
  /** False for an account that can't play (staff, under 18, email not confirmed, self-excluded, on a break). */
  canOpen: boolean;
  blockedReason: string | null;
  creditDays: number;
  doors: AdventDoor[];
}

/** POST /api/me/advent/{day}/open */
export interface AdventOpened {
  day: number;
  title: string;
  rewardPence: Pence;
  message: string | null;
  creditExpiresAt: string | null;
}

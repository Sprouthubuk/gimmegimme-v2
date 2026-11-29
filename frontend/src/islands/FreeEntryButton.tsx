import { useState } from "react";
import { api, errorText } from "../lib/api";
import { ukDateTime, ukDayMonth } from "../lib/time";
import { formatPence } from "../lib/money";
import { BLOCK_TEXT } from "./TicketPicker";

/**
 * A free-to-enter competition (docs/free-entry.md): one ticket each, claimed here. The server runs the same checks
 * as a purchase and issues the ticket through Verity; the order page then shows it (and plays any instant win).
 */
export interface FreeEntryProps {
  slug: string;
  type: "instant" | "draw";
  open: boolean;
  opensAt?: string | null;
  soldOut: boolean;
  salesOpen: boolean;
  signedIn: boolean;
  playBlock: string | null;
  heldByMe: number;
  /** Spend to unlock (owner, 29 Nov 2026): the minimum spend on tickets since `spendFrom`, and what this player has spent. */
  minSpendPence?: number | null;
  spendFrom?: string | null;
  mySpendPence?: number | null;
}

export default function FreeEntryButton(p: FreeEntryProps) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const page = `/competitions/${p.slug}`;
  const min = p.minSpendPence ?? 0;
  const spent = p.mySpendPence ?? 0;
  const since = p.spendFrom ? ukDayMonth(p.spendFrom) : null;
  const locked = min > 0 && p.signedIn && spent < min && p.heldByMe === 0;

  const blocked = !p.open ? (p.opensAt ? `Entries open ${ukDateTime(p.opensAt)}.` : "This competition isn't open for entries.")
    : p.soldOut ? "All the free tickets have gone."
    : !p.salesOpen ? "Entries open soon."
    : p.heldByMe > 0 ? min > 0 ? "You've got your ticket for this one. Good luck!" : "You've got your free ticket for this one. Good luck!"
    : p.playBlock ? BLOCK_TEXT[p.playBlock] ?? "You can't enter right now."
    : locked ? `Spend ${formatPence(min - spent)} more on tickets in any competition to unlock it.` : null;

  const claim = async () => {
    setBusy(true);
    setError(null);
    try {
      const r = await api<{ order: { number: string } }>(`/api/competitions/${encodeURIComponent(p.slug)}/free-entry`, { method: "POST", json: {} });
      window.location.href = `/order/${encodeURIComponent(r.order.number)}`;
    } catch (e) {
      setError(errorText(e));
      setBusy(false);
    }
  };

  return (
    <div className="card card-hot card-p stack g12 gg-rise gg-d4" data-testid="free-entry">
      {min > 0 ? (
        <>
          <div className="row between" style={{ alignItems: "baseline" }}>
            <span className="eyebrow">Spend To Unlock</span>
            <span className="d ny" style={{ fontSize: 34, lineHeight: 1 }}>{formatPence(min)}</span>
          </div>
          <p className="p" style={{ margin: 0 }} data-testid="unlock-rule">Spend {formatPence(min)} on tickets{since ? ` since ${since}` : ""} to unlock one ticket in this {p.type === "instant" ? "game" : "draw"}, at no extra cost.</p>
          {p.signedIn && p.heldByMe === 0 && (
            <div className="stack g8" data-testid="unlock-progress">
              <div className="bar" role="progressbar" aria-label="Spend towards unlocking" aria-valuemin={0} aria-valuemax={min} aria-valuenow={Math.min(spent, min)}><div style={{ width: `${Math.min(100, Math.round((spent / min) * 100))}%` }} /></div>
              <span className="hint">{spent >= min ? "Unlocked!" : `${formatPence(spent)} of ${formatPence(min)} spent`}</span>
            </div>
          )}
        </>
      ) : (
        <>
          <div className="row between" style={{ alignItems: "baseline" }}>
            <span className="eyebrow">Free To Enter</span>
            <span className="d ny" style={{ fontSize: 34, lineHeight: 1 }}>FREE</span>
          </div>
          <p className="p" style={{ margin: 0 }}>One free ticket per person{p.type === "instant" ? ", and you'll see straight away if it's won." : ". Good luck in the draw!"}</p>
        </>
      )}
      {blocked ? (
        <span className="btn btn-o btn-lg" aria-disabled="true" data-testid="free-entry-blocked">{p.heldByMe > 0 ? "You're In" : p.soldOut ? "All Gone" : locked ? "Locked" : "Unavailable"}</span>
      ) : p.signedIn ? (
        <button type="button" className="btn btn-y btn-lg gg-cta" onClick={claim} disabled={busy} data-testid="claim-free">{busy ? "Getting Your Ticket…" : min > 0 ? "Claim My Ticket" : "Claim My Free Ticket"}</button>
      ) : (
        <a className="btn btn-y btn-lg gg-cta" href={`/join?next=${encodeURIComponent(page)}`} data-testid="claim-free">{min > 0 ? "Join To Unlock" : "Join Free To Claim"}</a>
      )}
      {blocked && <p className="hint" style={{ margin: 0 }}>{blocked}</p>}
      {!p.signedIn && !blocked && <p className="hint" style={{ margin: 0 }}>Already a member? <a href={`/login?next=${encodeURIComponent(page)}`}>Sign in</a></p>}
      {error && <p className="err" role="alert" style={{ margin: 0 }}>{error}</p>}
    </div>
  );
}

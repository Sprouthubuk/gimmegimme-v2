// The Advent Calendar (docs/advent-calendar.md): 24 doors, one opens each UK day from 1 to 24 Dec.
// Every player gets the same set ticket credit behind the same door; the server decides and pays it
// (POST /api/me/advent/{day}/open). This only shows the calendar and plays the opening.
//
// `AdventCalendar` is the full page (/account/advent). `AdventPopup` shows it once a day to a signed-in
// player who hasn't opened today's door yet, after the cookie choice, never over checkout or a payment.
import { useEffect, useRef, useState } from "react";
import { api, errorText } from "../lib/api";
import { formatPence } from "../lib/money";
import { readConsent, trackCustom } from "../lib/consent";
import type { AdventCalendar as Calendar, AdventDoor, AdventOpened } from "../lib/types";
import "../styles/advent.css";

const SKINS = ["pk", "cy", "ye", "pu"] as const;
const skinFor = (day: number) => SKINS[(day * 7 + Math.floor(day / 3)) % SKINS.length];
const SEEN_KEY = "gg_advent_seen";
const ukToday = () => new Date().toLocaleDateString("en-CA", { timeZone: "Europe/London" });

function Confetti() {
  const bits = Array.from({ length: 36 }, (_, i) => i);
  return (
    <div className="adv-confetti" aria-hidden="true">
      {bits.map((i) => (
        <i key={i} style={{ "--x": `${(i * 37) % 100}%`, "--d": `${(i % 9) * 0.06}s`, "--r": `${(i * 53) % 360}deg`, "--c": ["#FF2DAA", "#FFF23A", "#22E6FF", "#FFFFFF", "#B26BFF"][i % 5] } as React.CSSProperties} />
      ))}
    </div>
  );
}

function Door({ d, busy, onOpen, onPeek }: { d: AdventDoor; busy: boolean; onOpen: () => void; onPeek: () => void }) {
  const open = d.state === "opened";
  const label = d.state === "today" ? `Open door ${d.day}` : open ? `Door ${d.day}: ${d.rewardPence ? formatPence(d.rewardPence) + " ticket credit" : d.title}` : d.state === "missed" ? `Door ${d.day}: missed` : `Door ${d.day}: opens on ${d.day} December`;
  return (
    <button type="button" className={`adv-door adv-${skinFor(d.day)} is-${d.state}${busy ? " is-busy" : ""}`} aria-label={label}
      onClick={d.state === "today" ? onOpen : d.state === "locked" ? onPeek : undefined} disabled={busy || d.state === "missed"}>
      <span className="adv-in">
        {open ? <><b className="adv-amt">{d.rewardPence ? formatPence(d.rewardPence) : "★"}</b><small>{d.rewardPence ? "credit" : d.title}</small></> : null}
      </span>
      <span className="adv-front">
        <span className="adv-rib" aria-hidden="true" />
        <span className="adv-num">{d.day}</span>
        {d.state === "today" && <span className="adv-tag">Open Me!</span>}
        {d.state === "missed" && <span className="adv-tag adv-tag-dim">Missed</span>}
      </span>
    </button>
  );
}

function Reveal({ r, creditDays, onClose }: { r: AdventOpened; creditDays: number; onClose: () => void }) {
  const btn = useRef<HTMLAnchorElement>(null);
  useEffect(() => { btn.current?.focus(); }, []);
  return (
    <div className="adv-reveal" role="dialog" aria-modal="true" aria-labelledby="adv-won">
      <Confetti />
      <div className="adv-card">
        <div className="eyebrow">Door {r.day}</div>
        <div className="d adv-title">{r.title}</div>
        {r.rewardPence > 0 ? (
          <>
            <div id="adv-won" className="d adv-big ny">{formatPence(r.rewardPence)}</div>
            <p className="p">Ticket credit is in your wallet now. Use it on any competition within {creditDays} days.</p>
          </>
        ) : <div id="adv-won" className="d adv-big ny">Merry Christmas!</div>}
        {r.message && <p className="p adv-msg">{r.message}</p>}
        <div className="stack g8" style={{ marginTop: 18 }}>
          <a ref={btn} className="btn btn-y" href="/competitions">Use It Now</a>
          <button type="button" className="btn btn-o" onClick={onClose}>Back To The Calendar</button>
        </div>
        <p className="hint" style={{ marginTop: 12 }}>Come back tomorrow for the next door.</p>
      </div>
    </div>
  );
}

export function AdventCalendar({ initial, compact = false, bare = false, onDone }: { initial?: Calendar | null; compact?: boolean; /** The page already has the title. */ bare?: boolean; onDone?: () => void }) {
  const [cal, setCal] = useState<Calendar | null>(initial ?? null);
  const [busy, setBusy] = useState<number | null>(null);
  const [won, setWon] = useState<AdventOpened | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (cal) return;
    api<Calendar>("/api/me/advent").then(setCal).catch((e) => setError(errorText(e)));
  }, [cal]);

  async function open(day: number) {
    setError(null); setNote(null); setBusy(day);
    try {
      const r = await api<AdventOpened>(`/api/me/advent/${day}/open`, { method: "POST" });
      setCal((c) => c && { ...c, doors: c.doors.map((d) => (d.day === day ? { ...d, state: "opened", title: r.title, rewardPence: r.rewardPence, message: r.message } : d)) });
      trackCustom("AdventDoorOpened", { day });
      // Let the door swing open before the prize shows.
      const still = typeof matchMedia === "function" && matchMedia("(prefers-reduced-motion: reduce)").matches;
      setTimeout(() => setWon(r), still ? 0 : 750);
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(null);
    }
  }

  if (!cal) return <div className="adv"><p className="p" style={{ textAlign: "center", padding: 24 }}>{error ?? "Unwrapping the calendar…"}</p></div>;
  const today = cal.doors.find((d) => d.day === cal.today);
  const got = cal.doors.reduce((s, d) => s + (d.rewardPence ?? 0), 0);

  return (
    <div className={`adv${compact ? " adv-compact" : ""}${bare ? " adv-bare" : ""}`}>
      <div className="adv-snow" aria-hidden="true" />
      <div className="adv-head">
        <div className="eyebrow" style={{ color: "#FFF23A" }}>Gimme’s</div>
        <div className="d adv-h"><span className="np">Advent</span> Calendar</div>
        <p className="p adv-sub">
          {cal.today === null ? "That’s all 24 doors. Merry Christmas from all at Gimme Gimme!"
            : today?.state === "today" ? <>Door <b style={{ color: "#fff" }}>{cal.today}</b> is ready. Tap it to see what’s inside!</>
            : "You’ve opened today’s door. A new one opens at midnight."}
        </p>
      </div>
      {!cal.canOpen && cal.blockedReason && <p className="adv-note" role="status">{cal.blockedReason}</p>}
      {note && <p className="adv-note" role="status">{note}</p>}
      {error && <p className="adv-note adv-err" role="alert">{error}</p>}
      <div className="adv-grid">
        {cal.doors.map((d) => (
          <Door key={d.day} d={cal.canOpen ? d : { ...d, state: d.state === "today" ? "locked" : d.state }} busy={busy === d.day}
            onOpen={() => open(d.day)} onPeek={() => setNote(`No peeking! Door ${d.day} opens on ${d.day} December.`)} />
        ))}
      </div>
      <p className="adv-foot">
        {got > 0 ? <>You’ve found <b>{formatPence(got)}</b> so far. </> : null}
        Same credit behind each door for everyone. No purchase needed. 18+. Credit lasts {cal.creditDays} days. <a href="/terms" className="tap">Terms</a>
      </p>
      {won && <Reveal r={won} creditDays={cal.creditDays} onClose={() => { setWon(null); onDone?.(); }} />}
    </div>
  );
}

/** Once a day, for a signed-in player with today's door still shut. */
export function AdventPopup() {
  const [cal, setCal] = useState<Calendar | null>(null);
  const [show, setShow] = useState(false);
  const closeBtn = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    let seen: string | null = null;
    try { seen = localStorage.getItem(SEEN_KEY); } catch { /* storage off: show it */ }
    if (seen === ukToday()) return;
    let tries = 0;
    // Wait for the cookie choice so the banner is never hidden behind the calendar.
    const start = () => {
      if (!readConsent() && tries++ < 120) { setTimeout(start, 1000); return; }
      api<Calendar>("/api/me/advent").then((c) => {
        if (c.canOpen && c.doors.some((d) => d.state === "today")) { setCal(c); setShow(true); }
      }).catch(() => { /* off or signed out: nothing to show */ });
    };
    const t = setTimeout(start, 1200);
    return () => clearTimeout(t);
  }, []);

  useEffect(() => {
    if (!show) return;
    closeBtn.current?.focus();
    const esc = (e: KeyboardEvent) => { if (e.key === "Escape") close(); };
    document.addEventListener("keydown", esc);
    document.documentElement.style.overflow = "hidden";
    return () => { document.removeEventListener("keydown", esc); document.documentElement.style.overflow = ""; };
  }, [show]);

  function close() {
    try { localStorage.setItem(SEEN_KEY, ukToday()); } catch { /* fine */ }
    setShow(false);
  }

  if (!show || !cal) return null;
  return (
    <div className="adv-pop" role="dialog" aria-modal="true" aria-label="Gimme’s Advent Calendar" onClick={(e) => { if (e.target === e.currentTarget) close(); }}>
      <div className="adv-pop-in">
        <button ref={closeBtn} type="button" className="adv-x" aria-label="Close the calendar" onClick={close}>×</button>
        <AdventCalendar initial={cal} compact onDone={close} />
      </div>
    </div>
  );
}

export default AdventCalendar;

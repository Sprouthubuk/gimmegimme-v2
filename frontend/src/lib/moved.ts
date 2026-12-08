// Old addresses (the previous site, common guesses) that search engines and old links still use:
// moved for good (301) to where the page lives now. Search Console flagged /cookies and /competition/… as 404s.
const MOVED: Record<string, string> = {
  "/cookies": "/legal/cookies", "/cookie-policy": "/legal/cookies", "/terms": "/legal/terms", "/terms-and-conditions": "/legal/terms",
  "/privacy": "/legal/privacy", "/privacy-policy": "/legal/privacy", "/complaints": "/legal/complaints",
  "/free-postal-entry": "/free-entry", "/postal-entry": "/free-entry", "/faqs": "/faq", "/about-us": "/about",
  "/how-to-play": "/how-it-works", "/instant-wins": "/competitions?type=instant", "/live-draws": "/competitions?type=draw",
};
export function movedTo(path: string): string | null {
  const p = path.length > 1 ? path.replace(/\/+$/, "") : path;
  if (MOVED[p.toLowerCase()]) return MOVED[p.toLowerCase()];
  const comp = p.match(/^\/competition\/([^/]+)$/);
  return comp ? `/competitions/${comp[1]}` : null;
}


# Advent Calendar

Owner, 30 Nov 2026. A door a day from 1 to 24 December (UK days) for signed-in players.

- **Off by default.** Admin → Settings → Advent Calendar switches it on (`feature_advent`) and sets how long door credit
  lasts (`advent_credit_days`, 7). Never switch it on in a migration or seeder.
- **Doors** are `advent_doors` (one row per year and day), edited in Admin → Competitions → Advent Calendar: a title, the
  ticket credit behind the door and an optional message. The 2026 doors come with the migration (£6.10 at most per player).
  A door's reward can't change once anyone has opened it, and doors aren't deleted.
- **Same for everyone.** Every player gets the same credit behind the same door: no chance, no draw and no purchase, so it
  is a free gift, not a prize competition. Don't add random rewards, prizes needing payment or anything Verity would have to draw.
- **Opening** is `App\Services\Advent::open` only: today's door only (a missed day stays missed), the play check's
  account rules first (`PlayCheck::block`: staff, under 18, email not confirmed, self-excluded, on a break, on hold, closed),
  then one `advent_opens` row per player and door and the credit paid to the bonus balance with an expiry, reference
  `advent:{year}:{day}:{user}`, so it pays once.
- **On the site** (`src/islands/AdventCalendar.tsx`): /account/advent, a link in the account menu, and a pop-up once a day
  (UK date, remembered in the browser) for a signed-in player whose door is still shut. The pop-up waits for the cookie
  choice and never shows on checkout, order, payment, live-draw or sign-in pages.
- **Terms**: the Advent Calendar clause in the Terms (Admin → Pages) must be in place before switching it on.

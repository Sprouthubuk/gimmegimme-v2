# Winner Photos (owner, 4 Dec 2026)

Photos of real winners on the Winners page (a gallery at the top) and the home page ("Real Winners", only when there's
at least one photo).

## Adding one (Admin → Competitions → Winner Photos → Add winner photo)

1. **Winner**: pick the win. The list holds only real wins: Verity's draw winners (once the result is published, never
   while it's held for the live reveal) and instant winners with an open account, plus winners from the old site's archive.
   One photo per win. The prize, its value, the competition and the date are copied from the win; nobody types them.
2. **Photo**: JPG, PNG or WebP, cropped or turned in the uploader. It's uploaded to the private disk, then
   `App\Support\WinnerPhotos::process` turns it the right way up, shrinks it to 2000px wide at most and saves a fresh
   JPEG on the public disk (`winners/…`), so the location and camera details a phone photo carries never go public.
   The upload is deleted. Smaller WebP copies are made for the page (`PictureSizes`).
3. **Name shown**: first name and surname initial by default (the old site's masked name for archive winners);
   town and a short caption are optional.
4. **Consent**: the box "The winner agreed to this photo and name being shown on our website and social media" must be
   ticked, with a note of how they agreed. The admin and time are kept with the photo. A photo without consent is never
   shown (the model refuses to publish it).
5. **Show on the site**: on or off at any time from the list. Deleting removes the files too (a winner can ask).

Every add, change, show/hide and delete is in the admin log (`winner_photo.*`).

## API

`GET /api/winners/photos?limit=` (docs/api.md): published photos with consent, newest win first, without consent notes
or account ids.

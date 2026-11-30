<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\HuntTheme;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The Great Sprout Hunt (owner, 30 Nov 2026; docs/mystery-hunt.md), created as a DRAFT with its theme: nothing goes on
 * sale. Add the picture and the sprout artwork in the admin, check the hunt preview, then publish (Verity seals the map
 * then). 50p, 1,200 tickets, no limit per person (stored as all 1,200, as the admin does), 42 instant wins (12 Lucky Sprouts and 30 × £1 ticket credit), two
 * £20 end prizes: a £335 prize fund at most against £600 if it sells out. Safe to run again: skipped if the web address exists.
 */
class SproutHuntDraft extends Command
{
    protected $signature = 'gimme:sprout-hunt-draft {--closes= : Closing date and time, UK time, e.g. "2026-12-20 20:00"} {--facebook= : The Facebook group link}';

    protected $description = 'Create The Great Sprout Hunt (a Mystery Hunt) and its theme as a draft';

    public const SLUG = 'great-sprout-hunt';

    /** name, value (p), quantity, type: the instant wins (the sprouts are the hunt symbol, worth £0 themselves) */
    public const INSTANT = [['Lucky Sprout', 0, 12, 'hunt_symbol'], ['£1 Ticket Credit', 100, 30, 'ticket_credit']];

    /** name, type, value (p), quantity: behind the 12 numbers on the board, all cash */
    public const HIDDEN = [['£100 Golden Sprout', 'cash', 10000, 1], ['£50 Silver Sprout', 'cash', 5000, 1], ['£25 Bronze Sprout', 'cash', 2500, 1],
        ['£15 Sprout Bauble', 'cash', 1500, 2], ['£10 Sprout Bonbon', 'cash', 1000, 5], ['£5 Mini Sprout', 'cash', 500, 2]];

    public function handle(): int
    {
        if (! $this->option('closes')) {
            $this->error('Give the closing time: --closes="2026-12-20 20:00" (UK time).');

            return self::FAILURE;
        }
        $closes = CarbonImmutable::parse((string) $this->option('closes'), 'Europe/London')->utc();
        if ($closes->isPast()) {
            $this->error('The closing time is in the past.');

            return self::FAILURE;
        }
        if (Competition::query()->where('slug', self::SLUG)->exists()) {
            $this->line('skip  The Great Sprout Hunt (already exists)');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($closes) {
            $theme = HuntTheme::query()->firstOrCreate(['name' => 'Great Sprout Hunt'], [
                'symbol_name' => 'Lucky Sprout', 'symbol_plural' => 'Lucky Sprouts', 'hashtag' => '#SproutHunt',
                'facebook_url' => $this->option('facebook') ?: null, 'board_colour' => '#0F3D1E', 'accent_colour' => '#FFD23F',
                'intro' => 'Twelve Lucky Sprouts are hidden in the instant wins. Find one and pick a number on the board: there’s cash behind every one, up to £100.',
            ]);
            $c = Competition::query()->create([
                'slug' => self::SLUG, 'title' => 'The Great Sprout Hunt', 'type' => 'instant', 'game' => 'scratch_card', 'skin' => 'christmas',
                'price_pence' => 50, 'max_tickets' => 1200, 'max_per_person' => 1200, 'min_tickets' => 1, 'presets' => [2, 5, 10, 20],
                'closes_at' => $closes, 'end_prize_name' => 'Final Festive Twenty', 'end_prize_value_pence' => 2000, 'end_prize_count' => 2, 'end_prize_type' => 'site_credit',
                'hunt_theme_id' => $theme->id, 'hunt_claim_hours' => 48, 'subtitle' => '42 instant wins · 12 Lucky Sprouts',
                'description' => "Nobody wants sprouts at Christmas. These ones are different.\n\n"
                    .'12 Lucky Sprouts are hidden in the instant wins. Find one and pick a number on the Hunt Board: behind every number is cash, '
                    .'£100, £50, £25, 2 × £15, 5 × £10 or 2 × £5. Which prize is behind which number was sealed by Verity before a single ticket was sold, '
                    ."and the whole map is published when the hunt ends.\n\n"
                    ."Plus 30 × £1 ticket credit instant wins, and two Final Festive Twenties (£20 each) drawn at the close.\n\n"
                    ."You have 48 hours to claim a sprout. One not claimed in time isn't won. Cash goes to your winnings; credit is ticket credit and expires.",
            ]);
            foreach (self::INSTANT as $i => [$name, $value, $qty, $type]) {
                $c->prizes()->create(['name' => $name, 'value_pence' => $value, 'quantity' => $qty, 'type' => $type, 'sort' => $i]);
            }
            foreach (self::HIDDEN as $i => [$name, $type, $value, $qty]) {
                $c->huntPrizes()->create(['name' => $name, 'type' => $type, 'value_pence' => $value, 'quantity' => $qty, 'sort' => $i]);
            }
        });
        $this->info('draft The Great Sprout Hunt');
        $this->line('Add the picture (and the sprout artwork in Hunt Themes), check the Mystery Hunt preview, then publish.');

        return self::SUCCESS;
    }
}

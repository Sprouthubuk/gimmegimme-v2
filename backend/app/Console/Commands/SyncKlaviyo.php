<?php

namespace App\Console\Commands;

use App\Tracking\Klaviyo;
use Illuminate\Console\Command;

class SyncKlaviyo extends Command
{
    protected $signature = 'gimme:klaviyo-sync';

    protected $description = 'Keep Klaviyo in step with who may be emailed (EmailAudience), and send their paid ticket orders as events.';

    public function handle(Klaviyo $klaviyo): int
    {
        $r = $klaviyo->sync();
        if (array_sum($r) > 0) {
            $this->info("Klaviyo: {$r['subscribed']} subscribed, {$r['unsubscribed']} unsubscribed, {$r['orders']} order(s) sent.");
        }

        return self::SUCCESS;
    }
}

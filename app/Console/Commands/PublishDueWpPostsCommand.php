<?php

namespace App\Console\Commands;

use App\Services\WpDueScheduledPostPublisher;
use Illuminate\Console\Command;

class PublishDueWpPostsCommand extends Command
{
    protected $signature = 'wp:publish-due';

    protected $description = 'Pasa a publish las entradas WP con post_status=future y fecha GMT vencida';

    public function handle(WpDueScheduledPostPublisher $publisher): int
    {
        $n = $publisher->publishDuePosts();
        $this->info("Publicadas {$n} entrada(s) programada(s) vencida(s).");

        return self::SUCCESS;
    }
}
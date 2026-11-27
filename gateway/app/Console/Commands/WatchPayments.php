<?php

namespace App\Console\Commands;

use App\Payments\PaymentWatcher;
use Illuminate\Console\Command;
use Throwable;

/** Runs the payment watcher in a loop (or once with --once). */
class WatchPayments extends Command
{
    protected $signature = 'stablepay:watch {--once : Do a single pass and exit} {--interval=1 : Seconds between passes}';

    protected $description = 'Follow the chain and update invoices as payments arrive';

    private bool $running = true;

    public function handle(PaymentWatcher $watcher): int
    {
        $this->trap([SIGTERM, SIGINT], fn () => $this->running = false);
        do {
            try {
                $result = $watcher->tick();
                if ($result['payments'] || $result['updated'] || $result['reorg_from'] !== null) {
                    $this->line(sprintf(
                        'block %d: %d new payment(s), %d invoice(s) updated%s',
                        $result['head'], $result['payments'], $result['updated'],
                        $result['reorg_from'] !== null ? ", reorganisation from block {$result['reorg_from']}" : '',
                    ));
                }
            } catch (Throwable $exception) {
                // Keep watching: an unreachable node or a transient error must not stop payments.
                $this->error($exception->getMessage());
            }
            if ($this->option('once')) {
                break;
            }
            sleep((int) $this->option('interval'));
        } while ($this->running);

        return self::SUCCESS;
    }
}

<?php

namespace App\Payments;

use App\Chain\ChainClient;
use App\Jobs\SweepInvoice;
use App\Models\Invoice;
use App\Models\Payment;
use App\Webhooks\EventRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Follows the chain and keeps invoices in step with what has been paid into their deposit
 * addresses. One call to tick() does one pass:
 *
 *  1. Detect reorganisations: compare the hashes of recently scanned blocks with the chain.
 *     If one changed, forget every payment from that block on and rescan from there.
 *  2. Scan new blocks for token transfers into the deposit addresses being watched.
 *  3. Re-evaluate affected invoices: count confirmations, settle, expire, emit events.
 */
final class PaymentWatcher
{
    public function __construct(
        private readonly ChainClient $chain,
        private readonly InvoiceEvaluator $evaluator,
        private readonly EventRecorder $events,
    ) {}

    /** @return array{head: int, scanned_to: int, reorg_from: int|null, payments: int, updated: int} */
    public function tick(): array
    {
        $head = $this->chain->blockNumber();
        $last = $this->lastScannedBlock();

        $forkBlock = $this->findReorg();
        $affected = [];
        if ($forkBlock !== null) {
            $affected = $this->rollBack($forkBlock);
            $last = min($last, $forkBlock - 1);
        }

        $newPayments = 0;
        if ($head > $last) {
            $to = min($head, $last + config('stablepay.blocks_per_scan'));
            [$newPayments, $touched] = $this->scan($last + 1, $to);
            $affected = array_unique([...$affected, ...$touched]);
            $last = $to;
        }

        $updated = $this->evaluate($head, $affected);

        return ['head' => $head, 'scanned_to' => $last, 'reorg_from' => $forkBlock, 'payments' => $newPayments, 'updated' => $updated];
    }

    private function lastScannedBlock(): int
    {
        $state = DB::table('watcher_state')->where('id', 1)->first();

        return $state ? (int) $state->last_block : config('stablepay.start_block') - 1;
    }

    private function saveLastScannedBlock(int $block): void
    {
        DB::table('watcher_state')->updateOrInsert(['id' => 1], ['last_block' => $block, 'updated_at' => now()]);
    }

    /** Lowest recently scanned block whose hash no longer matches the chain, or null. */
    private function findReorg(): ?int
    {
        $fork = null;
        $blocks = DB::table('scanned_blocks')->orderByDesc('number')->get();
        foreach ($blocks as $block) {
            if ($this->chain->blockHash((int) $block->number) === $block->hash) {
                break; // everything below an unchanged block is unchanged too
            }
            $fork = (int) $block->number;
        }

        return $fork;
    }

    /** @return list<string> ids of invoices that lost payments */
    private function rollBack(int $fromBlock): array
    {
        Log::warning("reorganisation detected: discarding payments from block {$fromBlock}");
        $invoiceIds = Payment::where('block_number', '>=', $fromBlock)->distinct()->pluck('invoice_id')->all();
        DB::transaction(function () use ($fromBlock) {
            Payment::where('block_number', '>=', $fromBlock)->delete();
            DB::table('scanned_blocks')->where('number', '>=', $fromBlock)->delete();
            $this->saveLastScannedBlock($fromBlock - 1);
        });

        return $invoiceIds;
    }

    /** @return array{0: int, 1: list<string>} new payment count and the invoices they belong to */
    private function scan(int $from, int $to): array
    {
        $watched = $this->watchedInvoices();
        $logs = $watched === [] ? [] : $this->chain->transfers(
            config('stablepay.token.address'), $from, $to, array_keys($watched),
        );
        $hashes = [$to => $this->chain->blockHash($to)];
        $created = 0;
        $touched = [];

        DB::transaction(function () use ($logs, $watched, $to, &$hashes, &$created, &$touched) {
            foreach ($logs as $log) {
                $invoice = $watched[$log->to] ?? null;
                if (! $invoice) {
                    continue;
                }
                $payment = Payment::firstOrCreate(
                    ['tx_hash' => $log->txHash, 'log_index' => $log->logIndex],
                    [
                        'invoice_id' => $invoice->id,
                        'block_number' => $log->blockNumber,
                        'block_hash' => $log->blockHash,
                        'from_address' => $log->from,
                        'amount' => $log->amount,
                        'after_expiry' => ! $invoice->status->isOpen() && ! $invoice->status->isSettled(),
                    ],
                );
                $created += $payment->wasRecentlyCreated ? 1 : 0;
                $touched[] = $invoice->id;
                $hashes[$log->blockNumber] = $log->blockHash;
            }
            foreach ($hashes as $number => $hash) {
                if ($hash !== null) {
                    DB::table('scanned_blocks')->updateOrInsert(['number' => $number], ['hash' => $hash]);
                }
            }
            DB::table('scanned_blocks')->where('number', '<', $to - config('stablepay.reorg_depth'))->delete();
            $this->saveLastScannedBlock($to);
        });

        return [$created, array_values(array_unique($touched))];
    }

    /**
     * Invoices whose deposit addresses are scanned: open ones, and recently closed ones so that
     * late or extra payments are still recorded.
     *
     * @return array<string, Invoice> keyed by deposit address
     */
    private function watchedInvoices(): array
    {
        $since = now()->subHours(config('stablepay.late_payment_window_hours'));

        return Invoice::query()
            ->whereIn('status', [InvoiceStatus::Pending, InvoiceStatus::PartiallyPaid])
            ->orWhere('updated_at', '>=', $since)
            ->get()
            ->keyBy('deposit_address')
            ->all();
    }

    /** Re-evaluates open invoices, invoices with payments still confirming, and `$extra`. */
    private function evaluate(int $head, array $extra): int
    {
        // A payment in block b has head - b + 1 confirmations.
        $confirmedUpTo = $head - config('stablepay.confirmations') + 1;
        $ids = Invoice::query()
            ->whereIn('status', [InvoiceStatus::Pending, InvoiceStatus::PartiallyPaid])
            ->pluck('id')
            ->merge(Payment::where('block_number', '>=', $confirmedUpTo)->pluck('invoice_id'))
            ->merge($extra)
            ->unique();

        $updated = 0;
        foreach (Invoice::with('merchant')->whereIn('id', $ids)->get() as $invoice) {
            $updated += $this->evaluateInvoice($invoice, $confirmedUpTo) ? 1 : 0;
        }

        return $updated;
    }

    private function evaluateInvoice(Invoice $invoice, int $confirmedUpTo): bool
    {
        // Summed in PHP with bcmath so the totals are exact whatever the database returns.
        $confirmed = '0';
        $pending = '0';
        foreach ($invoice->payments()->get(['amount', 'block_number']) as $payment) {
            if ($payment->block_number <= $confirmedUpTo) {
                $confirmed = Amount::add($confirmed, $payment->amount);
            } else {
                $pending = Amount::add($pending, $payment->amount);
            }
        }

        $evaluation = $this->evaluator->evaluate(
            $invoice->status,
            $invoice->amount,
            $invoice->amount_confirmed,
            Amount::add($invoice->amount_confirmed, $invoice->amount_pending),
            $confirmed,
            $pending,
            $invoice->expires_at,
            now(),
        );

        $changed = $evaluation->status !== $invoice->status
            || $confirmed !== $invoice->amount_confirmed
            || $pending !== $invoice->amount_pending;
        if (! $changed && $evaluation->events === []) {
            return false;
        }

        DB::transaction(function () use ($invoice, $evaluation, $confirmed, $pending) {
            $wasSettled = $invoice->status->isSettled();
            $invoice->fill([
                'status' => $evaluation->status,
                'amount_confirmed' => $confirmed,
                'amount_pending' => $pending,
                'paid_at' => $evaluation->status->isSettled() && ! $wasSettled ? now() : $invoice->paid_at,
            ])->save();
            foreach ($evaluation->events as $type) {
                $this->events->record($invoice, $type);
            }
            $hasUnswept = Amount::compare($confirmed, $invoice->swept_amount) > 0;
            if (config('stablepay.auto_sweep') && $hasUnswept && ($evaluation->status->isSettled() || in_array('invoice.late_payment', $evaluation->events, true))) {
                SweepInvoice::dispatch($invoice->id)->afterCommit();
            }
        });

        return true;
    }
}

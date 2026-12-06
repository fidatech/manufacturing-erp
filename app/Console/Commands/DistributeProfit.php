<?php

namespace App\Console\Commands;

use App\Exceptions\UserError;
use App\Services\ProfitService;
use Illuminate\Console\Command;

/**
 * Share the profit of every month that has ended between the shareholders, each month once.
 * Runs by itself every night: a month that was missed (no cron yet, the server was down on the 1st,
 * shares not set yet) is shared on the next run. --month=YYYY-MM shares one month only.
 */
class DistributeProfit extends Command
{
    protected $signature = 'profit:distribute {--month= : One month to share, YYYY-MM. Default: every ended month not shared yet}';

    protected $description = 'Add the net profit of each ended month to the shareholders\' accounts by their share';

    public function handle(): int
    {
        if ($month = $this->option('month')) {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                $this->error('The month must look like 2026-10.');

                return self::FAILURE;
            }
            if ($month >= now()->format('Y-m')) {
                $this->error('Only a month that has ended can be shared.');

                return self::FAILURE;
            }
            $months = [$month];
        } else {
            $months = self::endedMonths();
        }

        foreach ($months as $month) {
            if ($entry = ProfitService::sharedEntry($month)) {
                if ($month === end($months)) {
                    $this->line(__('The profit of :month was already shared (:number).', ['month' => $month, 'number' => $entry->number]));
                }

                continue;
            }
            try {
                [$entry, $message] = ProfitService::distributeMonth($month);
            } catch (UserError $e) {
                // e.g. no shareholder has a share yet: try again on the next run
                $this->warn($e->getMessage());

                return self::SUCCESS;
            }
            $entry ? $this->info($message) : $this->line($message);
        }
        if (! $months) {
            $this->line('No ended month to share yet.');
        }

        return self::SUCCESS;
    }

    /** Every month from the first entry in the books to last month, oldest first: ['2026-10', '2026-11']. */
    public static function endedMonths(): array
    {
        $first = \App\Models\JournalEntry::withoutGlobalScope('supplier_kind')->whereNull('voided_at')->where('type', '!=', 'profit')->min('date');
        if (! $first) {
            return [];
        }
        $months = [];
        $month = \Carbon\CarbonImmutable::parse($first)->startOfMonth();
        $current = now()->startOfMonth();
        while ($month->lessThan($current)) {
            $months[] = $month->format('Y-m');
            $month = $month->addMonthNoOverflow();
        }

        return $months;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Verification\ReservationRegressionRunner;
use Illuminate\Console\Command;

class RunReservationsRegressionCommand extends Command
{
    protected $signature = 'asvp:regression:reservas {--json : Output JSON summary}';

    protected $description = 'Execute the 10-case reservation regression suite against the local fixture using the shared ObligationClassifier.';

    public function handle(ReservationRegressionRunner $runner): int
    {
        $summary = $runner->runAll();

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($summary, JSON_THROW_ON_ERROR));
        } else {
            $this->info(sprintf(
                'Reservas regression: %d/%d matched in %dms',
                $summary['matched'],
                $summary['total'],
                $summary['duration_ms']
            ));
            foreach ($summary['results'] as $row) {
                $this->line(sprintf(
                    '[%s] %s (%s/%s): expected=%s observed=%s',
                    $row['matches'] ? 'OK' : 'FAIL',
                    $row['case_id'],
                    $row['variant'],
                    $row['criterion'],
                    $row['expected_verdict'],
                    $row['observed_verdict']
                ));
            }
        }

        return $summary['all_matched'] ? self::SUCCESS : self::FAILURE;
    }
}

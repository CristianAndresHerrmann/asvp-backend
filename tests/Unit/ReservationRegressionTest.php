<?php

use App\Domain\Verification\ObligationClassifier;
use App\Services\Verification\ReservationRegressionRunner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

it('matches all 10 frozen labels of the reservation corpus using the shared ObligationClassifier', function (): void {
    $scenarios = [];

    Http::fake(function (Request $request) use (&$scenarios) {
        $url = $request->url();

        if ($request->method() === 'POST' && str_ends_with($url, '/api/reservations/scenarios')) {
            /** @var array<string, mixed> $data */
            $data = $request->data();
            $variant = is_string($data['variant'] ?? null) ? $data['variant'] : 'control';

            if ($variant === 'indisponible') {
                return Http::response([
                    'error' => 'fixture_unavailable',
                    'message' => 'preparación interrumpida deliberadamente',
                ], 503);
            }

            $id = 'res-'.(count($scenarios) + 1);
            $scenarios[$id] = [
                'variant' => $variant,
                'stock' => 10,
                'processed' => false,
            ];

            return Http::response([
                'scenario_id' => $id,
                'variant' => $variant,
                'initial_plazas' => 10,
            ], 201);
        }

        if (preg_match('#/api/reservations/scenarios/([^/]+)/availability$#', $url, $m) === 1) {
            $state = $scenarios[$m[1]];
            if ($state['variant'] === 'lectura_parcial' && $state['processed']) {
                return Http::response(['plazas' => null], 200);
            }

            return Http::response(['plazas' => $state['stock']], 200);
        }

        if (preg_match('#/api/reservations/scenarios/([^/]+)/bookings$#', $url, $m) === 1) {
            $id = $m[1];
            /** @var array<string, mixed> $data */
            $data = $request->data();
            $n = (int) ($data['plazas'] ?? 0);
            $limit = $scenarios[$id]['variant'] === 'frontera' ? 2 : 3;
            $accepted = $n >= 1 && $n <= min($limit, $scenarios[$id]['stock']);

            if ($accepted) {
                $scenarios[$id]['stock'] -= $n;
            } elseif ($scenarios[$id]['variant'] === 'efecto') {
                $scenarios[$id]['stock'] -= 1;
            }
            $scenarios[$id]['processed'] = true;

            return Http::response([
                'resultado' => $accepted ? 'aceptada' : 'rechazada',
            ], $accepted ? 201 : 409);
        }

        return Http::response([], 404);
    });

    $runner = new ReservationRegressionRunner(new ObligationClassifier);
    $summary = $runner->runAll();

    expect($summary['total'])->toBe(10)
        ->and($summary['matched'])->toBe(10)
        ->and($summary['all_matched'])->toBeTrue();
});

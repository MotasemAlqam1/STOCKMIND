<?php

namespace App\Services\Company\Intelligence;

use App\Models\User;
use Brick\Math\{BigInteger, BigRational, RoundingMode};

class DemandForecastService
{
    public function __construct(private readonly DemandAnalyticsService $demand) {}

    public function forecast(User $actor, int $warehouse, int $part, array $filters): array
    {
        ['analysis' => $analysis, 'facts' => $facts, 'start' => $start, 'until' => $until] =
            $this->demand->forecastHistory($actor, $warehouse, $part, $filters);
        $horizon = (int) ($filters['horizon_days'] ?? 30);
        $rate = $analysis['average_daily_demand'] === null ? null
            : BigRational::of($analysis['units'])->dividedBy($analysis['eligible_days']);
        $since = $until->subDays(DemandAnalyticsService::BACKTEST_DAYS);
        $error = BigRational::zero();
        $actualTotal = BigInteger::zero();
        $evaluated = 0;
        for ($origin = $since; $origin->lt($until); $origin = $origin->addDay()) {
            $training = $this->demand->period($origin, $start, $analysis['requested_days'], $facts);
            if ($training['eligible_days'] < $analysis['required_days'] || $training['incomplete_days'] > 0) {
                continue;
            }
            $target = $this->demand->period($origin->addDay(), $start, 1, $facts);
            if ($target['eligible_days'] !== 1) {
                continue;
            }
            $prediction = $training['units']->toBigRational()->dividedBy($training['eligible_days']);
            $error = $error->plus($prediction->minus($target['units'])->abs())->simplified();
            $actualTotal = $actualTotal->plus($target['units']);
            $evaluated++;
        }
        $enough = $evaluated >= 7;

        return [
            ...$analysis,
            'method' => 'trailing_simple_moving_average',
            'forecast_start' => $until->toDateString(),
            'horizon_days' => $horizon,
            'forecast_total' => $rate === null ? null : (string) $rate->multipliedBy($horizon)->toScale(3, RoundingMode::HalfUp),
            'evaluation' => [
                'since' => $since->toDateString(), 'until' => $until->toDateString(),
                'evaluated_days' => $evaluated, 'skipped_days' => DemandAnalyticsService::BACKTEST_DAYS - $evaluated,
                'actual_units' => (string) $actualTotal,
                'mae' => $enough ? (string) $error->dividedBy($evaluated)->toScale(3, RoundingMode::HalfUp) : null,
                'mae_reason' => $enough ? null : 'insufficient_evaluation_history',
                'wape' => $enough && !$actualTotal->isZero()
                    ? (string) $error->multipliedBy(100)->dividedBy($actualTotal)->toScale(3, RoundingMode::HalfUp) : null,
                'wape_reason' => !$enough ? 'insufficient_evaluation_history' : ($actualTotal->isZero() ? 'zero_actual_total' : null),
            ],
        ];
    }
}

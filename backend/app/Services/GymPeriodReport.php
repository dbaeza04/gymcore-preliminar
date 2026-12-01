<?php

namespace App\Services;

use App\Models\{GymAccessLog, Membership, Payment, Product};
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class GymPeriodReport
{
    public function build(string $period): array
    {
        $today = today()->toImmutable();
        [$start, $end] = match ($period) {
            'day' => [$today, $today->addDay()],
            'week' => [$today->startOfWeek(CarbonInterface::MONDAY), $today->startOfWeek(CarbonInterface::MONDAY)->addWeek()],
            'month' => [$today->startOfMonth(), $today->startOfMonth()->addMonth()],
            'year' => [$today->startOfYear(), $today->startOfYear()->addYear()],
        };

        $payments = Payment::where('status', 'paid')->where('paid_at', '>=', $start)->where('paid_at', '<', $end);
        $visits = GymAccessLog::where('checked_in_at', '>=', $start)->where('checked_in_at', '<', $end);
        $incomeByBucket = $this->totals(clone $payments, 'paid_at', $period, 'SUM(amount)');
        $visitsByBucket = $this->totals(clone $visits, 'checked_in_at', $period, 'COUNT(*)');

        $series = [];
        for ($point = $start; $point < $end;) {
            $key = $point->format(match ($period) {
                'day' => 'H',
                'year' => 'Y-m',
                default => 'Y-m-d',
            });
            $series[] = [
                'bucket' => $key,
                'revenue' => (float) ($incomeByBucket[$key] ?? 0),
                'visits' => (int) ($visitsByBucket[$key] ?? 0),
            ];
            $point = match ($period) {
                'day' => $point->addHour(),
                'year' => $point->addMonth(),
                default => $point->addDay(),
            };
        }

        $membershipTerms = Membership::whereIn('status', ['active', 'expired']);
        $elapsedThrough = $end->min($today->addDay())->toDateString();

        return [
            'period' => $period,
            'from' => $start->toDateString(),
            'through' => $end->subDay()->toDateString(),
            'revenue' => (float) array_sum($incomeByBucket),
            'visits' => (int) array_sum($visitsByBucket),
            'members' => (clone $membershipTerms)->whereDate('starts_at', '<', $elapsedThrough)
                ->whereDate('ends_at', '>=', $start->toDateString())->distinct()->count('user_id'),
            'expirations' => $membershipTerms->whereDate('ends_at', '>=', $start->toDateString())
                ->whereDate('ends_at', '<', $end->toDateString())->count(),
            'low_stock' => Product::where('is_active', true)->whereColumn('stock', '<=', 'min_stock')->count(),
            'series' => $series,
        ];
    }

    private function totals(Builder $query, string $column, string $period, string $aggregate): array
    {
        $hour = $period === 'day';
        $expression = match (true) {
            !$hour && $period !== 'year' => "DATE($column)",
            default => match ($query->getQuery()->getConnection()->getDriverName()) {
                'sqlite' => sprintf("strftime('%s', %s)", $hour ? '%H' : '%Y-%m', $column),
                'pgsql' => sprintf("TO_CHAR(%s, '%s')", $column, $hour ? 'HH24' : 'YYYY-MM'),
                default => sprintf("DATE_FORMAT(%s, '%s')", $column, $hour ? '%H' : '%Y-%m'),
            },
        };

        return $query->selectRaw("$expression AS bucket, $aggregate AS total")
            ->groupByRaw($expression)->pluck('total', 'bucket')->all();
    }
}

<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReportPeriod
{
    public const TIMEZONE = 'Asia/Jakarta';

    private function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    public static function from(Request $request): self
    {
        $data = $request->validate([
            'period' => 'nullable|in:today,7,30,month,custom',
            'from' => 'nullable|required_if:period,custom|date_format:Y-m-d',
            'to' => 'nullable|required_if:period,custom|date_format:Y-m-d|after_or_equal:from',
        ]);
        $preset = $data['period'] ?? '30';
        $today = CarbonImmutable::today(self::TIMEZONE);
        $end = $preset === 'custom' ? CarbonImmutable::parse($data['to'], self::TIMEZONE) : $today;
        $start = match ($preset) {
            'custom' => CarbonImmutable::parse($data['from'], self::TIMEZONE),
            'today' => $today,
            '7' => $today->subDays(6),
            'month' => $today->startOfMonth(),
            default => $today->subDays(29),
        };
        if ($start->diffInDays($end) >= 366) {
            throw ValidationException::withMessages(['to' => 'Periode laporan maksimal 366 hari.']);
        }

        return new self($preset, $start, $end);
    }

    public function bounds(): array
    {
        $timezone = config('app.timezone');

        return [$this->start->setTimezone($timezone), $this->end->addDay()->setTimezone($timezone)];
    }

    public function filters(): array
    {
        return ['period' => $this->preset, 'from' => $this->start->toDateString(), 'to' => $this->end->toDateString()];
    }
}

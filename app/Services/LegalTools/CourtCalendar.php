<?php

namespace App\Services\LegalTools;

use App\Models\CourtHoliday;
use App\Models\Province;
use Carbon\CarbonInterface;

/**
 * Court-closed days for limitation (s. 4, Limitation Act, 1908: a period expiring on a day the
 * court is closed may be met on the day it reopens): Sundays, optionally Saturdays, and the
 * active court holidays / vacations from Admin → Court Calendar (national or for the province).
 */
class CourtCalendar
{
    private const PROVINCE_CODES = ['punjab' => 'PB', 'sindh' => 'SD', 'kp' => 'KP', 'balochistan' => 'BA', 'ict' => 'IS'];

    /**
     * Next day the court is open, on or after $date.
     *
     * @return array{date: CarbonInterface, moved: bool, reasons: list<string>}
     */
    public function nextOpenDay(CarbonInterface $date, ?string $jurisdiction, bool $saturdayClosed = false): array
    {
        $provinceId = isset(self::PROVINCE_CODES[$jurisdiction]) ? Province::query()->where('code', self::PROVINCE_CODES[$jurisdiction])->value('id') : null;
        $holidays = CourtHoliday::query()->where('is_active', true)
            ->whereDate('ends_on', '>=', $date->toDateString())->whereDate('starts_on', '<=', $date->copy()->addDays(120)->toDateString())
            ->where(fn ($q) => $q->whereNull('province_id')->when($provinceId, fn ($w) => $w->orWhere('province_id', $provinceId)))
            ->get(['title', 'starts_on', 'ends_on']);

        $day = $date->copy();
        $reasons = [];
        for ($i = 0; $i < 120; $i++) {
            $holiday = $holidays->first(fn ($h) => $day->betweenIncluded($h->starts_on, $h->ends_on));
            if ($holiday) {
                $reasons[] = __(':date: :title', ['date' => $day->toDateString(), 'title' => $holiday->title]);
            } elseif ($day->isSunday() || ($saturdayClosed && $day->isSaturday())) {
                $reasons[] = __(':date: :day', ['date' => $day->toDateString(), 'day' => $day->translatedFormat('l')]);
            } else {
                break;
            }
            $day = $day->addDay();
        }

        return ['date' => $day, 'moved' => $reasons !== [], 'reasons' => $reasons];
    }

    public static function addPeriod(CarbonInterface $from, int $period, string $unit): CarbonInterface
    {
        return match ($unit) {
            'months' => $from->copy()->addMonthsNoOverflow($period),
            'years' => $from->copy()->addYearsNoOverflow($period),
            default => $from->copy()->addDays($period),
        };
    }

    public static function periodLabel(int $period, string $unit): string
    {
        return match ($unit) {
            'months' => trans_choice('{1} :n month|[2,*] :n months', $period, ['n' => $period]),
            'years' => trans_choice('{1} :n year|[2,*] :n years', $period, ['n' => $period]),
            default => trans_choice('{1} :n day|[2,*] :n days', $period, ['n' => $period]),
        };
    }
}

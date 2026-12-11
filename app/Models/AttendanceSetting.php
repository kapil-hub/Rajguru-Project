<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class AttendanceSetting extends Model
{
    protected $fillable = [
        'attendance_type',
        'academic_session',
        'semester_type',
        'start_month',
        'end_month',
        'status'
    ];

    protected $casts = [
        'start_month' => 'integer',
        'end_month'   => 'integer',
    ];

    public static function current(): ?self
    {
        return static::where('status', 1)->latest('id')->first();
    }

    public function sessionMonths(): array
    {
        preg_match('/^(\d{4})/', (string) $this->academic_session, $matches);
        $startYear = isset($matches[1]) ? (int) $matches[1] : now()->year;
        if ($this->semester_type === 'even' && $this->start_month <= 6) {
            $startYear++;
        }

        $months = $this->start_month <= $this->end_month
            ? range($this->start_month, $this->end_month)
            : array_merge(range($this->start_month, 12), range(1, $this->end_month));

        return array_map(function ($month) use ($startYear) {
            return [
                'month' => $month,
                'year' => $month >= $this->start_month ? $startYear : $startYear + 1,
            ];
        }, $months);
    }

    public function includesMonthYear(int $month, int $year): bool
    {
        foreach ($this->sessionMonths() as $sessionMonth) {
            if ($sessionMonth['month'] === $month && $sessionMonth['year'] === $year) {
                return true;
            }
        }

        return false;
    }

    public function includesDate($date): bool
    {
        $date = Carbon::parse($date);

        return $this->includesMonthYear($date->month, $date->year);
    }
}

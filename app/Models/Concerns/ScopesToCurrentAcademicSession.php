<?php

namespace App\Models\Concerns;

use App\Models\AttendanceSetting;
use Illuminate\Database\Eloquent\Builder;

trait ScopesToCurrentAcademicSession
{
    public function scopeForCurrentAcademicSession(Builder $query): Builder
    {
        $setting = AttendanceSetting::current();

        if ($setting) {
            $query->where($this->qualifyColumn('academic_session'), $setting->academic_session);
        }

        return $query;
    }
}

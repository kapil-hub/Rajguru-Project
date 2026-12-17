<?php

use App\Models\RegistrationWindow;
use Carbon\Carbon;

if (! function_exists('is_registration_open')) {

    function is_registration_open()
    {
        if (!auth('student')->check()) {
            return false;
        }
        $student = auth('student')->user();
        $academic = $student?->academic;

        if (! $academic || ! $academic->department_id || ! $academic->course_id) {
            return false;
        }

        $deptId   = $academic->department_id;
        $courseId = $academic->course_id;
        $today    = Carbon::today();

        return RegistrationWindow::where('department_id', $deptId)
            ->where('course_id', $courseId)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->exists();
    }
}

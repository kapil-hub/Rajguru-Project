<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAttendanceSettingController extends Controller
{
    public function index()
    {
        $setting = AttendanceSetting::where('status', 1)->latest('id')->first();
        $canEdit = ! $setting || $this->isEditableInFinalMonth($setting);

        return view('pages.admin.attendance-settings.index', compact('setting', 'canEdit'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'attendance_type' => 'required|in:monthly,daily',
            'academic_session' => 'required',
            'semester_type' => 'required|in:odd,even',
            'start_month' => 'required|integer|min:1|max:12',
            'end_month' => 'required|integer|min:1|max:12',
        ]);

        $error = DB::transaction(function () use ($validated) {
            $setting = AttendanceSetting::where('status', 1)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($setting && ! $this->isEditableInFinalMonth($setting)) {
                return 'Academic session settings can only be edited during their configured final month.';
            }

            if ($setting && $setting->attendance_type === 'monthly' && $validated['attendance_type'] !== 'monthly') {
                return 'Attendance Type cannot be changed from Monthly.';
            }

            AttendanceSetting::where('status', 1)->update(['status' => 0]);

            if ($setting) {
                $setting->update(array_merge($validated, ['status' => 1]));

                return null;
            }

            AttendanceSetting::create(array_merge($validated, ['status' => 1]));

            return null;
        });

        if ($error) {
            return back()->with('error', $error);
        }

        return back()->with('success', 'Academic session settings saved successfully');
    }

    private function isEditableInFinalMonth(AttendanceSetting $setting): bool
    {
        return now()->month === (int) $setting->end_month
            && $setting->includesMonthYear(now()->month, now()->year);
    }
}

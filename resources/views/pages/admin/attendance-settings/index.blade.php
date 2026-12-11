@extends('layouts.app')

@section('content')
<div class="max-w-5xl mx-auto rounded-2xl shadow-md p-6 mb-6 border-l-8 border-indigo-600">

    <h1 class="text-2xl font-bold mb-2">Academic Session Settings</h1>
    <p class="text-sm text-gray-600 mb-6">
        These portal-wide settings determine the active academic session and semester for features such as attendance and timetables.
    </p>

    @if(session('success'))
        <div class="mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">
            <p class="font-semibold">Please correct the following:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($setting)
        <div class="bg-white rounded-xl shadow border p-6">
            <p class="text-green-600 font-semibold mb-4">Active portal configuration</p>
            @php
                $sessionMonths = $setting->sessionMonths();
                $firstSessionMonth = $sessionMonths[0] ?? null;
                $lastSessionMonth = $sessionMonths[count($sessionMonths) - 1] ?? null;
            @endphp

            <div class="grid grid-cols-2 gap-4 text-sm">
                <p><strong>Academic Session:</strong> {{ $setting->academic_session }}</p>
                <p><strong>Attendance Type:</strong> {{ ucfirst($setting->attendance_type) }}</p>
                <p><strong>Semester Type:</strong> {{ ucfirst($setting->semester_type) }}</p>
                <p><strong>Month Range:</strong>
                    @if($firstSessionMonth && $lastSessionMonth)
                        {{ \Carbon\Carbon::createFromDate($firstSessionMonth['year'], $firstSessionMonth['month'], 1)->format('M Y') }}
                        -
                        {{ \Carbon\Carbon::createFromDate($lastSessionMonth['year'], $lastSessionMonth['month'], 1)->format('M Y') }}
                    @endif
                </p>
                <p><strong>Status:</strong> Active</p>
            </div>
            <p class="mt-4 text-xs text-gray-500">
                These settings can only be edited during {{ \Carbon\Carbon::createFromDate($lastSessionMonth['year'], $lastSessionMonth['month'], 1)->format('F Y') }}, the final month of this configuration.
            </p>
        </div>

    @endif

    @if($canEdit)
    @if($setting)
        <details class="mt-4 rounded-xl border bg-white p-6" @if($errors->any()) open @endif>
            <summary class="cursor-pointer font-semibold text-indigo-700">Edit academic session settings</summary>
    @endif

        <form method="POST" action="{{ route('admin.attendance.settings.store') }}"
              class="mt-4 rounded-xl border bg-white p-6">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                <div>
                    <label class="block text-sm mb-1">Attendance Type</label>
                    @if(($setting->attendance_type ?? null) === 'monthly')
                        <input type="text" value="Monthly" readonly aria-readonly="true" class="form-select w-full bg-gray-100">
                        <input type="hidden" name="attendance_type" value="monthly">
                        <p class="mt-1 text-xs text-gray-500">Monthly attendance type cannot be changed.</p>
                    @else
                        <select name="attendance_type" required class="form-select">
                            <option value="">Attendance Type</option>
                            <option value="monthly" @selected(old('attendance_type', $setting->attendance_type ?? '') === 'monthly')>Monthly</option>
                            <option value="daily" @selected(old('attendance_type', $setting->attendance_type ?? '') === 'daily')>Daily</option>
                        </select>
                    @endif
                </div>

                <select name="semester_type" required class="form-select">
                    <option value="">Semester Type</option>
                    <option value="odd" @selected(old('semester_type', $setting->semester_type ?? '') === 'odd')>Odd</option>
                    <option value="even" @selected(old('semester_type', $setting->semester_type ?? '') === 'even')>Even</option>
                </select>

               <div>
                    <label class="block text-sm mb-1">Academic Session</label>
                    <select name="academic_session" id="edit_academic_session" required class="modern-input w-full">
                    <option value="">Academic Session</option>
                    @php
                        $year = date('Y');
                        $next = $year + 1;
                        $prev = $year - 1;
                        $sessions = collect([
                            $setting->academic_session ?? null,
                            $year.'-'.substr($next,-2),
                            $prev.'-'.substr($year,-2),
                        ])->filter()->unique();
                    @endphp
                    @foreach($sessions as $session)
                        <option value="{{ $session }}" @selected(old('academic_session', $setting->academic_session ?? '') === $session)>{{ $session }}</option>
                    @endforeach
                </select>
                </div>

            <div>
                <label class="block text-sm mb-1">Start Month</label>
                <select name="start_month" class="form-select w-full">
                    @for($i=1;$i<=12;$i++)
                        <option value="{{ $i }}" @selected((int) old('start_month', $setting->start_month ?? 1) === $i)>{{ date('F', mktime(0,0,0,$i,1)) }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <label class="block text-sm mb-1">End Month</label>
                <select name="end_month" class="form-select w-full">
                    @for($i=1;$i<=12;$i++)
                        <option value="{{ $i }}" @selected((int) old('end_month', $setting->end_month ?? 12) === $i)>{{ date('F', mktime(0,0,0,$i,1)) }}</option>
                    @endfor
                </select>
            </div>
            </div>

            <button class="mt-6 px-6 py-2 bg-blue-600 text-white rounded-lg">
                {{ $setting ? 'Update Portal Settings' : 'Save Portal Settings' }}
            </button>
        </form>
    @if($setting)
        </details>
    @endif
    @endif
</div>
@endsection

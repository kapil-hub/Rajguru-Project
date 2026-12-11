<?php

use App\Http\Controllers\AdminAttendanceSettingController;
use App\Livewire\Admin\TimetableManager;
use App\Models\AttendanceSetting;
use App\Models\PaperTimetable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Schema::create('attendance_settings', function (Blueprint $table) {
        $table->id();
        $table->string('attendance_type');
        $table->string('academic_session');
        $table->string('semester_type');
        $table->unsignedInteger('start_month');
        $table->unsignedInteger('end_month');
        $table->boolean('status');
        $table->timestamps();
    });

    Schema::create('rooms', function (Blueprint $table) {
        $table->id();
        $table->string('building_name')->nullable();
        $table->string('floor_no')->nullable();
        $table->string('room_number')->nullable();
        $table->unsignedInteger('capacity')->nullable();
        $table->boolean('is_lab')->default(false);
    });

    Schema::create('paper_master', function (Blueprint $table) {
        $table->id();
    });

    Schema::create('student_papers', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('paper_master_id');
    });

    Schema::create('paper_timetables', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('room_id');
        $table->unsignedBigInteger('paper_id')->nullable();
        $table->unsignedInteger('semester');
        $table->string('academic_session')->nullable();
        $table->string('day_name');
        $table->time('start_time');
        $table->time('end_time');
    });
});

afterEach(function () {
    Carbon::setTestNow();
    Schema::dropIfExists('paper_timetables');
    Schema::dropIfExists('student_papers');
    Schema::dropIfExists('paper_master');
    Schema::dropIfExists('rooms');
    Schema::dropIfExists('attendance_settings');
});

test('active academic session settings can be edited without creating another record', function () {
    Carbon::setTestNow('2026-06-15 12:00:00');

    $setting = AttendanceSetting::create([
        'attendance_type' => 'daily',
        'academic_session' => '2025-26',
        'semester_type' => 'odd',
        'start_month' => 7,
        'end_month' => 6,
        'status' => 1,
    ]);

    app(AdminAttendanceSettingController::class)->store(Request::create('/attendance-settings', 'POST', [
        'attendance_type' => 'daily',
        'academic_session' => '2026-27',
        'semester_type' => 'even',
        'start_month' => 1,
        'end_month' => 6,
    ]));

    expect(AttendanceSetting::count())->toBe(1)
        ->and($setting->fresh()->academic_session)->toBe('2026-27')
        ->and($setting->fresh()->semester_type)->toBe('even')
        ->and($setting->fresh()->attendance_type)->toBe('daily');
});

test('active academic session settings cannot be edited before their final month', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');

    $setting = AttendanceSetting::create([
        'attendance_type' => 'monthly',
        'academic_session' => '2025-26',
        'semester_type' => 'odd',
        'start_month' => 7,
        'end_month' => 6,
        'status' => 1,
    ]);

    app(AdminAttendanceSettingController::class)->store(Request::create('/attendance-settings', 'POST', [
        'attendance_type' => 'daily',
        'academic_session' => '2026-27',
        'semester_type' => 'even',
        'start_month' => 1,
        'end_month' => 6,
    ]));

    expect(AttendanceSetting::count())->toBe(1)
        ->and($setting->fresh()->academic_session)->toBe('2025-26')
        ->and($setting->fresh()->status)->toBe(1);
});

test('active academic session settings cannot be edited in the wrong year of the final month', function () {
    Carbon::setTestNow('2025-06-15 12:00:00');

    $setting = AttendanceSetting::create([
        'attendance_type' => 'daily',
        'academic_session' => '2025-26',
        'semester_type' => 'odd',
        'start_month' => 7,
        'end_month' => 6,
        'status' => 1,
    ]);

    app(AdminAttendanceSettingController::class)->store(Request::create('/attendance-settings', 'POST', [
        'attendance_type' => 'daily',
        'academic_session' => '2026-27',
        'semester_type' => 'even',
        'start_month' => 7,
        'end_month' => 6,
    ]));

    expect($setting->fresh()->academic_session)->toBe('2025-26')
        ->and($setting->fresh()->status)->toBe(1);
});

test('monthly attendance type cannot be changed to daily', function () {
    Carbon::setTestNow('2026-06-15 12:00:00');

    $setting = AttendanceSetting::create([
        'attendance_type' => 'monthly',
        'academic_session' => '2025-26',
        'semester_type' => 'odd',
        'start_month' => 7,
        'end_month' => 6,
        'status' => 1,
    ]);

    app(AdminAttendanceSettingController::class)->store(Request::create('/attendance-settings', 'POST', [
        'attendance_type' => 'daily',
        'academic_session' => '2026-27',
        'semester_type' => 'even',
        'start_month' => 1,
        'end_month' => 6,
    ]));

    expect(AttendanceSetting::count())->toBe(1)
        ->and($setting->fresh()->attendance_type)->toBe('monthly')
        ->and($setting->fresh()->academic_session)->toBe('2025-26');
});

test('room availability ignores previous sessions and inactive semester types', function () {
    $currentOddRoom = DB::table('rooms')->insertGetId(['building_name' => 'A', 'floor_no' => '1', 'room_number' => '101']);
    $previousSessionRoom = DB::table('rooms')->insertGetId(['building_name' => 'A', 'floor_no' => '1', 'room_number' => '102']);
    $currentEvenRoom = DB::table('rooms')->insertGetId(['building_name' => 'A', 'floor_no' => '1', 'room_number' => '103']);

    DB::table('attendance_settings')->insert([
        'attendance_type' => 'monthly',
        'academic_session' => '2026-27',
        'semester_type' => 'odd',
        'start_month' => 7,
        'end_month' => 12,
        'status' => 1,
    ]);

    DB::table('paper_master')->insert(['id' => 1]);
    DB::table('paper_timetables')->insert([
        [
            'room_id' => $currentOddRoom,
            'paper_id' => 1,
            'semester' => 1,
            'academic_session' => '2026-27',
            'day_name' => 'Monday',
            'start_time' => '09:00',
            'end_time' => '10:00',
        ],
        [
            'room_id' => $previousSessionRoom,
            'paper_id' => 1,
            'semester' => 1,
            'academic_session' => '2025-26',
            'day_name' => 'Monday',
            'start_time' => '09:00',
            'end_time' => '10:00',
        ],
        [
            'room_id' => $currentEvenRoom,
            'paper_id' => 1,
            'semester' => 2,
            'academic_session' => '2026-27',
            'day_name' => 'Monday',
            'start_time' => '09:00',
            'end_time' => '10:00',
        ],
    ]);

    $manager = new TimetableManager();
    $manager->paper_id = 1;
    $manager->day_name = 'Monday';
    $manager->start_time = '09:00';
    $manager->end_time = '10:00';

    $method = new ReflectionMethod($manager, 'loadAvailableRooms');
    $method->invoke($manager);

    expect(collect($manager->rooms)->pluck('id')->all())->toBe([$previousSessionRoom, $currentEvenRoom]);
    expect(PaperTimetable::forCurrentAcademicSession()->pluck('room_id')->all())->toBe([$currentOddRoom]);
});

test('even semester months map to the second year of the academic session', function () {
    $setting = AttendanceSetting::create([
        'attendance_type' => 'monthly',
        'academic_session' => '2026-27',
        'semester_type' => 'even',
        'start_month' => 1,
        'end_month' => 6,
        'status' => 1,
    ]);

    $months = $setting->sessionMonths();

    expect($months)->toHaveCount(6)
        ->and($months[0])->toBe(['month' => 1, 'year' => 2027])
        ->and($months[5])->toBe(['month' => 6, 'year' => 2027]);
});

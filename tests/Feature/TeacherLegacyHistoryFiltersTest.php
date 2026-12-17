<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\IaController;
use App\Livewire\Teacher\ViewPracticalMarks;
use App\Models\Teacher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('attendance_settings', function (Blueprint $table) {
        $table->id();
        $table->string('academic_session');
        $table->string('semester_type');
        $table->unsignedInteger('start_month');
        $table->unsignedInteger('end_month');
        $table->string('attendance_type');
        $table->boolean('status')->default(false);
        $table->timestamps();
    });

    Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    Schema::create('paper_master', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->unsignedBigInteger('course_id')->nullable();
    });

    Schema::create('paper_timetables', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('teacher_id');
        $table->unsignedBigInteger('course_id');
        $table->unsignedBigInteger('semester');
        $table->string('academic_session')->nullable();
        $table->unsignedBigInteger('paper_id');
        $table->boolean('is_practical')->default(false);
        $table->boolean('is_coordinator')->default(false);
    });

    Schema::create('ia_marks', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_id');
        $table->unsignedBigInteger('paper_master_id');
        $table->unsignedBigInteger('course_id');
        $table->unsignedBigInteger('semester_id');
        $table->string('academic_session')->nullable();
        $table->string('section')->nullable();
        $table->unsignedBigInteger('created_by')->nullable();
        $table->timestamps();
    });

    Schema::create('student_attendances', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_id');
        $table->unsignedBigInteger('teacher_id');
        $table->unsignedBigInteger('paper_master_id');
        $table->unsignedBigInteger('course_id');
        $table->unsignedBigInteger('semester_id');
        $table->string('section')->nullable();
        $table->unsignedInteger('month');
        $table->unsignedInteger('year');
        $table->timestamps();
    });

    Schema::create('student_daily_attendances', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_id');
        $table->unsignedBigInteger('teacher_id');
        $table->unsignedBigInteger('paper_master_id');
        $table->unsignedBigInteger('semester_id');
        $table->date('attendance_date');
    });

    Schema::create('student_practical_marks', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_id');
        $table->unsignedBigInteger('paper_id');
        $table->unsignedBigInteger('teacher_id');
        $table->string('academic_session')->nullable();
        $table->unsignedBigInteger('semester_id')->nullable();
        $table->timestamps();
    });

    Schema::create('student_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    Schema::create('student_academic', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_user_id');
        $table->string('roll_number')->nullable();
    });
});

afterEach(function () {
    Auth::guard('teacher')->logout();

    foreach ([
        'student_practical_marks',
        'student_daily_attendances',
        'student_attendances',
        'ia_marks',
        'student_academic',
        'student_users',
        'paper_timetables',
        'paper_master',
        'courses',
        'attendance_settings',
    ] as $table) {
        Schema::dropIfExists($table);
    }
});

function authenticateTeacherForHistoryFilters(int $teacherId = 3): void
{
    $teacher = new Teacher();
    $teacher->setAttribute('id', $teacherId);
    Auth::guard('teacher')->setUser($teacher);
}

function createHistoryFilterPaper(): void
{
    DB::table('courses')->insert(['id' => 5, 'name' => 'Computer Science']);
    DB::table('paper_master')->insert([
        'id' => 7,
        'name' => 'Data Structures',
        'code' => 'CS201',
        'course_id' => 5,
    ]);
}

test('IA history lists the teacher-owned legacy marks without requiring a timetable paper match', function () {
    authenticateTeacherForHistoryFilters();
    createHistoryFilterPaper();

    DB::table('paper_timetables')->insert([
        'teacher_id' => 99,
        'course_id' => 5,
        'semester' => 2,
        'academic_session' => null,
        'paper_id' => 99,
        'is_coordinator' => true,
    ]);
    DB::table('ia_marks')->insert([
        'student_id' => 21,
        'paper_master_id' => 7,
        'course_id' => 5,
        'semester_id' => 2,
        'academic_session' => null,
        'section' => 'A',
        'created_by' => 3,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $view = app(IaController::class)->history(Request::create('/?academic_session=legacy&semester=2'));
    $data = $view->getData();

    expect($data['academicSession'])->toBe('legacy')
        ->and($data['semesterId'])->toBe('2')
        ->and($data['sessionOptions']->first()['label'])->toBe('Legacy (session not recorded)')
        ->and($data['papers'])->toHaveCount(1);
});

test('attendance history includes legacy records outside the active session date range', function () {
    authenticateTeacherForHistoryFilters();
    createHistoryFilterPaper();

    DB::table('attendance_settings')->insert([
        'academic_session' => '2026-27',
        'semester_type' => 'even',
        'start_month' => 1,
        'end_month' => 6,
        'attendance_type' => 'monthly',
        'status' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('paper_timetables')->insert([
        'teacher_id' => 3,
        'course_id' => 5,
        'semester' => 4,
        'academic_session' => null,
        'paper_id' => 99,
    ]);
    DB::table('student_attendances')->insert([
        'student_id' => 21,
        'teacher_id' => 3,
        'paper_master_id' => 7,
        'course_id' => 5,
        'semester_id' => 2,
        'section' => 'A',
        'month' => 11,
        'year' => 2025,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $view = app(AttendanceController::class)->history(
        Request::create('/?academic_session=legacy&semester=2')
    );
    $data = $view->getData();

    expect($data['academicSession'])->toBe('legacy')
        ->and($data['semesterOptions']->all())->toBe([2])
        ->and($data['records'])->toHaveCount(1);
});

test('practical history shows teacher-owned marks even without a matching timetable paper', function () {
    authenticateTeacherForHistoryFilters();
    createHistoryFilterPaper();

    DB::table('paper_timetables')->insert([
        'teacher_id' => 99,
        'course_id' => 5,
        'semester' => 2,
        'academic_session' => null,
        'paper_id' => 99,
        'is_practical' => true,
    ]);
    DB::table('student_practical_marks')->insert([
        [
            'student_id' => 21,
            'paper_id' => 7,
            'teacher_id' => 3,
            'academic_session' => null,
            'semester_id' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'student_id' => 22,
            'paper_id' => 7,
            'teacher_id' => 3,
            'academic_session' => null,
            'semester_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);
    DB::table('student_users')->insert([
        ['id' => 21, 'name' => 'Student One'],
        ['id' => 22, 'name' => 'Student Two'],
    ]);

    $component = new ViewPracticalMarks();
    $component->mount();

    expect($component->academicSessions->all())->toBe(['legacy'])
        ->and($component->semesters->all())->toBe([2, 'unassigned'])
        ->and($component->subjects)->toHaveCount(1);

    $component->viewStudents(7);
    expect($component->students->pluck('student_id')->all())->toBe([21]);

    $component->semester = 'unassigned';
    $component->updatedSemester();

    expect($component->subjects)->toHaveCount(1);
    $component->viewStudents(7);
    expect($component->students->pluck('student_id')->all())->toBe([22]);
});

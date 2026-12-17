<?php

use App\Livewire\Student\AcademicHistory;
use App\Models\Student;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

beforeEach(function () {
    Schema::create('student_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('password');
        $table->timestamps();
    });

    Schema::create('student_academic', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_user_id');
        $table->string('current_semester')->nullable();
        $table->string('current_academic_year')->nullable();
        $table->timestamps();
    });

    Schema::create('student_academic_history', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_user_id');
        $table->string('current_semester')->nullable();
        $table->string('current_academic_year')->nullable();
        $table->timestamp('archived_at')->nullable();
        $table->timestamps();
    });

    Schema::create('attendance_settings', function (Blueprint $table) {
        $table->id();
        $table->string('academic_session');
        $table->string('semester_type');
        $table->unsignedInteger('start_month');
        $table->unsignedInteger('end_month');
        $table->boolean('status')->default(false);
        $table->string('attendance_type')->nullable();
        $table->timestamps();
    });

    Schema::create('student_papers', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_user_id');
        $table->unsignedBigInteger('paper_master_id');
        $table->string('semester');
        $table->string('academic_year');
        $table->boolean('is_backlog')->default(false);
        $table->timestamps();
    });

    Schema::create('student_papers_history', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_user_id');
        $table->unsignedBigInteger('paper_master_id');
        $table->string('semester');
        $table->string('academic_year');
        $table->boolean('is_backlog')->default(false);
        $table->timestamps();
    });

    Schema::create('paper_master', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('code');
        $table->string('paper_type')->nullable();
        $table->timestamps();
    });

    Schema::create('ia_marks', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_id');
        $table->unsignedBigInteger('paper_master_id');
        $table->unsignedBigInteger('semester_id');
        $table->string('academic_session')->nullable();
        $table->decimal('class_test', 5, 2)->nullable();
        $table->decimal('assignment', 5, 2)->nullable();
        $table->decimal('attendance', 5, 2)->nullable();
        $table->decimal('total', 5, 2)->nullable();
        $table->decimal('tute_ca', 5, 2)->nullable();
        $table->decimal('tute_attendance', 5, 2)->nullable();
        $table->decimal('grand_total', 5, 2)->nullable();
        $table->timestamps();
    });

    Schema::create('student_attendances', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_id');
        $table->unsignedBigInteger('semester_id');
        $table->unsignedBigInteger('paper_master_id');
        $table->unsignedInteger('month');
        $table->unsignedInteger('year');
        $table->unsignedInteger('lecture_working_days')->default(0);
        $table->unsignedInteger('lecture_present_days')->default(0);
        $table->unsignedInteger('tute_working_days')->default(0);
        $table->unsignedInteger('tute_present_days')->default(0);
        $table->unsignedInteger('practical_working_days')->default(0);
        $table->unsignedInteger('practical_present_days')->default(0);
        $table->timestamps();
    });

    Schema::create('student_daily_attendances', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_id');
        $table->unsignedBigInteger('semester_id');
        $table->unsignedBigInteger('paper_master_id');
        $table->date('attendance_date');
        $table->boolean('lecture')->nullable();
        $table->boolean('tute')->nullable();
        $table->boolean('practical')->nullable();
        $table->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('student_daily_attendances');
    Schema::dropIfExists('student_attendances');
    Schema::dropIfExists('ia_marks');
    Schema::dropIfExists('paper_master');
    Schema::dropIfExists('student_papers_history');
    Schema::dropIfExists('student_papers');
    Schema::dropIfExists('attendance_settings');
    Schema::dropIfExists('student_academic_history');
    Schema::dropIfExists('student_academic');
    Schema::dropIfExists('student_users');
});

test('student history shows archived papers marks and attendance for the selected semester', function () {
    $student = Student::create([
        'name' => 'History Student',
        'email' => 'history-student@example.test',
        'password' => bcrypt('password'),
    ]);
    $student->academic()->create([
        'current_semester' => 4,
        'current_academic_year' => '2026-27',
    ]);
    DB::table('student_academic_history')->insert([
        'student_user_id' => $student->id,
        'current_semester' => '2',
        'current_academic_year' => '2024-25',
        'archived_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('student_papers_history')->insert([
        'student_user_id' => $student->id,
        'paper_master_id' => 7,
        'semester' => '2',
        'academic_year' => '2024-25',
        'is_backlog' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('paper_master')->insert([
        'id' => 7,
        'name' => 'History Paper',
        'code' => 'HIST201',
        'paper_type' => 'DSC',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('ia_marks')->insert([
        'student_id' => $student->id,
        'paper_master_id' => 7,
        'semester_id' => 2,
        'academic_session' => '2024-25',
        'class_test' => 8,
        'assignment' => 7,
        'attendance' => 4,
        'total' => 19,
        'tute_ca' => 5,
        'tute_attendance' => 2,
        'grand_total' => 26,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('student_attendances')->insert([
        'student_id' => $student->id,
        'semester_id' => 2,
        'paper_master_id' => 7,
        'month' => 10,
        'year' => 2024,
        'lecture_working_days' => 10,
        'lecture_present_days' => 8,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($student, 'student');

    $component = new AcademicHistory();
    $component->mount();
    $component->selectedPeriod = '2024-25|2';
    $component->viewHistory();
    $render = function () use ($component) {
        $errors = (new ViewErrorBag())->put('default', new MessageBag());

        return $component->render()->with('errors', $errors)->render();
    };
    $html = $render();

    expect($html)->toContain('History Paper')
        ->toContain('IA total')
        ->toContain('>19</p>');
    expect($html)->not->toContain('Oct 2024');

    $component->showTab('attendance');
    $html = $render();

    expect($html)->toContain('History Paper')
        ->toContain('Oct 2024')
        ->toContain('10 / 8');
    expect($html)->not->toContain('IA Total');
});

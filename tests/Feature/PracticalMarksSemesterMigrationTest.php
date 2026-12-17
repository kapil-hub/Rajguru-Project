<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('student_practical_marks', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_id');
        $table->unsignedBigInteger('paper_id');
        $table->unsignedBigInteger('teacher_id');
        $table->string('academic_session')->nullable();
        $table->unique(
            ['student_id', 'paper_id', 'academic_session'],
            'practical_marks_session_unique'
        );
    });

    Schema::create('paper_timetables', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('teacher_id');
        $table->unsignedBigInteger('paper_id');
        $table->string('academic_session')->nullable();
        $table->boolean('is_practical')->default(false);
        $table->unsignedBigInteger('semester');
    });

    Schema::create('student_academic', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_user_id');
        $table->unsignedBigInteger('current_semester')->nullable();
    });
});

afterEach(function () {
    Schema::dropIfExists('student_academic');
    Schema::dropIfExists('paper_timetables');
    Schema::dropIfExists('student_practical_marks');
});

test('practical mark history gets its semester from the matching timetable assignment', function () {
    DB::table('student_practical_marks')->insert([
        'student_id' => 11,
        'paper_id' => 7,
        'teacher_id' => 3,
        'academic_session' => '2024-25',
    ]);
    DB::table('paper_timetables')->insert([
        [
            'teacher_id' => 3,
            'paper_id' => 7,
            'academic_session' => '2024-25',
            'is_practical' => true,
            'semester' => 2,
        ],
        [
            'teacher_id' => 3,
            'paper_id' => 7,
            'academic_session' => '2024-25',
            'is_practical' => true,
            'semester' => 2,
        ],
    ]);

    $migration = require database_path('migrations/2026_12_17_000001_add_semester_to_student_practical_marks.php');
    $migration->up();

    expect(DB::table('student_practical_marks')->value('semester_id'))->toBe(2);
});

<?php

use App\Models\Student;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
        $table->unsignedBigInteger('department_id')->nullable();
        $table->unsignedBigInteger('course_id')->nullable();
        $table->timestamps();
    });

    Schema::create('registration_windows', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('department_id');
        $table->unsignedBigInteger('course_id');
        $table->boolean('is_active');
        $table->date('start_date');
        $table->date('end_date');
    });
});

afterEach(function () {
    Schema::dropIfExists('registration_windows');
    Schema::dropIfExists('student_academic');
    Schema::dropIfExists('student_users');
});

test('registration is closed when the student has no academic record', function () {
    $student = Student::create([
        'name' => 'Unassigned Student',
        'email' => 'unassigned@example.test',
        'password' => bcrypt('password'),
    ]);

    $this->actingAs($student, 'student');

    expect(is_registration_open())->toBeFalse();
});

test('registration is closed when the academic record has no department or course', function () {
    $student = Student::create([
        'name' => 'Incomplete Student',
        'email' => 'incomplete@example.test',
        'password' => bcrypt('password'),
    ]);
    $student->academic()->create(['department_id' => null, 'course_id' => null]);

    $this->actingAs($student, 'student');

    expect(is_registration_open())->toBeFalse();
});

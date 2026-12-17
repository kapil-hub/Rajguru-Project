<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_practical_marks')) {
            return;
        }

        if (! Schema::hasColumn('student_practical_marks', 'semester_id')) {
            Schema::table('student_practical_marks', function (Blueprint $table) {
                $table->unsignedBigInteger('semester_id')->nullable()->after('academic_session');
            });
        }

        if (
            Schema::hasColumn('student_practical_marks', 'academic_session')
            && Schema::hasTable('paper_timetables')
        ) {
            DB::table('student_practical_marks')
                ->whereNull('semester_id')
                ->orderBy('id')
                ->chunkById(500, function ($marks) {
                    foreach ($marks as $mark) {
                        $semesters = DB::table('paper_timetables')
                            ->where('teacher_id', $mark->teacher_id)
                            ->where('paper_id', $mark->paper_id)
                            ->where('academic_session', $mark->academic_session)
                            ->where('is_practical', true)
                            ->distinct()
                            ->pluck('semester');

                        if ($semesters->count() === 1) {
                            DB::table('student_practical_marks')
                                ->where('id', $mark->id)
                                ->update(['semester_id' => $semesters->first()]);

                            continue;
                        }

                        if (Schema::hasTable('student_academic')) {
                            $currentSemester = DB::table('student_academic')
                                ->where('student_user_id', $mark->student_id)
                                ->value('current_semester');

                            if ($currentSemester !== null && $semesters->contains($currentSemester)) {
                                DB::table('student_practical_marks')
                                    ->where('id', $mark->id)
                                    ->update(['semester_id' => $currentSemester]);
                            }
                        }
                    }
                });
        }

        Schema::table('student_practical_marks', function (Blueprint $table) {
            $table->dropUnique('practical_marks_session_unique');
            $table->unique(
                ['student_id', 'paper_id', 'academic_session', 'semester_id'],
                'practical_marks_session_semester_unique'
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('student_practical_marks') || ! Schema::hasColumn('student_practical_marks', 'semester_id')) {
            return;
        }

        Schema::table('student_practical_marks', function (Blueprint $table) {
            $table->dropUnique('practical_marks_session_semester_unique');
            $table->unique(['student_id', 'paper_id', 'academic_session'], 'practical_marks_session_unique');
            $table->dropColumn('semester_id');
        });
    }
};

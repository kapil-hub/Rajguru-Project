<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'timetable_held_pools' => 'semester_id',
            'student_practical_marks' => 'paper_id',
            'student_theory_marks' => 'paper_id',
            'ia_marks' => 'semester_id',
        ] as $tableName => $afterColumn) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'academic_session')) {
                Schema::table($tableName, function (Blueprint $table) use ($afterColumn) {
                    $table->string('academic_session')->nullable()->after($afterColumn);
                });
            }
        }

        if (Schema::hasTable('timetable_held_pools')) {
            Schema::table('timetable_held_pools', function (Blueprint $table) {
                $table->dropUnique('held_pool_unique');
                $table->unique(
                    ['teacher_id', 'course_id', 'semester_id', 'paper_master_id', 'section', 'batch_identifier', 'academic_session', 'month', 'year'],
                    'held_pool_session_unique'
                );
            });
        }

        if (Schema::hasTable('student_practical_marks')) {
            Schema::table('student_practical_marks', function (Blueprint $table) {
                $table->dropUnique('student_practical_marks_student_id_paper_id_unique');
                $table->unique(['student_id', 'paper_id', 'academic_session'], 'practical_marks_session_unique');
            });
        }

        if (Schema::hasTable('student_theory_marks')) {
            Schema::table('student_theory_marks', function (Blueprint $table) {
                $table->dropUnique('student_theory_marks_student_id_paper_id_unique');
                $table->unique(['student_id', 'paper_id', 'academic_session'], 'theory_marks_session_unique');
            });
        }

        $setting = Schema::hasTable('attendance_settings')
            ? DB::table('attendance_settings')->where('status', 1)->orderByDesc('id')->first()
            : null;

        if (! $setting) {
            return;
        }

        $semesterParity = $setting->semester_type === 'odd' ? 1 : 0;

        $this->backfillSession('timetable_held_pools', $setting->academic_session, function ($query) use ($setting, $semesterParity) {
            $query->whereColumn('paper_timetables.teacher_id', 'timetable_held_pools.teacher_id')
                ->whereColumn('paper_timetables.course_id', 'timetable_held_pools.course_id')
                ->whereColumn('paper_timetables.semester', 'timetable_held_pools.semester_id')
                ->whereColumn('paper_timetables.paper_id', 'timetable_held_pools.paper_master_id')
                ->where('paper_timetables.academic_session', $setting->academic_session)
                ->whereRaw('(paper_timetables.semester % 2) = ?', [$semesterParity]);
        });

        $this->backfillSession('student_practical_marks', $setting->academic_session, function ($query) use ($setting, $semesterParity) {
            $query->whereColumn('paper_timetables.teacher_id', 'student_practical_marks.teacher_id')
                ->whereColumn('paper_timetables.paper_id', 'student_practical_marks.paper_id')
                ->where('paper_timetables.academic_session', $setting->academic_session)
                ->where('paper_timetables.is_practical', true)
                ->whereRaw('(paper_timetables.semester % 2) = ?', [$semesterParity]);
        });

        $this->backfillSession('student_theory_marks', $setting->academic_session, function ($query) use ($setting, $semesterParity) {
            $query->whereColumn('paper_timetables.teacher_id', 'student_theory_marks.teacher_id')
                ->whereColumn('paper_timetables.paper_id', 'student_theory_marks.paper_id')
                ->where('paper_timetables.academic_session', $setting->academic_session)
                ->where('paper_timetables.is_coordinator', true)
                ->whereRaw('(paper_timetables.semester % 2) = ?', [$semesterParity]);
        });

        $this->backfillSession('ia_marks', $setting->academic_session, function ($query) use ($setting, $semesterParity) {
            $query->whereColumn('paper_timetables.teacher_id', 'ia_marks.created_by')
                ->whereColumn('paper_timetables.course_id', 'ia_marks.course_id')
                ->whereColumn('paper_timetables.semester', 'ia_marks.semester_id')
                ->whereColumn('paper_timetables.paper_id', 'ia_marks.paper_master_id')
                ->where('paper_timetables.academic_session', $setting->academic_session)
                ->where('paper_timetables.is_coordinator', true)
                ->whereRaw('(paper_timetables.semester % 2) = ?', [$semesterParity]);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('timetable_held_pools') && Schema::hasColumn('timetable_held_pools', 'academic_session')) {
            Schema::table('timetable_held_pools', function (Blueprint $table) {
                $table->dropUnique('held_pool_session_unique');
                $table->unique(
                    ['teacher_id', 'course_id', 'semester_id', 'paper_master_id', 'section', 'batch_identifier', 'month', 'year'],
                    'held_pool_unique'
                );
                $table->dropColumn('academic_session');
            });
        }

        if (Schema::hasTable('student_practical_marks') && Schema::hasColumn('student_practical_marks', 'academic_session')) {
            Schema::table('student_practical_marks', function (Blueprint $table) {
                $table->dropUnique('practical_marks_session_unique');
                $table->unique(['student_id', 'paper_id'], 'student_practical_marks_student_id_paper_id_unique');
                $table->dropColumn('academic_session');
            });
        }

        if (Schema::hasTable('student_theory_marks') && Schema::hasColumn('student_theory_marks', 'academic_session')) {
            Schema::table('student_theory_marks', function (Blueprint $table) {
                $table->dropUnique('theory_marks_session_unique');
                $table->unique(['student_id', 'paper_id'], 'student_theory_marks_student_id_paper_id_unique');
                $table->dropColumn('academic_session');
            });
        }

        foreach (['ia_marks'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'academic_session')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('academic_session');
                });
            }
        }
    }

    private function backfillSession(string $tableName, string $academicSession, callable $assignmentConstraints): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        DB::table($tableName)
            ->whereNull($tableName . '.academic_session')
            ->whereExists(function ($query) use ($assignmentConstraints) {
                $query->selectRaw('1')
                    ->from('paper_timetables');
                $assignmentConstraints($query);
            })
            ->update(['academic_session' => $academicSession]);
    }
};

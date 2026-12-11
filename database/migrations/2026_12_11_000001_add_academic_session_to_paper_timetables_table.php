<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paper_timetables', function (Blueprint $table) {
            $table->string('academic_session')->nullable()->after('semester');
        });

        if (
            Schema::hasTable('attendance_settings')
            && Schema::hasColumn('attendance_settings', 'academic_session')
            && Schema::hasColumn('attendance_settings', 'semester_type')
            && Schema::hasColumn('attendance_settings', 'status')
        ) {
            $setting = DB::table('attendance_settings')
                ->where('status', 1)
                ->orderByDesc('id')
                ->first(['academic_session', 'semester_type']);

            if ($setting) {
                $semesterParity = $setting->semester_type === 'odd' ? 1 : 0;

                DB::table('paper_timetables')
                    ->whereNull('academic_session')
                    ->whereRaw('(semester % 2) = ?', [$semesterParity])
                    ->update(['academic_session' => $setting->academic_session]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('paper_timetables', function (Blueprint $table) {
            $table->dropColumn('academic_session');
        });
    }
};

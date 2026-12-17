<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\StudentAttendance;
use App\Models\Paper;
use App\Models\Courses;
use App\Models\Student;
use Carbon\Carbon;
use App\Models\AttendanceSetting;
use App\Models\StudentDailyAttendance;
use App\Models\PaperTimetable;
use App\Models\TimetableHeldPool;
use DB;
use App\Exports\AttendanceTemplateExport;
use App\Imports\StudentAttendanceImport;
use Maatwebsite\Excel\Facades\Excel;
class AttendanceController extends Controller
{
    public function index()
        {
            $teacher = auth('teacher')->user();

            $papers = Paper::where('status','Active')->get();
            $courses = Courses::all();     
            $semesters = ['I','II','III','IV','V','VI','VII','VIII']; 
            $sections = ['A', 'B', 'C'];             
            return view('pages.teacher.attendance.index', compact('papers','courses','semesters','sections'));
        }

    public function loadStudents(Request $request)
    {
        $date = Carbon::parse($request->date)->format('Y-m-d');

        $students = Student::whereHas('enrollments', function($q) use ($request) {
            $q->where('course_id', $request->course_id)
            ->where('semester_id', $request->semester_id)
            // ->where('section', $request->section)
            ->where('paper_master_id', $request->paper_id);
        })
            ->whereHas('papers', fn ($query) => $query->where('paper_master_id', $request->paper_id))
            ->get();
       
        $attendance = StudentAttendance::where('paper_master_id', $request->paper_id)
            ->whereIn('student_id', $students->pluck('id'))
            // ->where('attendance_date', $date)
            ->get()
            ->keyBy('student_id');

        return view('pages.teacher.attendance.partials.student-list',
            compact('students', 'attendance', 'date')
        );
    }

    public function storeAttendance(Request $request)
    {
        $request->validate([
            'paper_master_id' => 'required|integer',
            'course_id' => 'required|integer',
            'semester_id' => 'required|integer',
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|min:2000|max:2100',
        ]);

        $activeSetting = AttendanceSetting::current();
        abort_unless(
            PaperTimetable::forCurrentAcademicSession()
                ->where('teacher_id', auth('teacher')->id())
                ->where('course_id', $request->course_id)
                ->where('semester', $request->semester_id)
                ->where('paper_id', $request->paper_master_id)
                ->exists(),
            403
        );
        abort_if(
            $activeSetting && (
                $activeSetting->attendance_type !== 'monthly'
                || ! $activeSetting->includesMonthYear((int) $request->month, (int) $request->year)
            ),
            403
        );
        abort_if($this->isFutureMonth((int) $request->month, (int) $request->year), 403);

        $attendanceInput = $request->input('attendance', []);
        $submittedStudentIds = collect(array_keys($attendanceInput))
            ->map(fn ($studentId) => (int) $studentId)
            ->unique()
            ->values();
        $currentStudentIds = Student::whereIn('id', $submittedStudentIds)
            ->whereHas('papers', fn ($query) => $query->where('paper_master_id', $request->paper_master_id))
            ->whereHas('academic', fn ($query) => $query
                ->where('course_id', $request->course_id)
                ->where('current_semester', $request->semester_id))
            ->pluck('id')
            ->map(fn ($studentId) => (int) $studentId);

        if ($submittedStudentIds->diff($currentStudentIds)->isNotEmpty()) {
            return back()
                ->withInput()
                ->withErrors([
                    'attendance' => 'Attendance can only be recorded for students currently enrolled in the selected paper.',
                ]);
        }

        foreach ($attendanceInput as $studentId => $types) {
            foreach (['lecture', 'tute', 'practical'] as $type) {
                if (!isset($types[$type])) {
                    continue;
                }

                $workingDays = (int) ($types[$type]['working'] ?? 0);
                $presentDays = (int) ($types[$type]['present'] ?? 0);

                if ($presentDays > $workingDays) {
                    return back()
                        ->withInput()
                        ->withErrors([
                            'attendance' => ucfirst($type) . ' classes attended cannot be greater than classes held.',
                        ]);
                }
            }

            $data = [
                'teacher_id'      => auth('teacher')->id(),
                'student_id'      => $studentId,
                'paper_master_id' => $request->paper_master_id,
                'course_id'       => $request->course_id,
                'semester_id'     => $request->semester_id,
                'section'         => $request->section,
                'month'           => $request->month,
                'year'            => $request->year,
            ];

            // Lecture
            if (isset($types['lecture'])) {
                $data['lecture_working_days'] = $types['lecture']['working'] ?? null;
                $data['lecture_present_days'] = $types['lecture']['present'] ?? null;
            }

            // Tute
            if (isset($types['tute'])) {
                $data['tute_working_days'] = $types['tute']['working'] ?? null;
                $data['tute_present_days'] = $types['tute']['present'] ?? null;
            }

            // Practical
            if (isset($types['practical'])) {
                $data['practical_working_days'] = $types['practical']['working'] ?? null;
                $data['practical_present_days'] = $types['practical']['present'] ?? null;
            }

            StudentAttendance::updateOrCreate(
                [
                    'student_id'      => $studentId,
                    'paper_master_id' => $request->paper_master_id,
                    'course_id'       => $request->course_id,
                    'semester_id'     => $request->semester_id,
                    'section'         => $request->section,
                    'month'           => $request->month,
                    'year'            => $request->year,
                ],
                $data
            );
        }

        return redirect()
            ->route('teacher.attendance.pending')
            ->with('success', 'Attendance saved successfully');
    }



    public function pendingList(Request $request) {
        $teacherId = auth('teacher')->id();

        $activeSetting = AttendanceSetting::current();
        $attendanceSettings = $activeSetting ? collect([$activeSetting]) : collect();
        $monthOptions = $this->configuredMonthOptions($attendanceSettings);
        $allowedMonthKeys = collect($monthOptions)
            ->reject(fn ($option) => $option['disabled'])
            ->pluck('value')
            ->all();
        $currentMonthKey = now()->format('Y-m');
        $latestAllowedMonthKey = collect($allowedMonthKeys)->sort()->last();
        $firstConfiguredMonthKey = $monthOptions[0]['value'] ?? $currentMonthKey;
        $defaultMonthKey = in_array($currentMonthKey, $allowedMonthKeys, true)
            ? $currentMonthKey
            : ($latestAllowedMonthKey ?? $firstConfiguredMonthKey);
        $selectedMonthKey = in_array($request->month_year, $allowedMonthKeys, true)
            ? $request->month_year
            : $defaultMonthKey;
        [$selectedYear, $selectedMonth] = array_map('intval', explode('-', $selectedMonthKey));

        $timetableGroups = PaperTimetable::forCurrentAcademicSession()
            ->with(['course', 'paper'])
            ->where('teacher_id', $teacherId)
            ->get()
            ->groupBy(fn ($slot) => implode('|', [
                $slot->course_id,
                $slot->semester,
                $slot->paper_id,
                $this->batchIdentifier($slot),
            ]));

        $assignments = collect();

        foreach ($timetableGroups as $slots) {
            $firstSlot = $slots->first();
            $students = $this->studentsForSlot($firstSlot);

            if ($students->isEmpty()) {
                continue;
            }

            $groupedStudents = $students->groupBy(function ($student) {
                $section = strtoupper(trim((string) ($student->academic->section ?? '')));

                return $section !== '' ? $section : 'A';
            });

            foreach ($groupedStudents as $section => $sectionStudents) {
                $pool = TimetableHeldPool::forCurrentAcademicSession()->firstOrCreate(
                    [
                        'teacher_id' => $teacherId,
                        'course_id' => $firstSlot->course_id,
                        'semester_id' => $firstSlot->semester,
                        'academic_session' => $firstSlot->academic_session,
                        'paper_master_id' => $firstSlot->paper_id,
                        'section' => $section,
                        'batch_identifier' => $this->batchIdentifier($firstSlot),
                        'month' => $selectedMonth,
                        'year' => $selectedYear,
                    ],
                    [
                        'lecture_held' => 0,
                        'tute_held' => 0,
                        'practical_held' => 0,
                        'student_ids' => $sectionStudents->pluck('id')->values()->all(),
                        'marked_slots' => [],
                    ]
                );

                $studentIds = $sectionStudents->pluck('id')->values()->all();
                $existingStudentIds = is_array($pool->student_ids)
                    ? $pool->student_ids
                    : (json_decode($pool->student_ids ?? '[]', true) ?? []);
                $mergedStudentIds = array_values(array_unique(array_merge($existingStudentIds, $studentIds)));

                if ($mergedStudentIds !== $existingStudentIds) {
                    $pool->student_ids = $mergedStudentIds;
                    $pool->save();
                }

                $pool->loadMissing(['course', 'semester', 'paperMaster']);
                $pool->has_lecture_slot = $slots->contains(fn ($slot) => (bool) $slot->is_lecture);
                $pool->has_tute_slot = $slots->contains(fn ($slot) => (bool) $slot->is_tutorial);
                $pool->has_practical_slot = $slots->contains(fn ($slot) => (bool) $slot->is_practical);

                $assignments->push($pool);
            }
        }

        $assignments = $assignments
            ->sortBy([
                ['course.name', 'asc'],
                ['semester_id', 'asc'],
                ['section', 'asc'],
                ['paperMaster.name', 'asc'],
            ])
            ->values();

        $isLocked = [1,2,3,4];

        return view('pages.teacher.attendance.pending', compact(
            'assignments',
            'attendanceSettings',
            'isLocked',
            'monthOptions',
            'selectedMonthKey',
            'selectedMonth',
            'selectedYear'
        ));
    }

    public function fillAttendance($assignmentId, $month, $year)
    {
        if ($this->isFutureMonth((int) $month, (int) $year)) {
            return redirect()
                ->route('teacher.attendance.pending')
                ->with('error', 'Future month attendance cannot be filled.');
        }

        $activeSetting = AttendanceSetting::current();
        abort_if($activeSetting && $activeSetting->attendance_type !== 'monthly', 404);
        if ($activeSetting && ! $activeSetting->includesMonthYear((int) $month, (int) $year)) {
            abort(404);
        }

        $assignment = \App\Models\TimetableHeldPool::forCurrentAcademicSession()
            ->where('teacher_id', auth('teacher')->id())
            ->findOrFail($assignmentId);
        $slots = PaperTimetable::forCurrentAcademicSession()
            ->where('teacher_id', $assignment->teacher_id)
            ->where('course_id', $assignment->course_id)
            ->where('semester', $assignment->semester_id)
            ->where('paper_id', $assignment->paper_master_id)
            ->get()
            ->filter(fn ($slot) => $this->batchIdentifier($slot) === (string) ($assignment->batch_identifier ?? ''));

        $assignment->has_lecture_slot = $slots->contains(fn ($slot) => (bool) $slot->is_lecture);
        $assignment->has_tute_slot = $slots->contains(fn ($slot) => (bool) $slot->is_tutorial);
        $assignment->has_practical_slot = $slots->contains(fn ($slot) => (bool) $slot->is_practical);

        $studentIds = is_array($assignment->student_ids) 
            ? $assignment->student_ids 
            : (json_decode($assignment->student_ids ?? '[]', true) ?? []);

        $students = Student::with('academic')
            ->whereIn('id', $studentIds)
            ->whereHas('papers', fn ($query) => $query->where('paper_master_id', $assignment->paper_master_id))
            ->orderBy('name')
            ->get();
      
        $oldAttendences = StudentAttendance::where(
                [
                    'paper_master_id' => $assignment->paper_master_id,
                    'course_id'       => $assignment->course_id,
                    'semester_id'     => $assignment->semester_id,
                    'month'           => $month,
                    'year'            => $year,
                ]
            )
            ->whereHas('student.papers', fn ($query) => $query->where('paper_master_id', $assignment->paper_master_id))
            ->get()
            ->keyBy('student_id');

        return view(
            'pages.teacher.attendance.fill',
            compact('assignment', 'students', 'month', 'year','oldAttendences')
        );
    }

    private function configuredMonthOptions($attendanceSettings): array
    {
        $options = [];

        foreach ($attendanceSettings as $setting) {
            foreach ($setting->sessionMonths() as $period) {
                $key = sprintf('%04d-%02d', $period['year'], $period['month']);
                $options[$key] = [
                    'value' => $key,
                    'label' => Carbon::createFromDate($period['year'], $period['month'], 1)->format('F Y'),
                    'disabled' => $this->isFutureMonth($period['month'], $period['year']),
                ];
            }
        }

        if (empty($options)) {
            $key = now()->format('Y-m');
            $options[$key] = [
                'value' => $key,
                'label' => now()->format('F Y'),
                'disabled' => false,
            ];
        }

        ksort($options);

        return array_values($options);
    }

    private function isFutureMonth(int $month, int $year): bool
    {
        return Carbon::createFromDate($year, $month, 1)->startOfMonth()
            ->greaterThan(now()->startOfMonth());
    }

    private function applyCurrentSessionAttendanceFilters($query, string $table, int $teacherId, bool $daily)
    {
        $setting = AttendanceSetting::current();
        if (! $setting) {
            return $query;
        }

        $months = $setting->sessionMonths();
        $semesterParity = $setting->semester_type === 'odd' ? 1 : 0;

        return $query
            ->where(function ($period) use ($months, $table, $daily) {
                foreach ($months as $sessionMonth) {
                    $period->orWhere(function ($monthQuery) use ($sessionMonth, $table, $daily) {
                        if ($daily) {
                            $monthQuery->whereYear($table . '.attendance_date', $sessionMonth['year'])
                                ->whereMonth($table . '.attendance_date', $sessionMonth['month']);
                        } else {
                            $monthQuery->where($table . '.year', $sessionMonth['year'])
                                ->where($table . '.month', $sessionMonth['month']);
                        }
                    });
                }
            })
            ->whereExists(function ($currentSlots) use ($table, $teacherId, $setting, $semesterParity) {
                $currentSlots->selectRaw('1')
                    ->from('paper_timetables as active_slots')
                    ->whereColumn('active_slots.teacher_id', $table . '.teacher_id')
                    ->whereColumn('active_slots.course_id', $table . '.course_id')
                    ->whereColumn('active_slots.semester', $table . '.semester_id')
                    ->whereColumn('active_slots.paper_id', $table . '.paper_master_id')
                    ->where('active_slots.teacher_id', $teacherId)
                    ->where('active_slots.academic_session', $setting->academic_session)
                    ->whereRaw('(active_slots.semester % 2) = ?', [$semesterParity]);
            });
    }

    private function isCurrentTeacherAssignment(int $teacherId, int $paperId): bool
    {
        return PaperTimetable::forCurrentAcademicSession()
            ->where('teacher_id', $teacherId)
            ->where('paper_id', $paperId)
            ->exists();
    }

    private function studentsForSlot(PaperTimetable $slot)
    {
        $paperId = $slot->paper_id;
        $courseId = $slot->course_id;

        $studentsQuery = Student::with('academic')->where(function ($q) use ($paperId, $courseId) {
            $q->whereHas('papers', function ($p) use ($paperId) {
                    $p->where('paper_master_id', $paperId)
                        ->whereHas('paper', function ($pm) {
                            $pm->whereIn('paper_type', ['DSC', 'DSE']);
                        })
                        ->where('is_backlog', 0);
                })
                ->whereHas('academic', function ($a) use ($courseId) {
                    $a->where('course_id', $courseId);
                });

            $q->orWhereHas('papers', function ($p) use ($paperId) {
                $p->where('paper_master_id', $paperId)
                    ->whereHas('paper', function ($pm) {
                        $pm->whereNotIn('paper_type', ['DSC', 'DSE']);
                    });
            });
        });

        if ($this->hasSlotBatches($slot)) {
            $batches = $this->slotBatches($slot);
            $studentsQuery->whereHas('papers', function ($p) use ($paperId, $batches) {
                $p->where('paper_master_id', $paperId)
                    ->whereIn(DB::raw('UPPER(TRIM(batch))'), $batches);
            });
        }

        return $studentsQuery->get();
    }

    private function batchIdentifier(PaperTimetable $slot): string
    {
        if (!$this->hasSlotBatches($slot)) {
            return '';
        }

        $batches = $this->slotBatches($slot);
        sort($batches, SORT_NATURAL | SORT_FLAG_CASE);

        return implode(',', $batches);
    }

    private function slotBatches(PaperTimetable $slot): array
    {
        if (blank($slot->batches)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($batch) => strtoupper(trim($batch)),
            explode(',', $slot->batches)
        ))));
    }

    private function hasSlotBatches(PaperTimetable $slot): bool
    {
        return !empty($this->slotBatches($slot));
    }

    public function history(Request $request)
    {
        $teacherId = auth('teacher')->id();
        $sessionOptions = PaperTimetable::query()
            ->where('teacher_id', $teacherId)
            ->select('academic_session')
            ->distinct()
            ->orderByDesc('academic_session')
            ->get()
            ->map(fn ($row) => $row->academic_session ?? 'legacy')
            ->unique()
            ->values();

        $currentSession = AttendanceSetting::current()?->academic_session;
        $academicSession = (string) $request->query('academic_session', '');
        if (! $sessionOptions->contains($academicSession)) {
            $academicSession = $sessionOptions->contains($currentSession)
                ? (string) $currentSession
                : (string) $sessionOptions->first();
        }

        $semesterValues = StudentAttendance::query()
            ->where('teacher_id', $teacherId)
            ->distinct()
            ->pluck('semester_id')
            ->merge(
                StudentDailyAttendance::query()
                    ->where('teacher_id', $teacherId)
                    ->distinct()
                    ->pluck('semester_id')
            )
            ->filter()
            ->unique()
            ->sort()
            ->values();
        $years = $this->academicSessionYears($academicSession);
        $semesterOptions = $semesterValues->filter(function ($semester) use ($teacherId, $academicSession, $years) {
            $attendanceSettings = $this->attendanceSettingFor($academicSession, (string) $semester);
            $sessionMonths = $attendanceSettings?->academic_session === $academicSession
                ? $attendanceSettings->sessionMonths()
                : [];

            $monthlyHasRecords = StudentAttendance::query()
                ->where('teacher_id', $teacherId)
                ->where('semester_id', $semester)
                ->where(function ($query) use ($sessionMonths, $years) {
                    $this->applyAttendanceDateFilters(
                        $query,
                        'student_attendances',
                        false,
                        $sessionMonths,
                        $years
                    );
                })
                ->exists();
            if ($monthlyHasRecords) {
                return true;
            }

            return StudentDailyAttendance::query()
                ->where('teacher_id', $teacherId)
                ->where('semester_id', $semester)
                ->where(function ($query) use ($sessionMonths, $years) {
                    $this->applyAttendanceDateFilters(
                        $query,
                        'student_daily_attendances',
                        true,
                        $sessionMonths,
                        $years
                    );
                })
                ->exists();
        })->values();
        $semester = (string) $request->query('semester', '');
        if (! $semesterOptions->contains(fn ($value) => (string) $value === $semester)) {
            $semester = (string) $semesterOptions->first();
        }

        $attendanceSettings = $this->attendanceSettingFor($academicSession, $semester);
        $sessionMonths = $attendanceSettings?->academic_session === $academicSession
            ? $attendanceSettings->sessionMonths()
            : [];

        if ($attendanceSettings?->attendance_type === 'daily') {
            $records = StudentDailyAttendance::with('paper.course')
                ->where('student_daily_attendances.teacher_id', $teacherId)
                ->where('student_daily_attendances.semester_id', $semester)
                ->where(function ($query) use ($sessionMonths, $years) {
                    $this->applyAttendanceDateFilters(
                        $query,
                        'student_daily_attendances',
                        true,
                        $sessionMonths,
                        $years
                    );
                })
                ->select(
                    'paper_master_id',
                    'course_id',
                    'semester_id',
                    'section',
                    DB::raw('MONTH(attendance_date) as month'),
                    DB::raw('YEAR(attendance_date) as year')
                )
                ->groupBy('paper_master_id', 'course_id', 'semester_id', 'section', 'month', 'year')
                ->latest('year')
                ->latest('month')
                ->get();
        } else {
            $records = StudentAttendance::with('paper.course')
                ->where('student_attendances.teacher_id', $teacherId)
                ->where('student_attendances.semester_id', $semester)
                ->where(function ($query) use ($sessionMonths, $years) {
                    $this->applyAttendanceDateFilters(
                        $query,
                        'student_attendances',
                        false,
                        $sessionMonths,
                        $years
                    );
                })
                ->select('paper_master_id', 'course_id', 'semester_id', 'section', 'month', 'year')
                ->groupBy('paper_master_id', 'course_id', 'semester_id', 'section', 'month', 'year')
                ->latest('year')
                ->latest('month')
                ->get();
        }

        return view('pages.teacher.attendance.history', compact(
            'records',
            'sessionOptions',
            'semesterOptions',
            'academicSession',
            'semester'
        ));
    }

    public function show($paperId, $month, $year, Request $request)
    {
        $teacherId = auth('teacher')->id();
        $academicSession = (string) $request->query(
            'academic_session',
            AttendanceSetting::current()?->academic_session ?? ''
        );
        $semester = (string) $request->query('semester', '');
        if ($semester === '') {
            $semester = (string) StudentAttendance::where('teacher_id', $teacherId)
                ->where('paper_master_id', $paperId)
                ->where('month', $month)
                ->where('year', $year)
                ->value('semester_id');
        }

        if ($academicSession !== 'legacy') {
            abort_unless(
                in_array((int) $year, $this->academicSessionYears($academicSession), true),
                404
            );
        }

        $attendanceSettings = $this->attendanceSettingFor($academicSession, $semester);
        abort_if(
            $attendanceSettings?->academic_session === $academicSession
            && ! $attendanceSettings->includesMonthYear((int) $month, (int) $year),
            404
        );

        if ($attendanceSettings?->attendance_type === 'daily') {
            $attendancesByStudent = StudentDailyAttendance::where('teacher_id', $teacherId)
                ->where('paper_master_id', $paperId)
                ->where('semester_id', $semester)
                ->whereMonth('attendance_date', $month)
                ->whereYear('attendance_date', $year)
                ->get()
                ->groupBy('student_id');

            $records = [];
            foreach ($attendancesByStudent as $studentId => $attendances) {
                $student = \App\Models\Student::findOrFail($studentId);
                $records[] = (object) [
                    'student' => $student,
                    'lecture_working_days' => $attendances->filter(fn ($attendance) => $attendance->lecture !== null)->count(),
                    'lecture_present_days' => $attendances->where('lecture', 1)->count(),
                    'tute_working_days' => $attendances->filter(fn ($attendance) => $attendance->tute !== null)->count(),
                    'tute_present_days' => $attendances->where('tute', 1)->count(),
                    'practical_working_days' => $attendances->filter(fn ($attendance) => $attendance->practical !== null)->count(),
                    'practical_present_days' => $attendances->where('practical', 1)->count(),
                ];
            }

            return view('pages.teacher.attendance.history_show', compact(
                'records',
                'month',
                'year',
                'academicSession'
            ));
        }

        $records = StudentAttendance::where([
            'teacher_id' => $teacherId,
            'paper_master_id' => $paperId,
            'month' => $month,
            'year' => $year,
        ])
            ->where('semester_id', $semester)
            ->with('student')
            ->get();

        return view('pages.teacher.attendance.history_show', compact(
            'records',
            'month',
            'year',
            'academicSession'
        ));
    }

    private function academicSessionYears(string $academicSession): array
    {
        if (preg_match('/^\d{4}$/', $academicSession)) {
            return [(int) $academicSession];
        }

        if (preg_match('/^(\d{4})\D+(\d{2,4})$/', $academicSession, $matches)) {
            $startYear = (int) $matches[1];
            $endYear = strlen($matches[2]) === 2
                ? (int) (substr((string) $startYear, 0, 2) . $matches[2])
                : (int) $matches[2];

            return array_values(array_unique([$startYear, $endYear]));
        }

        return [];
    }

    private function attendanceSettingFor(string $academicSession, string $semester): ?AttendanceSetting
    {
        if ($academicSession === 'legacy') {
            return null;
        }

        if ($academicSession !== '' && $semester !== '') {
            $semesterType = (int) $semester % 2 === 1 ? 'odd' : 'even';
            $setting = AttendanceSetting::query()
                ->where('academic_session', $academicSession)
                ->where('semester_type', $semesterType)
                ->latest('id')
                ->first();

            if ($setting) {
                return $setting;
            }

            return null;
        }

        return AttendanceSetting::current();
    }

    private function applyAttendanceDateFilters($query, string $table, bool $daily, array $months, array $years): void
    {
        if ($months !== []) {
            foreach ($months as $month) {
                $query->orWhere(function ($monthQuery) use ($table, $daily, $month) {
                    if ($daily) {
                        $monthQuery->whereYear($table . '.attendance_date', $month['year'])
                            ->whereMonth($table . '.attendance_date', $month['month']);
                    } else {
                        $monthQuery->where($table . '.year', $month['year'])
                            ->where($table . '.month', $month['month']);
                    }
                });
            }

            return;
        }

        foreach ($years as $year) {
            if ($daily) {
                $query->orWhereYear($table . '.attendance_date', $year);
            } else {
                $query->orWhere($table . '.year', $year);
            }
        }

    }


    public function downloadTemplate(Request $request, $month, $year)
    {
        $students = json_decode($request->student_obj, true);
        $request->validate([
            'template_month' => 'required|integer|between:1,12',
            'template_year' => 'required|integer|min:2000|max:2100',
        ]);

        $templateMonth = (int) $request->input('template_month');
        $templateYear = (int) $request->input('template_year');
        $activeSetting = AttendanceSetting::current();
        abort_if(
            $activeSetting && (
                $activeSetting->attendance_type !== 'monthly'
                || ! $activeSetting->includesMonthYear($templateMonth, $templateYear)
            ),
            404
        );
        abort_if($this->isFutureMonth($templateMonth, $templateYear), 404);

        return Excel::download(
            new AttendanceTemplateExport(
                students: $students,
                lectureWD: isset($request->lecture_days) ? $request->lecture_days : "hidden",
                tuteWD: isset($request->tute_days) ? $request->tute_days : "hidden",
                practicalWD: isset($request->practical_days) ? $request->practical_days :"hidden",
                month: $templateMonth,
                year: $templateYear
            ),
            sprintf('attendance_template_%04d_%02d.xlsx', $templateYear, $templateMonth)
        );
    }

public function import(Request $request)
    {
        $request->validate([
            'file'            => 'required|mimes:xlsx',
            'paper_master_id' => 'required',
            'course_id'       => 'required',
            'semester_id'     => 'required',
            // 'section'         => 'required',
            'month'           => 'required',
            'year'            => 'required',
        ]);

        $activeSetting = AttendanceSetting::current();
        abort_unless(
            PaperTimetable::forCurrentAcademicSession()
                ->where('teacher_id', auth('teacher')->id())
                ->where('course_id', $request->course_id)
                ->where('semester', $request->semester_id)
                ->where('paper_id', $request->paper_master_id)
                ->exists(),
            403
        );
        abort_if(
            $activeSetting && (
                $activeSetting->attendance_type !== 'monthly'
                || ! $activeSetting->includesMonthYear((int) $request->month, (int) $request->year)
            ),
            403
        );
        abort_if($this->isFutureMonth((int) $request->month, (int) $request->year), 403);

        Excel::import(
            new StudentAttendanceImport(
                meta: [
                    'teacher_id'      => auth()->id(),
                    'paper_master_id' => $request->paper_master_id,
                    'course_id'       => $request->course_id,
                    'semester_id'     => $request->semester_id,
                    'section'         => $request->section ?? 'A',
                    'month'           => $request->month,
                    'year'            => $request->year,
                ]
            ),
            $request->file('file')
        );

        return back()->with('success', 'Attendance imported successfully');
    }

}

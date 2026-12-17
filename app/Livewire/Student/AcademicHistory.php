<?php

namespace App\Livewire\Student;

use App\Models\IaMark;
use App\Models\Paper;
use App\Models\AttendanceSetting;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentDailyAttendance;
use Illuminate\Support\Collection;
use Livewire\Component;

class AcademicHistory extends Component
{
    public $selectedPeriod = '';
    public $viewedPeriod = '';
    public $activeTab = 'ia';

    public function mount(): void
    {
        $this->selectedPeriod = '';
    }

    public function updatedSelectedPeriod(): void
    {
        $this->viewedPeriod = '';
        $this->resetErrorBag('selectedPeriod');
    }

    public function viewHistory(): void
    {
        $availablePeriods = $this->academicPeriods(auth('student')->id());
        if (! $availablePeriods->contains('value', $this->selectedPeriod)) {
            $this->addError('selectedPeriod', 'Choose a semester before viewing your history.');
            $this->viewedPeriod = '';
            return;
        }

        $this->viewedPeriod = $this->selectedPeriod;
        $this->activeTab = 'ia';
    }

    public function showTab(string $tab): void
    {
        if (in_array($tab, ['ia', 'attendance'], true) && $this->viewedPeriod !== '') {
            $this->activeTab = $tab;
        }
    }

    public function render()
    {
        $student = auth('student')->user();
        $periodOptions = $this->academicPeriods($student->id);
        $selectedPeriodDetails = $periodOptions->firstWhere('value', $this->viewedPeriod);
        $papers = collect();

        if ($selectedPeriodDetails) {
            $papers = $this->paperDataForPeriod($student->id, $selectedPeriodDetails);
        }
        $activeTab = $this->activeTab;
        $viewedPeriod = $this->viewedPeriod;

        return view('livewire.student.academic-history', compact(
            'student',
            'periodOptions',
            'selectedPeriodDetails',
            'papers',
            'activeTab',
            'viewedPeriod'
        ));
    }

    private function academicPeriods(int $studentId): Collection
    {
        $student = Student::findOrFail($studentId);
        $academicPeriods = $student->academicHistory()
            ->get(['current_semester', 'current_academic_year'])
            ->map(fn ($record) => [
                'semester' => (string) $record->current_semester,
                'academic_year' => (string) $record->current_academic_year,
            ]);

        if ($student->academic) {
            $academicPeriods->push([
                'semester' => (string) $student->academic->current_semester,
                'academic_year' => (string) $student->academic->current_academic_year,
            ]);
        }

        $registrationPeriods = $student->papers()
            ->get(['semester', 'academic_year'])
            ->concat($student->papersHistory()->get(['semester', 'academic_year']))
            ->map(fn ($paper) => [
                'semester' => (string) $paper->semester,
                'academic_year' => (string) $paper->academic_year,
            ]);

        return $academicPeriods->concat($registrationPeriods)
            ->filter(fn ($period) => $period['academic_year'] !== '' && $period['semester'] !== '')
            ->unique(fn ($period) => $period['academic_year'] . '|' . $period['semester'])
            ->sortByDesc(fn ($period) => $period['academic_year'] . '-' . str_pad($period['semester'], 2, '0', STR_PAD_LEFT))
            ->values()
            ->map(fn ($period) => [
                'value' => $period['academic_year'] . '|' . $period['semester'],
                'academic_year' => $period['academic_year'],
                'semester' => $period['semester'],
                'label' => 'Semester ' . $period['semester'] . ' · ' . $period['academic_year'],
            ]);
    }

    private function paperDataForPeriod(int $studentId, array $period): Collection
    {
        $student = Student::findOrFail($studentId);
        $registrations = $student->papers()
            ->get(['paper_master_id', 'semester', 'academic_year', 'is_backlog'])
            ->concat($student->papersHistory()
                ->get(['paper_master_id', 'semester', 'academic_year', 'is_backlog']))
            ->filter(fn ($paper) => (string) $paper->semester === $period['semester']
                && (string) $paper->academic_year === $period['academic_year'])
            ->unique('paper_master_id')
            ->values();

        $paperIds = $registrations->pluck('paper_master_id')->unique()->values();
        $papersById = Paper::whereIn('id', $paperIds)->get()->keyBy('id');
        $years = $this->calendarYears($period['academic_year']);
        $attendanceMonths = $this->attendanceMonths($period['academic_year'], $period['semester']);

        $marksByPaper = IaMark::query()
            ->where('student_id', $studentId)
            ->where('semester_id', $period['semester'])
            ->whereIn('paper_master_id', $paperIds)
            ->where(function ($query) use ($period, $years) {
                $query->where('academic_session', $period['academic_year']);
                if ($years !== []) {
                    $query->orWhere(function ($legacy) use ($years) {
                        $legacy->whereNull('academic_session')
                            ->where(function ($dates) use ($years) {
                                foreach ($years as $year) {
                                    $dates->orWhereYear('updated_at', $year);
                                }
                            });
                    });
                }
            })
            ->get()
            ->keyBy('paper_master_id');

        $monthlyAttendance = StudentAttendance::query()
            ->where('student_id', $studentId)
            ->where('semester_id', $period['semester'])
            ->whereIn('paper_master_id', $paperIds)
            ->where(function ($query) use ($attendanceMonths, $years) {
                $this->applyAttendancePeriodFilter($query, false, $attendanceMonths, $years);
            })
            ->get()
            ->groupBy('paper_master_id');

        $dailyAttendance = StudentDailyAttendance::query()
            ->where('student_id', $studentId)
            ->where('semester_id', $period['semester'])
            ->whereIn('paper_master_id', $paperIds)
            ->where(function ($query) use ($attendanceMonths, $years) {
                $this->applyAttendancePeriodFilter($query, true, $attendanceMonths, $years);
            })
            ->get()
            ->groupBy('paper_master_id');

        return $registrations->map(function ($registration) use (
            $papersById,
            $marksByPaper,
            $monthlyAttendance,
            $dailyAttendance
        ) {
            $paperId = $registration->paper_master_id;

            return (object) [
                'paper' => $papersById->get($paperId),
                'marks' => $marksByPaper->get($paperId),
                'attendance' => $this->attendanceByMonth(
                    $monthlyAttendance->get($paperId, collect()),
                    $dailyAttendance->get($paperId, collect())
                ),
                'is_backlog' => (bool) ($registration->is_backlog ?? false),
            ];
        })->filter(fn ($row) => $row->paper !== null)->values();
    }

    private function calendarYears(string $academicSession): array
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

    private function attendanceMonths(string $academicSession, string $semester): array
    {
        if ($academicSession === '' || $semester === '') {
            return [];
        }

        $semesterType = (int) $semester % 2 === 1 ? 'odd' : 'even';
        $setting = AttendanceSetting::query()
            ->where('academic_session', $academicSession)
            ->where('semester_type', $semesterType)
            ->latest('id')
            ->first();

        return $setting?->sessionMonths() ?? [];
    }

    private function applyAttendancePeriodFilter($query, bool $daily, array $months, array $years): void
    {
        if ($months !== []) {
            foreach ($months as $month) {
                $query->orWhere(function ($monthQuery) use ($daily, $month) {
                    if ($daily) {
                        $monthQuery->whereYear('attendance_date', $month['year'])
                            ->whereMonth('attendance_date', $month['month']);
                    } else {
                        $monthQuery->where('year', $month['year'])
                            ->where('month', $month['month']);
                    }
                });
            }

            return;
        }

        foreach ($years as $year) {
            $daily
                ? $query->orWhereYear('attendance_date', $year)
                : $query->orWhere('year', $year);
        }

        if ($years === []) {
            $query->whereRaw('1 = 0');
        }
    }

    private function attendanceByMonth(Collection $monthly, Collection $daily): Collection
    {
        $byMonth = collect();

        foreach ($monthly as $record) {
            $key = sprintf('%04d-%02d', $record->year, $record->month);
            $byMonth->put($key, [
                'label' => $key,
                'lecture_working_days' => (int) $record->lecture_working_days,
                'lecture_present_days' => (int) $record->lecture_present_days,
                'tute_working_days' => (int) $record->tute_working_days,
                'tute_present_days' => (int) $record->tute_present_days,
                'practical_working_days' => (int) $record->practical_working_days,
                'practical_present_days' => (int) $record->practical_present_days,
            ]);
        }

        foreach ($daily->groupBy(fn ($record) => $record->attendance_date->format('Y-m')) as $key => $records) {
            $summary = [
                'label' => $key,
                'lecture_working_days' => $records->filter(fn ($record) => $record->lecture !== null)->count(),
                'lecture_present_days' => $records->where('lecture', true)->count(),
                'tute_working_days' => $records->filter(fn ($record) => $record->tute !== null)->count(),
                'tute_present_days' => $records->where('tute', true)->count(),
                'practical_working_days' => $records->filter(fn ($record) => $record->practical !== null)->count(),
                'practical_present_days' => $records->where('practical', true)->count(),
            ];

            if ($byMonth->has($key)) {
                foreach (array_slice(array_keys($summary), 1) as $field) {
                    $summary[$field] += $byMonth->get($key)[$field];
                }
            }

            $byMonth->put($key, $summary);
        }

        return $byMonth->sortKeys()->values();
    }
}

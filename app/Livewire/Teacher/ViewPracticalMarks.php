<?php

namespace App\Livewire\Teacher;

use Livewire\Component;
use App\Models\StudentPracticalMark;
use App\Models\Paper;
use App\Models\AttendanceSetting;
use Illuminate\Support\Facades\Auth;
use Barryvdh\DomPDF\Facade\Pdf;

class ViewPracticalMarks extends Component
{
    public $subjects = [];
    public $academicSessions = [];
    public $semesters = [];
    public $academicSession = '';
    public $semester = '';
    public $selectedPaper = null;
    public $students = [];
    public $showStudents = false;
    public $selectedSubject = null;
   

    public function mount()
    {
        $this->academicSessions = $this->matchingPracticalMarksQuery()
            ->select('student_practical_marks.academic_session')
            ->distinct()
            ->orderByDesc('student_practical_marks.academic_session')
            ->get()
            ->map(fn ($row) => $row->academic_session ?? 'legacy')
            ->unique()
            ->values();

        $currentSession = AttendanceSetting::current()?->academic_session;
        $this->academicSession = $this->academicSessions->contains($currentSession)
            ? $currentSession
            : (string) $this->academicSessions->first();

        $this->loadSemesters();
        $this->semester = (string) $this->semesters->first();
        $this->loadSubjects();
    }

    public function updatedAcademicSession(): void
    {
        $this->loadSemesters();
        $this->semester = (string) $this->semesters->first();
        $this->resetSelection();
        $this->loadSubjects();
    }

    public function updatedSemester(): void
    {
        $this->resetSelection();
        $this->loadSubjects();
    }

    private function loadSemesters(): void
    {
        $this->semesters = $this->matchingPracticalMarksQuery($this->academicSession)
            ->select('student_practical_marks.semester_id')
            ->whereNotNull('student_practical_marks.semester_id')
            ->distinct()
            ->orderBy('student_practical_marks.semester_id')
            ->pluck('student_practical_marks.semester_id');

        if ($this->matchingPracticalMarksQuery($this->academicSession, 'unassigned')->exists()) {
            $this->semesters->push('unassigned');
        }
    }

    private function loadSubjects(): void
    {
        $paperIds = $this->semester !== ''
            ? $this->matchingPracticalMarksQuery($this->academicSession, $this->semester)
                ->distinct()
                ->pluck('student_practical_marks.paper_id')
            : collect();

        $this->subjects = Paper::whereIn('id', $paperIds)->orderBy('name')->get();
    }

    private function resetSelection(): void
    {
        $this->selectedPaper = null;
        $this->selectedSubject = null;
        $this->students = [];
        $this->showStudents = false;
    }

    public function viewStudents($id)
    {
        $this->selectedSubject = $this->ownedPracticalPaper($id);
        $this->selectedPaper = $id;
        $this->students = $this->matchingPracticalMarksQuery($this->academicSession, $this->semester)
            ->with(['student.academic'])
            ->join('student_users', 'student_practical_marks.student_id', '=', 'student_users.id')
            ->leftJoin('student_academic', 'student_academic.student_user_id', '=', 'student_users.id')
            ->where('student_practical_marks.paper_id', $id)
            ->orderBy('student_academic.roll_number')
            ->select('student_practical_marks.*') // important to avoid column conflicts
            ->get();
        $this->showStudents = true;
    }

    private function ownedPracticalPaper(int $paperId): Paper
    {
        return Paper::query()
            ->whereKey($paperId)
            ->whereIn(
                'id',
                $this->matchingPracticalMarksQuery($this->academicSession, $this->semester)
                    ->select('student_practical_marks.paper_id')
            )
            ->firstOrFail();
    }

    private function matchingPracticalMarksQuery(
        ?string $academicSession = null,
        ?string $semester = null
    ): \Illuminate\Database\Eloquent\Builder
    {
        $query = StudentPracticalMark::query()
            ->where('student_practical_marks.teacher_id', Auth::guard('teacher')->id());

        if ($academicSession === 'legacy') {
            $query->whereNull('student_practical_marks.academic_session');
        } elseif ($academicSession !== null && $academicSession !== '') {
            $query->where('student_practical_marks.academic_session', $academicSession);
        }

        if ($semester === 'unassigned') {
            $query->whereNull('student_practical_marks.semester_id');
        } elseif ($semester !== null && $semester !== '') {
            $query->where('student_practical_marks.semester_id', $semester);
        }

        return $query;
    }

     public function isOnlyTotal()
{
    if (!$this->selectedSubject) return false;

    $p = $this->selectedSubject;

    return (
        (
            in_array($p->paper_type, ['SEC', 'VAC']) &&
            $p->number_of_lectures == 0 &&
            $p->number_of_tutorials == 0 &&
            $p->number_of_practicals == 2
        )
        ||
        (
            in_array($p->paper_type, ['SEC', 'VAC', 'AEC']) &&
            $p->number_of_lectures == 1 &&
            $p->number_of_tutorials == 0 &&
            $p->number_of_practicals == 1
        )
    );
}


    public function downloadPdf()
    {
        if (!$this->selectedSubject) {
            return;
        }

        $this->selectedSubject = $this->ownedPracticalPaper((int) $this->selectedSubject->id);
        $pdf = Pdf::loadView('pdf.practical-marks', [
            'subject' => $this->selectedSubject,
            'students' => $this->students,
            'semester' => $this->semester,
            'showTotalOnly'=>$this->isOnlyTotal(),
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(
            fn() => print ($pdf->output()),
            "practical-marks.pdf"
        );
    }

    public function render()
    {
        return view('livewire.teacher.view-practical-marks');
    }
}

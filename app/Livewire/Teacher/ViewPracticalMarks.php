<?php

namespace App\Livewire\Teacher;

use Livewire\Component;
use App\Models\StudentPracticalMark;
use App\Models\PaperTimetable;
use App\Models\Paper;
use Illuminate\Support\Facades\Auth;
use Barryvdh\DomPDF\Facade\Pdf;

class ViewPracticalMarks extends Component
{
    public $subjects = [];
    public $selectedPaper = null;
    public $students = [];
    public $showStudents = false;
    public $selectedSubject = null;
    public $assignment = [];
   

    public function mount()
    {
        // Get paper IDs where this teacher has entered marks
        $markedPaperIds = StudentPracticalMark::forCurrentAcademicSession()
            ->where('teacher_id', Auth::guard('teacher')->id())
            ->distinct()
            ->pluck('paper_id')
            ->toArray();

        $paperIds = PaperTimetable::forCurrentAcademicSession()
            ->where('teacher_id', Auth::guard('teacher')->id())
            ->where('is_practical', true)
            ->whereIn('paper_id', $markedPaperIds)
            ->distinct()
            ->pluck('paper_id');

        $this->subjects = Paper::whereIn('id', $paperIds)->get();
        
    }

    public function viewStudents($id)
    {
        $this->selectedSubject = $this->assignedPracticalPaper($id);
        $this->selectedPaper = $id;
       $this->students = StudentPracticalMark::forCurrentAcademicSession()
            ->with(['student.academic'])
            ->join('student_users', 'student_practical_marks.student_id', '=', 'student_users.id')
           ->leftJoin('student_academic', 'student_academic.student_user_id', '=', 'student_users.id')
            ->where('student_practical_marks.paper_id', $id)
            ->where('student_practical_marks.teacher_id', Auth::guard('teacher')->id())
           ->orderBy('student_academic.roll_number')
            ->select('student_practical_marks.*') // important to avoid column conflicts
            ->get();
        $this->assignment = PaperTimetable::forCurrentAcademicSession()
            ->where('teacher_id', Auth::guard('teacher')->id())
            ->where('paper_id', $id)
            ->where('is_practical', true)
            ->firstOrFail();
        $this->showStudents = true;
    }

    private function assignedPracticalPaper(int $paperId): Paper
    {
        return Paper::query()
            ->whereKey($paperId)
            ->whereIn('id', PaperTimetable::forCurrentAcademicSession()
                ->where('teacher_id', Auth::guard('teacher')->id())
                ->where('is_practical', true)
                ->select('paper_id'))
            ->firstOrFail();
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

        $this->selectedSubject = $this->assignedPracticalPaper((int) $this->selectedSubject->id);
        $pdf = Pdf::loadView('pdf.practical-marks', [
            'subject' => $this->selectedSubject,
            'students' => $this->students,
            'assignment' => $this->assignment,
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

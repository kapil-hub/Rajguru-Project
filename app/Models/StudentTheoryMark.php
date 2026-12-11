<?php

namespace App\Models;

use App\Models\Concerns\ScopesToCurrentAcademicSession;
use Illuminate\Database\Eloquent\Model;

class StudentTheoryMark extends Model
{
    use ScopesToCurrentAcademicSession;

    protected $fillable = [
        'student_id',
        'paper_id',
        'teacher_id',
        'academic_session',
        'theory_marks',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function paper()
    {
        return $this->belongsTo(Paper::class, 'paper_id');
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }
}

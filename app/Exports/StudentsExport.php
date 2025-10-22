<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class StudentsExport implements FromCollection, WithHeadings
{

    protected $students;

    public function __construct($students)
    {
        $this->students = $students;
    }

    /**
     * @return \Illuminate\Support\Collection
     */

    public function collection()
    {
        return collect($this->students)->map(function ($student) {
            return [
                'full_name_en' => $student->full_name['en'] ?? '',
                'full_name_ar' => $student->full_name['ar'] ?? '',
                'full_name_ckb' => $student->full_name['ckb'] ?? '',
                'student_code' => $student->student_code,
                'email' => $student->user?->email,
                'password' => $student->user?->plain_password,
                'department_name' => $student->department?->name ?? '',
                'class_name' => $student->schoolClass?->name ?? '',
                'section' => $student->section?->name ?? '',
            ];
        });
    }

    public function headings(): array
    {
        return [
            'Full Name (EN)',
            'Full Name (AR)',
            'Full Name (CKB)',
            'Student Code',
            'Email',
            'Password',
            'department',
            'class',
            'section',
        ];
    }
}

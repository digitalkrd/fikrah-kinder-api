<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Student extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StudentFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'full_name',
        'record_page_number',
        'student_code',
        'school_id',
        'department_id',
        'current_school_class_id',
        'current_section_id',
        'shift_id',
        'birth_date',
        'religion_id',
        'gender',
        'blood_group',
        'admission_date',
        'guardian_id',
        'birth_place',
        'nationality',
        'address',
        'status_id',
        'national_card_number',
        'average_mark',
        'parwarda_student_code',
        'mother_full_name',
        'uniform_size',
        'is_zindany_syase',
        'is_shahidana',
        'has_clothing',
        'has_student_identity',
        'has_first_semester_food',
        'has_second_semester_food',
        'has_book',
        'has_expected_payment_percentage',
        'registered_school',
        'added_by',
    ];

    protected $casts = [
        'full_name' => 'array',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'current_school_class_id');
    }

    public function section()
    {
        return $this->belongsTo(Section::class, 'current_section_id');
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }

    public function religion()
    {
        return $this->belongsTo(Religion::class);
    }

    public function guardian()
    {
        return $this->belongsTo(Guardian::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function classSubjects()
    {
        return $this->hasMany(StudentClassSubject::class);
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')
            ->where('file_path', 'like', '%students/attachments%');
    }

    public function certificateAttachment()
    {
        return $this->morphOne(Attachment::class, 'attachable')
            ->where('file_path', 'like', '%students/certificates%');
    }
}

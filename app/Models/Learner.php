<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Learner extends Model
{


 protected $table = 'learners';

    protected $fillable = [
        'normalized_mobile',
        'phone_number',
        'first_name',
        'last_name',
        'gender',
        'date_of_birth',
        'education_level',
        'monthly_family_income_range',
        'email',
        'city',
        'state',
        'status',
        'pin_code',

        'program_code',
        'institute_state',
        'institute_district',
        'unit',

        'social_category',
        'religion',
        'marital_status',
        'differently_abled',

        'digital_proficiency_level',
        'english_proficiency_level',
        'identity_document',

        'job_preferences_mobility',
        'profile_photo_url',

        'completed_skill_programs',
        'currently_enrolled_program',
        'residential_area_type',
        'interested_in_job',

        'no_of_pathway_completed',
        'no_of_pathway_enrolled',
        'no_of_applied_jobs',
        'no_of_applied_courses',

        'partner_wise_course_counts',
        'partner_wise_job_counts',

        'source_created_at',
        'course_completed'

        // Add only if you want these manually assignable
        // 'source_created_at',
        // 'updated_at',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'interested_in_job' => 'boolean',
        'no_of_pathway_completed' => 'integer',
        'no_of_pathway_enrolled' => 'integer',
        'no_of_applied_jobs' => 'integer',
        'no_of_applied_courses' => 'integer',
        'source_created_at' => 'datetime',
        'course_completed' => 'boolean',
    ];



    /**
     * Get the partner associated with this learner.
     */
    public function partner()
    {
        return $this->belongsTo(
            \App\Models\Partner::class,
            'partner_id',
            'id'
        );
    }

    /**
     * Get the partner center associated with this learner.
     */
    public function partnerCenter()
    {
        return $this->belongsTo(
            \App\Models\PartnerCenter::class,
            'partner_center_id',
            'id'
        );
    }


    public function fieldAgent()
    {
        return $this->belongsTo(FieldAgent::class, 'field_agent_id');
    }


    public function eventTransactions()
    {
        return $this->hasMany(
            EventTransaction::class,
            'learner_id'
        );
    }



    /**
     * Automatically normalize the phone number whenever it is assigned.
     */
    public function setPhoneNumberAttribute($value)
    {
        $this->attributes['phone_number'] = $value;

        $this->attributes['normalized_mobile'] = $this->normalizeMobileNumber($value);
    }

    /**
     * Normalize a phone number to its last 10 digits when valid.
     */
    protected function normalizeMobileNumber($value)
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $value);

        return strlen($digits) >= 10
            ? substr($digits, -10)
            : null;
    }


}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Snapshot satu butir RKK, dibuat saat dokter tanda tangan. */
class DoctorApplicationRkkItem extends Model
{
    protected $table = 'doctor_application_rkk_items';

    protected $guarded = ['id'];

    public $timestamps = false;
}

<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;

class SignInAttempt extends Model
{
    protected $table = 'control_sign_in_attempts';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['succeeded' => 'boolean'];
    }
}

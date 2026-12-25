<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmqxConfig extends Model
{
    protected $fillable = [
        'host', 'port', 'scheme', 'ca_certificate',
        'backend_username', 'backend_password_encrypted',
        'management_url', 'management_token_encrypted',
        'status', 'last_error', 'last_tested_at',
    ];

    protected $hidden = [
        'ca_certificate', 'backend_password_encrypted', 'management_token_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'backend_password_encrypted' => 'encrypted',
            'management_token_encrypted' => 'encrypted',
            'last_tested_at' => 'datetime',
        ];
    }
}

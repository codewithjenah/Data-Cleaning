<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'actor_user_id',
    'actor_name',
    'subject_user_id',
    'subject_name',
    'workbook_id',
    'action',
    'field_name',
    'change_count',
])]
class AdminAuditEvent extends Model
{
    protected function casts(): array
    {
        return [
            'change_count' => 'integer',
        ];
    }
}

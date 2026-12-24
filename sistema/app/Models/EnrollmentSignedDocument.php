<?php

namespace App\Models;

use App\Library\LibraryFormat;
use Illuminate\Database\Eloquent\Model;

class EnrollmentSignedDocument extends Model
{
    protected $fillable = ['path', 'format', 'size_bytes'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['format' => LibraryFormat::class, 'size_bytes' => 'integer'];
    }
}

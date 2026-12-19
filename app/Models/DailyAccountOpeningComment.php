<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyAccountOpeningComment extends Model
{
    protected $fillable = ['author_id', 'author_name', 'side', 'body'];
}

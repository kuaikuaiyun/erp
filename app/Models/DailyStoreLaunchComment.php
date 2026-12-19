<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyStoreLaunchComment extends Model
{
    protected $fillable = ['author_id', 'author_name', 'side', 'body'];
}

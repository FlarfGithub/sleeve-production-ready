<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlbumTrack extends Model
{
    protected $fillable = ['position', 'title', 'audio_path', 'duration_ms', 'upload_id'];

    protected $visible = ['id', 'title', 'position', 'duration_ms'];
}
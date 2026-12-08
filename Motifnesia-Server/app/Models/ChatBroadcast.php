<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatBroadcast extends Model
{
    protected $fillable = ['sender_id', 'request_id', 'title', 'recipient_count'];
}

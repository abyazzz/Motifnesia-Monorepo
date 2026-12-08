<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChatMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'chat_id',
        'sender_id',
        'message',
        'is_read',
        'product',
        'client_id',
        'broadcast_id',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'created_at' => 'datetime',
        'product' => 'array',
    ];

    /**
     * Relationship dengan Chat
     */
    public function chat()
    {
        return $this->belongsTo(Chat::class);
    }

    /**
     * Relationship dengan Sender (User atau Admin)
     */
    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function broadcast()
    {
        return $this->belongsTo(ChatBroadcast::class, 'broadcast_id');
    }

    public function payload(int $customerId): array
    {
        return [
            'id' => $this->id,
            'sender_id' => $this->sender_id,
            'sender_name' => $this->sender?->name,
            'is_admin' => (int) $this->sender_id !== $customerId,
            'message' => $this->message,
            'created_at' => $this->created_at->format('H:i'),
            'product' => $this->product,
            'promo_title' => $this->broadcast?->title,
        ];
    }
}

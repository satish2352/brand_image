<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use MassPrunable;

    /** Notifications are kept for 6 months; older ones are deleted by the nightly model:prune. */
    public const RETENTION_MONTHS = 6;

    /** Notifications older than the retention window (read or not), for model:prune. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS)->startOfDay());
    }

    protected $fillable = ['media_id', 'user_id', 'order_id', 'is_read'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function media()
    {
        return $this->belongsTo(MediaManagement::class, 'media_id');
    }

    // Website user (Frontend logged in user)
    public function customer()
    {
        return $this->belongsTo(\App\Models\WebsiteUser::class, 'user_id');
    }
}

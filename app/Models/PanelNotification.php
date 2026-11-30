<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Notifications for the two panels of the Vendor Inventory module:
 * audience 'admin' (Brand Adda team) or 'vendor' (one vendor's panel).
 * Kept apart from the order-based `notifications` table the admin bell uses.
 */
class PanelNotification extends Model
{
    use MassPrunable;

    /** Notifications are kept for 6 months; older ones are deleted by the nightly model:prune. */
    public const RETENTION_MONTHS = 6;

    /** Notifications older than the retention window (read or not), for model:prune. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS)->startOfDay());
    }

    protected $fillable = [
        'audience', 'vendor_id', 'type', 'title', 'message', 'link', 'media_id', 'order_id', 'is_read',
    ];

    protected $casts = ['is_read' => 'boolean'];

    public function scopeForAdmin($query)
    {
        return $query->where('audience', 'admin');
    }

    public function scopeForVendor($query, int $vendorId)
    {
        return $query->where('audience', 'vendor')->where('vendor_id', $vendorId);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}

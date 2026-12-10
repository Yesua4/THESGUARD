<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class MinuteItem extends Model {
    protected $fillable = [
        'defense_minute_id', 'panel_comment_id', 'panelist_name', 'panelist_role', 'panel_role', 'page_no', 'comment',
        'action_taken', 'status', 'addressed_by', 'addressed_at', 'verified_by', 'verified_at', 'created_by',
        'adviser_checked_by', 'adviser_checked_at', 'return_note',
    ];
    protected $casts = [
        'addressed_at'       => 'datetime',
        'verified_at'        => 'datetime',
        'adviser_checked_at' => 'datetime',
    ];

    // pending -> addressed (group) -> adviser_verified (adviser) -> verified (panel member)
    public const STATUSES = ['pending', 'addressed', 'adviser_verified', 'verified'];

    public function adviserChecker() {
        return $this->belongsTo(User::class, 'adviser_checked_by');
    }

    public function minute() {
        return $this->belongsTo(DefenseMinute::class, 'defense_minute_id');
    }

    public function addresser() {
        return $this->belongsTo(User::class, 'addressed_by');
    }

    public function verifier() {
        return $this->belongsTo(User::class, 'verified_by');
    }
}

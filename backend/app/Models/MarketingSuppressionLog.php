<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingSuppressionLog extends BaseModel {
    public const UPDATED_AT = null;

    protected $fillable = ['marketing_suppression_id', 'user_id', 'action', 'changes', 'created_at'];
    protected $appends  = ['class'];

    protected function casts(): array {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }
    public function marketingSuppression(): BelongsTo {
        return $this->belongsTo(MarketingSuppression::class);
    }
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}

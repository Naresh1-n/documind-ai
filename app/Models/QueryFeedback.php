<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QueryFeedback extends Model
{
    use HasFactory;

    protected $table = 'query_feedback';

    protected $fillable = [
        'query_log_id',
        'rating',
        'comment',
    ];

    public function queryLog(): BelongsTo
    {
        return $this->belongsTo(QueryLog::class);
    }
}

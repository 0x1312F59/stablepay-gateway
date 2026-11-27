<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookDelivery extends Model
{
    protected $fillable = ['webhook_event_id', 'attempt', 'url', 'status_code', 'error', 'duration_ms'];
}

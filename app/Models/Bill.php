<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends Model
{
    protected $fillable = [
        'name', 'provider', 'category', 'amount', 'currency',
        'cycle', 'due_date', 'status', 'paid_at', 'box_key', 'notes',
    ];

    protected $casts = [
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'amount' => 'decimal:2',
    ];

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Mark paid: log a payment, advance the due date by the cycle, reset to due. */
    public function recordPayment(float $amount, string $method = 'manual', ?string $reference = null): void
    {
        $this->payments()->create([
            'amount' => $amount,
            'currency' => $this->currency,
            'method' => $method,
            'reference' => $reference,
            'paid_on' => now()->toDateString(),
        ]);

        $this->paid_at = now();

        if ($this->due_date && $this->cycle !== 'once') {
            $this->due_date = match ($this->cycle) {
                'monthly' => $this->due_date->copy()->addMonth(),
                'yearly' => $this->due_date->copy()->addYear(),
                default => $this->due_date,
            };
            $this->status = 'due';
        } else {
            $this->status = 'paid';
        }

        $this->save();
    }

    /** Flip to overdue when past due and not paid for this cycle. */
    public function refreshStatus(): void
    {
        if ($this->status !== 'paid' && $this->due_date && $this->due_date->isPast()) {
            $this->status = 'overdue';
            $this->save();
        }
    }
}

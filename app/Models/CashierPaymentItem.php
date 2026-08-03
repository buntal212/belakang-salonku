<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pelayanan_salon_id', 'service_name', 'price', 'quantity', 'subtotal'])]
class CashierPaymentItem extends Model
{
    public function payment(): BelongsTo
    {
        return $this->belongsTo(CashierPayment::class, 'cashier_payment_id');
    }
}

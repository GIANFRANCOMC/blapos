<?php

declare(strict_types=1);

namespace App\Models\System\Sales;

use App\Models\System\Finance\{CashMovement};
use Illuminate\Database\Eloquent\{Model, Relations\BelongsTo};

final class SaleRefundPayment extends Model {
    protected $table = "sale_refund_payments";

    public $timestamps = false;

    protected $fillable = [
        "sale_refund_id", "sale_payment_id", "cash_movement_id", "payment_method_id", "payment_method_variant_id",
        "name", "variant_name", "original_reference", "reference", "amount", "created_at",
    ];

    protected $casts = ["amount" => "decimal:3"];

    public function refund(): BelongsTo {
        return $this->belongsTo(SaleRefund::class, "sale_refund_id");
    }

    public function cashMovement(): BelongsTo {
        return $this->belongsTo(CashMovement::class, "cash_movement_id");
    }
}

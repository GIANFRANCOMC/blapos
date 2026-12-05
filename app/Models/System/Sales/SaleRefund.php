<?php

declare(strict_types=1);

namespace App\Models\System\Sales;

use App\Models\System\Finance\{CashSession};
use Illuminate\Database\Eloquent\{Model, Relations\BelongsTo, Relations\HasMany};

final class SaleRefund extends Model {
    protected $table = "sale_refunds";

    protected $fillable = [
        "uuid", "sale_header_id", "service_session_id", "branch_id", "currency_id", "original_cash_session_id",
        "cash_session_id", "cash_session_label", "amount", "reason", "created_by", "created_by_name", "created_at",
    ];

    protected $casts = ["amount" => "decimal:3"];

    public function sale(): BelongsTo {
        return $this->belongsTo(SaleHeader::class, "sale_header_id");
    }

    public function cashSession(): BelongsTo {
        return $this->belongsTo(CashSession::class, "cash_session_id");
    }

    public function payments(): HasMany {
        return $this->hasMany(SaleRefundPayment::class, "sale_refund_id")->orderBy("id");
    }
}

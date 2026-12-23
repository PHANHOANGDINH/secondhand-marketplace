<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ServicePayment;
use App\Services\ServicePurchaseService;
use App\Services\ZaloPayService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: hỏi lại ZaloPay các giao dịch chưa rõ kết quả. */
class ReconcileZaloPay extends Command
{
    protected $signature = 'zalopay:reconcile {--limit=100 : Maximum attempts to query}';

    protected $description = 'Query unresolved ZaloPay attempts without changing inventory or logging gateway payloads';

    public function handle(ZaloPayService $service, ServicePurchaseService $purchases): int
    {
        $count = 0;
        $rows = Payment::where('method', PaymentMethod::ZALOPAY)->whereIn('status', [PaymentStatus::PENDING, PaymentStatus::FAILED, PaymentStatus::CANCELLED])->where('reconciliation_required', false)->whereNotNull('gateway_requested_at')->where('expires_at', '>=', now()->subDays(7))->oldest('updated_at')->limit(max(1, min(500, (int) $this->option('limit'))))->get();
        foreach ($rows as $row) {
            $service->sync($row);
            $row->touch();
            $count++;
        }
        // Listing services: a seller who paid and closed the page still gets the service.
        $rows = ServicePayment::whereIn('status', [ServicePayment::PENDING, ServicePayment::FAILED])->whereNotNull('gateway_requested_at')->where('expires_at', '>=', now()->subDays(7)->format('Y-m-d H:i:s.u'))
            ->with('purchase')->oldest('updated_at')->limit(max(1, min(500, (int) $this->option('limit'))))->get();
        foreach ($rows as $row) {
            $purchases->sync($row->purchase);
            $row->touch();
            $count++;
        }
        // Listing services never sent to ZaloPay (the request broke off) end once their 15 minutes are over.
        $rows = ServicePayment::where('status', ServicePayment::PENDING)->whereNull('gateway_requested_at')->where('expires_at', '<', now()->format('Y-m-d H:i:s.u'))
            ->with('purchase')->oldest('id')->limit(max(1, min(500, (int) $this->option('limit'))))->get();
        foreach ($rows as $row) {
            $purchases->sync($row->purchase);
        }
        $this->info("Queried $count payment attempts.");

        return self::SUCCESS;
    }
}

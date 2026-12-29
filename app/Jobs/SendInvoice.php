<?php

namespace App\Jobs;

use App\Models\Invoice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendInvoice implements ShouldQueue
{
    use Queueable;

    public function __construct(public Invoice $invoice)
    {
    }

    public function handle(): void
    {
        // Demo: real app mein yahan Mail::to($this->invoice->user)->send(...) hota hai
        Log::info('Sending invoice email', [
            'invoice_id' => $this->invoice->id,
            'user_id' => $this->invoice->user_id,
        ]);
    }
}

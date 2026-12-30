<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInvoiceRequest;
use App\Jobs\SendInvoice;
use App\Models\Invoice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
{
    $invoices = Invoice::query()
        ->where('user_id', $request->user()->id)
        ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
        ->with('user:id,name')
        ->withCount('items')
        ->latest()
        ->get();

    return response()->json([
        'total' => $invoices->count(),
        'data' => $invoices,
    ]);
}

    public function show(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        return response()->json($invoice->load('items'));
    }

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        Gate::authorize('create', Invoice::class);

        $user = $request->user();
        $validated = $request->validated();
        $clientReference = $validated['client_reference'];
        $items = $validated['items'];

        // Normalized payload hash to detect same reference reused with different data
        $payloadHash = hash('sha256', json_encode([
            'client_reference' => $clientReference,
            'items' => $items,
        ], JSON_THROW_ON_ERROR));

        // 1. Check existing invoice for idempotency
        $existing = Invoice::where('user_id', $user->id)
            ->where('client_reference', $clientReference)
            ->first();

        if ($existing) {
            return $this->handleDuplicate($existing, $payloadHash);
        }

        // 2. Compute total on the server
        $totalPaise = 0;
        foreach ($items as $item) {
            $totalPaise += $item['quantity'] * $item['unit_price_paise'];
        }

        try {
            $invoice = DB::transaction(function () use ($user, $clientReference, $items, $totalPaise, $payloadHash) {
                $invoice = Invoice::create([
                    'user_id' => $user->id,
                    'client_reference' => $clientReference,
                    'status' => 'draft',
                    'total_paise' => $totalPaise,
                    'payload_hash' => $payloadHash,
                    'email_queued_at' => now(),
                ]);

                $invoice->items()->createMany($items);

                // Dispatch only after the DB transaction commits
                SendInvoice::dispatch($invoice)->afterCommit();

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            // Concurrent request inserted the same (user_id, client_reference) first
            $existing = Invoice::where('user_id', $user->id)
                ->where('client_reference', $clientReference)
                ->firstOrFail();

            return $this->handleDuplicate($existing, $payloadHash);
        }

        return response()->json($invoice->load('items'), 201);
    }

    private function handleDuplicate(Invoice $existing, string $payloadHash): JsonResponse
    {
        if (! hash_equals($existing->payload_hash, $payloadHash)) {
            return response()->json([
                'message' => 'This client_reference was already used with a different payload.',
            ], 409);
        }

        // Same reference + same payload -> return existing invoice without dispatching another email
        return response()->json($existing->load('items'), 200);
    }
}

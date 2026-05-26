<?php

namespace App\Http\Controllers;

use App\Models\AccountListing;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->with(['listing', 'delivery'])
            ->where(fn ($query) => $query
                ->where('buyer_id', $request->user()->id)
                ->orWhere('seller_id', $request->user()->id))
            ->latest()
            ->get()
            ->map(fn (Order $order) => $this->orderPayload($order, $request));

        return response()->json(['data' => $orders]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['required', 'integer', 'exists:account_listings,id'],
        ]);

        return DB::transaction(function () use ($data, $request): JsonResponse {
            $listing = AccountListing::query()->lockForUpdate()->findOrFail($data['listing_id']);

            if ($listing->status !== AccountListing::STATUS_APPROVED) {
                return response()->json(['message' => 'Listing is not available.'], 422);
            }

            if ($listing->seller_id === $request->user()->id) {
                return response()->json(['message' => 'Seller cannot buy own listing.'], 422);
            }

            $order = Order::create([
                'account_listing_id' => $listing->id,
                'buyer_id' => $request->user()->id,
                'seller_id' => $listing->seller_id,
                'amount' => $listing->price,
                'status' => Order::STATUS_CREATED,
            ]);

            AuditLog::record($request->user(), 'order.created', 'order', $order->id);

            return response()->json($order, 201);
        });
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $this->authorizeParticipant($request, $order);

        return response()->json($this->orderPayload($order->load(['listing', 'delivery']), $request));
    }

    public function mockPay(Request $request, Order $order): JsonResponse
    {
        $this->authorizeBuyer($request, $order);

        if ($order->status !== Order::STATUS_CREATED) {
            return response()->json(['message' => 'Only created orders can be paid.'], 422);
        }

        $order->update([
            'status' => Order::STATUS_PAID_MOCK,
            'paid_at' => now(),
        ]);

        AuditLog::record($request->user(), 'order.paid_mock', 'order', $order->id);

        return response()->json($order);
    }

    public function deliver(Request $request, Order $order): JsonResponse
    {
        $this->authorizeSeller($request, $order);

        if ($order->status !== Order::STATUS_PAID_MOCK) {
            return response()->json(['message' => 'Only paid orders can be delivered.'], 422);
        }

        $data = $request->validate([
            'masked_account' => ['required', 'string', 'max:120'],
            'secret_payload' => ['required', 'string', 'max:5000'],
        ]);

        $delivery = DB::transaction(function () use ($data, $order, $request) {
            $delivery = $order->delivery()->create($data + ['seller_id' => $request->user()->id]);
            $order->update([
                'status' => Order::STATUS_DELIVERED,
                'delivered_at' => now(),
            ]);
            AuditLog::record($request->user(), 'order.delivered', 'order', $order->id);

            return $delivery;
        });

        return response()->json([
            'order' => $order->refresh(),
            'delivery' => $delivery,
        ], 201);
    }

    public function confirm(Request $request, Order $order): JsonResponse
    {
        $this->authorizeBuyer($request, $order);

        if ($order->status !== Order::STATUS_DELIVERED) {
            return response()->json(['message' => 'Only delivered orders can be confirmed.'], 422);
        }

        DB::transaction(function () use ($order, $request): void {
            $order->update([
                'status' => Order::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);
            $order->listing()->update(['status' => AccountListing::STATUS_SOLD]);
            AuditLog::record($request->user(), 'order.completed', 'order', $order->id);
        });

        return response()->json($order->refresh());
    }

    public function dispute(Request $request, Order $order): JsonResponse
    {
        $this->authorizeParticipant($request, $order);

        if (! in_array($order->status, [Order::STATUS_PAID_MOCK, Order::STATUS_DELIVERED], true)) {
            return response()->json(['message' => 'Only paid or delivered orders can be disputed.'], 422);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $dispute = DB::transaction(function () use ($data, $order, $request): Dispute {
            $dispute = Dispute::create([
                'order_id' => $order->id,
                'opened_by' => $request->user()->id,
                'reason' => $data['reason'],
                'status' => 'open',
            ]);
            $order->update(['status' => Order::STATUS_DISPUTED]);
            AuditLog::record($request->user(), 'order.disputed', 'order', $order->id);

            return $dispute;
        });

        return response()->json($dispute, 201);
    }

    private function authorizeParticipant(Request $request, Order $order): void
    {
        if (! $request->user()->is_admin && ! in_array($request->user()->id, [$order->buyer_id, $order->seller_id], true)) {
            abort(403, 'Forbidden.');
        }
    }

    private function authorizeBuyer(Request $request, Order $order): void
    {
        if ($order->buyer_id !== $request->user()->id) {
            abort(403, 'Forbidden.');
        }
    }

    private function authorizeSeller(Request $request, Order $order): void
    {
        if ($order->seller_id !== $request->user()->id) {
            abort(403, 'Forbidden.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(Order $order, Request $request): array
    {
        $payload = $order->toArray();

        if ($order->relationLoaded('delivery') && $order->delivery) {
            $payload['delivery'] = $order->delivery->toArray();
        }

        return $payload;
    }
}

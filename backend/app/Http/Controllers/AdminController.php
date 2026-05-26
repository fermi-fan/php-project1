<?php

namespace App\Http\Controllers;

use App\Models\AccountListing;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function pendingListings(): JsonResponse
    {
        return response()->json([
            'data' => AccountListing::query()
                ->where('status', AccountListing::STATUS_PENDING_REVIEW)
                ->latest()
                ->get(),
        ]);
    }

    public function approveListing(Request $request, AccountListing $listing): JsonResponse
    {
        if ($listing->status !== AccountListing::STATUS_PENDING_REVIEW) {
            return response()->json(['message' => 'Only pending listings can be approved.'], 422);
        }

        $listing->update([
            'status' => AccountListing::STATUS_APPROVED,
            'review_note' => null,
            'reviewed_at' => now(),
        ]);

        AuditLog::record($request->user(), 'listing.approved', 'listing', $listing->id);

        return response()->json($listing);
    }

    public function rejectListing(Request $request, AccountListing $listing): JsonResponse
    {
        if ($listing->status !== AccountListing::STATUS_PENDING_REVIEW) {
            return response()->json(['message' => 'Only pending listings can be rejected.'], 422);
        }

        $data = $request->validate([
            'review_note' => ['required', 'string', 'max:1000'],
        ]);

        $listing->update([
            'status' => AccountListing::STATUS_REJECTED,
            'review_note' => $data['review_note'],
            'reviewed_at' => now(),
        ]);

        AuditLog::record($request->user(), 'listing.rejected', 'listing', $listing->id);

        return response()->json($listing);
    }

    public function orders(): JsonResponse
    {
        return response()->json([
            'data' => Order::query()->with(['listing', 'delivery'])->latest()->get(),
        ]);
    }

    public function resolveDispute(Request $request, Dispute $dispute): JsonResponse
    {
        $data = $request->validate([
            'resolution' => ['required', Rule::in(['refund', 'release'])],
            'admin_note' => ['required', 'string', 'max:2000'],
        ]);

        $status = $data['resolution'] === 'refund'
            ? Order::STATUS_RESOLVED_REFUND
            : Order::STATUS_RESOLVED_RELEASE;

        DB::transaction(function () use ($data, $dispute, $request, $status): void {
            $dispute->update([
                'status' => $status,
                'admin_note' => $data['admin_note'],
                'resolved_by' => $request->user()->id,
                'resolved_at' => now(),
            ]);

            $dispute->order()->update(['status' => $status]);
            AuditLog::record($request->user(), 'dispute.resolved', 'dispute', $dispute->id, [
                'resolution' => $data['resolution'],
            ]);
        });

        return response()->json($dispute->refresh());
    }

    public function users(): JsonResponse
    {
        return response()->json([
            'data' => User::query()->latest()->get(),
        ]);
    }

    public function disableUser(Request $request, User $user): JsonResponse
    {
        if ($user->is_admin) {
            return response()->json(['message' => 'Admin users cannot be disabled.'], 422);
        }

        $user->update(['status' => 'disabled']);
        AuditLog::record($request->user(), 'user.disabled', 'user', $user->id);

        return response()->json($user);
    }
}

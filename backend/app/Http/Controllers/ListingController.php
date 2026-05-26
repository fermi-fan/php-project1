<?php

namespace App\Http\Controllers;

use App\Models\AccountListing;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AccountListing::query()
            ->with('images')
            ->where('status', AccountListing::STATUS_APPROVED)
            ->latest();

        foreach (['server', 'rank', 'real_name_status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->string($field));
            }
        }

        if ($request->filled('min_price')) {
            $query->where('price', '>=', $request->float('min_price'));
        }

        if ($request->filled('max_price')) {
            $query->where('price', '<=', $request->float('max_price'));
        }

        return response()->json(['data' => $query->paginate(20)->items()]);
    }

    public function show(AccountListing $listing): JsonResponse
    {
        if ($listing->status !== AccountListing::STATUS_APPROVED) {
            abort(404);
        }

        return response()->json($listing->load('images'));
    }

    public function store(Request $request): JsonResponse
    {
        $listing = AccountListing::create($this->validatedListing($request) + [
            'seller_id' => $request->user()->id,
            'status' => AccountListing::STATUS_DRAFT,
        ]);

        AuditLog::record($request->user(), 'listing.created', 'listing', $listing->id);

        return response()->json($listing, 201);
    }

    public function update(Request $request, AccountListing $listing): JsonResponse
    {
        $this->authorizeSeller($request, $listing);

        if (! in_array($listing->status, [AccountListing::STATUS_DRAFT, AccountListing::STATUS_REJECTED], true)) {
            return response()->json(['message' => 'Only draft or rejected listings can be edited.'], 422);
        }

        $listing->update($this->validatedListing($request, partial: true));
        AuditLog::record($request->user(), 'listing.updated', 'listing', $listing->id);

        return response()->json($listing);
    }

    public function submitReview(Request $request, AccountListing $listing): JsonResponse
    {
        $this->authorizeSeller($request, $listing);

        if (! in_array($listing->status, [AccountListing::STATUS_DRAFT, AccountListing::STATUS_REJECTED], true)) {
            return response()->json(['message' => 'Listing cannot be submitted from current status.'], 422);
        }

        $listing->update(['status' => AccountListing::STATUS_PENDING_REVIEW]);
        AuditLog::record($request->user(), 'listing.submitted', 'listing', $listing->id);

        return response()->json($listing);
    }

    public function storeImage(Request $request, AccountListing $listing): JsonResponse
    {
        $this->authorizeSeller($request, $listing);

        $data = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $image = $listing->images()->create($data);

        return response()->json($image, 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedListing(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$required, 'string', 'max:120'],
            'server' => [$required, 'string', 'max:40'],
            'rank' => [$required, 'string', 'max:60'],
            'price' => [$required, 'numeric', 'min:1', 'max:999999.99'],
            'real_name_status' => [$required, 'string', 'max:40'],
            'second_real_name_available' => [$required, 'boolean'],
            'highlight_tags' => ['sometimes', 'array', 'max:12'],
            'highlight_tags.*' => ['string', 'max:30'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    private function authorizeSeller(Request $request, AccountListing $listing): void
    {
        if ($listing->seller_id !== $request->user()->id) {
            abort(403, 'Forbidden.');
        }
    }
}
